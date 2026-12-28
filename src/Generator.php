<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator;

use Arris\SitemapGenerator\Config\Config;
use Arris\SitemapGenerator\Config\DatabaseSettings;
use Arris\SitemapGenerator\Config\Section;
use Arris\SitemapGenerator\Database\ConnectionFactory;
use Arris\SitemapGenerator\Exception\ConfigException;
use Arris\SitemapGenerator\Exception\SitemapGeneratorException;
use Arris\SitemapGenerator\Output\Messenger;
use Arris\SitemapGenerator\Sitemap\Provider\DataProviderInterface;
use Arris\SitemapGenerator\Sitemap\Provider\FileProvider;
use Arris\SitemapGenerator\Sitemap\Provider\RootProvider;
use Arris\SitemapGenerator\Sitemap\Provider\SqlProvider;
use Arris\SitemapGenerator\Sitemap\SitemapFileSaver;
use Arris\SitemapGenerator\Sitemap\SitemapIndexWriter;
use Arris\SitemapGenerator\State\SectionState;
use Arris\SitemapGenerator\State\StateStore;

final class Generator
{
    private ?\Arris\Database\Connector $connector = null;

    /**
     * @param Config                       $config
     * @param Messenger                    $messenger
     * @param array<int, string>|null      $sectionsFilter список имён секций для обработки (null => все)
     * @param bool                         $force          игнорировать refresh_interval для всех выбранных секций
     * @param array<int, string>|null      $forceSections  имена секций, которые нужно перегенерировать принудительно
     */
    public function __construct(
        private readonly Config $config,
        private readonly Messenger $messenger,
        private readonly ?array $sectionsFilter = null,
        private readonly bool $force = false,
        private readonly ?array $forceSections = null,
    ) {
    }

    public function generate(): void
    {
        $lock = $this->acquireLock();

        try {
            $startTime = microtime(true);

            $this->messenger->info("<strong>Generating sitemap</strong>");

            $stateStore = new StateStore($this->resolveStatePath());
            $state = $stateStore->load();

            $allSections = $this->getConfiguredSections();
            $sections = $this->selectSections($allSections);

            $forceSectionMap = array_flip($this->forceSections ?? []);
            $now = time();
            $dueSections = [];

            foreach ($sections as $section) {
                $sectionState = $state[$section->name] ?? null;
                $forceThis = $this->force || isset($forceSectionMap[$section->name]);

                if ($this->isSectionDue($section, $sectionState, $forceThis, $now)) {
                    $dueSections[] = $section;
                } else {
                    $nextRun = $sectionState->nextRunAt ?? 'unknown';
                    $this->messenger->info(
                        "Section '{$section->name}' is up to date (next run at {$nextRun}), skipped."
                    );
                }
            }

            $stateChanged = false;
            $errors = [];

            if ($dueSections !== []) {
                $this->connectIfNeeded($dueSections);

                foreach ($dueSections as $section) {
                    $oldState = $state[$section->name] ?? null;
                    $this->messenger->info("<font color='yellow'>[{$section->name}]</font>");

                    try {
                        [$files] = $this->processSection($section);
                        $nowIso = date('c');
                        $interval = $this->effectiveRefreshInterval($section);
                        $nextRunAt = $interval > 0 ? date('c', time() + $interval) : null;

                        $state[$section->name] = new SectionState(
                            status: SectionState::STATUS_OK,
                            generatedAt: $nowIso,
                            nextRunAt: $nextRunAt,
                            configHash: $this->computeSectionConfigHash($section),
                            files: $files,
                            offset: $this->effectiveOffset($section),
                            limit: $this->effectiveLimit($section),
                            startingSuffix: $this->effectiveStartingSuffix($section),
                            error: null,
                            lastErrorAt: $oldState?->lastErrorAt,
                            lastAttemptAt: $nowIso,
                        );
                        $this->cleanupStaleFiles($section, $files, $oldState);
                        $stateChanged = true;
                    } catch (\Throwable $e) {
                        $nowIso = date('c');
                        $state[$section->name] = new SectionState(
                            status: SectionState::STATUS_ERROR,
                            generatedAt: $oldState?->generatedAt,
                            nextRunAt: $oldState?->nextRunAt,
                            configHash: $oldState !== null ? $oldState->configHash : '',
                            files: $oldState !== null ? $oldState->files : [],
                            offset: $oldState?->offset,
                            limit: $oldState?->limit,
                            startingSuffix: $oldState?->startingSuffix,
                            error: $e->getMessage(),
                            lastErrorAt: $nowIso,
                            lastAttemptAt: $nowIso,
                        );
                        $stateChanged = true;
                        $errors[] = "[{$section->name}] {$e->getMessage()}";
                        $this->messenger->error("[{$section->name}] {$e->getMessage()}");
                    }
                }

                $this->connector = null;
            }

            $indexOfSitemapFiles = $this->collectIndexFiles($allSections, $state);
            $mainIndexPath = $this->resolveMainindexPath();
            $needIndexWrite = $dueSections !== [] || !is_file($mainIndexPath);

            if ($needIndexWrite) {
                if ($indexOfSitemapFiles === []) {
                    $this->messenger->warning('No sitemap URLs generated; sitemap index is left unchanged.');
                } else {
                    $this->writeSitemapIndex($indexOfSitemapFiles);
                }
            } else {
                $this->messenger->info('Nothing to do: all sections are up to date.');
            }

            if ($stateChanged) {
                $stateStore->save($state);
            }

            $this->messenger->info("<strong>Finished.</strong>");
            $this->messenger->info('Total spent time:  <strong>' . round(microtime(true) - $startTime, 2) . '</strong> seconds.');
            $this->messenger->info('Peak memory usage: <strong>' . (memory_get_peak_usage(true) >> 10) . '</strong> Kbytes.');

            if ($errors !== []) {
                throw new SitemapGeneratorException('Sitemap generation failed for: ' . implode('; ', $errors));
            }
        } finally {
            $this->connector = null;
            $this->releaseLock($lock);
        }
    }

    private function resolveStatePath(): string
    {
        $stateFile = $this->config->global->stateFile;
        if ($stateFile !== '') {
            return $stateFile;
        }

        if ($this->config->configPath !== '') {
            return $this->config->configPath . '.state.json';
        }

        return rtrim($this->config->configDir, '/\\') . '/sitemap.state.json';
    }

    private function resolveMainindexPath(): string
    {
        $mainindex = $this->config->global->sitemapsMainindex;
        if (str_starts_with($mainindex, '$')) {
            $mainindex = str_replace(
                '$',
                rtrim($this->config->global->sitemapsStorage, '/\\') . '/',
                $mainindex
            );
        }

        return $mainindex;
    }

    private function effectiveOffset(Section $section): int
    {
        return $section->offset ?? $this->config->global->offset;
    }

    private function effectiveLimit(Section $section): int
    {
        return $section->limit ?? $this->config->global->limit;
    }

    private function effectiveStartingSuffix(Section $section): int
    {
        return $section->startingSuffix ?? $this->config->global->startingSuffix;
    }

    private function effectiveRefreshInterval(Section $section): int
    {
        return $section->refreshInterval ?? $this->config->global->refreshInterval;
    }

    private function effectiveSqlFetchMode(Section $section): string
    {
        $mode = $section->sqlFetchMode
            ?? ($this->config->database !== null
                ? $this->config->database->sqlFetchMode
                : DatabaseSettings::DEFAULT_SQL_FETCH_MODE);
        if ($mode !== 'auto') {
            return $mode;
        }

        $driver = $this->config->database !== null
            ? $this->config->database->driver
            : DatabaseSettings::DEFAULT_DRIVER;
        return $driver === 'pgsql' ? SqlProvider::FETCH_MODE_CHUNKS : SqlProvider::FETCH_MODE_STREAM;
    }

    private function effectiveStorageDir(Section $section): string
    {
        return rtrim($section->sitemapsStorage ?? $this->config->global->sitemapsStorage, '/\\');
    }

    private function computeSectionConfigHash(Section $section): string
    {
        $global = $this->config->global;

        $raw = $section->raw;
        unset(
            $raw['refresh_interval'],
            $raw['sleep_between_sections'],
            $raw['sleep_between_chunks'],
            $raw['enabled']
        );

        $data = [
            'name' => $section->name,
            'source' => $section->source,
            'raw' => $raw,
            'radical' => $section->radical,
            'url_location' => $section->urlLocation,
            'url_priority' => $section->urlPriority,
            'url_changefreq' => $section->urlChangefreq,
            'lastmod' => $section->lastmod,
            'storage' => $section->sitemapsStorage ?? $global->sitemapsStorage,
            'site_href' => $section->siteHref ?? $global->sitehref,
            'use_gzip' => $section->useGzip ?? $global->useGzip,
            'filename_mask' => $section->filenameMask,
            'leading_zero' => $section->leadingZero ?? $global->leadingZero,
            'offset' => $this->effectiveOffset($section),
            'limit' => $this->effectiveLimit($section),
            'starting_suffix' => $this->effectiveStartingSuffix($section),
            'limit_urls' => $global->limitUrls,
            'limit_bytes' => $global->limitBytes,
            'date_format' => $global->dateFormatType,
            'separator' => $global->sitemapsFilenameSeparator,
        ];

        return hash(
            'sha256',
            json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }

    private function isSectionDue(Section $section, ?SectionState $state, bool $force, int $now): bool
    {
        if ($force) {
            return true;
        }

        if ($state === null || $state->status !== SectionState::STATUS_OK || $state->generatedAt === null) {
            return true;
        }

        if ($state->configHash !== $this->computeSectionConfigHash($section)) {
            return true;
        }

        $storageDir = $this->effectiveStorageDir($section);
        foreach ($state->files as $file) {
            if (!is_file($storageDir . DIRECTORY_SEPARATOR . $file)) {
                return true;
            }
        }

        $interval = $this->effectiveRefreshInterval($section);
        if ($interval <= 0) {
            return true;
        }

        $generatedAt = $state->generatedAtTimestamp();
        if ($generatedAt === null) {
            return true;
        }

        return $now >= $generatedAt + $interval;
    }

    /**
     * @param array<int, Section>           $sections
     * @param array<string, SectionState>   $state
     * @return array<int, string>
     */
    private function collectIndexFiles(array $sections, array $state): array
    {
        $files = [];
        $seen = [];

        foreach ($sections as $section) {
            if (!$section->enabled) {
                continue;
            }
            $sectionState = $state[$section->name] ?? null;
            if ($sectionState === null) {
                continue;
            }

            $storageDir = $this->effectiveStorageDir($section);
            foreach ($sectionState->files as $file) {
                if (isset($seen[$file])) {
                    continue;
                }
                if (!is_file($storageDir . DIRECTORY_SEPARATOR . $file)) {
                    continue;
                }
                $seen[$file] = true;
                $files[] = $file;
            }
        }

        return $files;
    }

    /**
     * Не даёт двум процессам одновременно перезаписывать один и тот же набор sitemap-файлов.
     *
     * @return resource
     */
    private function acquireLock()
    {
        $lockPath = rtrim(sys_get_temp_dir(), '/\\')
            . '/sitemapgenerator-' . md5($this->config->global->sitemapsMainindex) . '.lock';

        $handle = @fopen($lockPath, 'c');
        if ($handle === false) {
            throw new SitemapGeneratorException("Cannot open lock file: {$lockPath}");
        }

        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            throw new SitemapGeneratorException(
                'Another sitemap generator process is already running for this configuration.'
            );
        }

        return $handle;
    }

    /**
     * @param resource $handle
     */
    private function releaseLock($handle): void
    {
        if (is_resource($handle)) {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @param array<int, string> $newFiles
     */
    private function cleanupStaleFiles(Section $section, array $newFiles, ?SectionState $oldState): void
    {
        $global = $this->config->global;
        $storageDir = $this->effectiveStorageDir($section);
        $newSet = array_flip($newFiles);

        $candidates = $oldState !== null ? $oldState->files : [];
        if ($oldState === null) {
            $mask = $section->filenameMask
                ?? ($section->radical . $global->sitemapsFilenameSeparator . '%s');
            $pattern = '/^' . str_replace('%s', '\d+', preg_quote($mask, '/')) . '\.xml(?:\.gz)?$/';

            $entries = @scandir($storageDir);
            if ($entries !== false) {
                foreach ($entries as $entry) {
                    if (preg_match($pattern, $entry)) {
                        $candidates[] = $entry;
                    }
                }
            }
        }

        foreach (array_unique($candidates) as $file) {
            if (isset($newSet[$file])) {
                continue;
            }
            $path = $storageDir . DIRECTORY_SEPARATOR . $file;
            if (is_file($path)) {
                @unlink($path);
                $this->messenger->info("Removed stale sitemap file: {$file}");
            }
        }
    }

    /**
     * @return array<int, Section>
     */
    private function getConfiguredSections(): array
    {
        $sections = $this->config->sections;

        $includeRootPage = $this->config->global->includeRootPage;
        if ($includeRootPage) {
            $radical = is_string($includeRootPage) ? $includeRootPage : 'root';

            $sections[] = Section::fromArray('root', [
                'enabled' => 1,
                'source' => Section::SOURCE_ROOT,
                'radical' => $radical,
                'url_location' => '%s',
                'url_priority' => 1,
                'url_changefreq' => 'always',
                'lastmod' => 'NOW()',
            ]);
        }

        return $sections;
    }

    /**
     * @param array<int, Section> $allSections
     * @return array<int, Section>
     */
    private function selectSections(array $allSections): array
    {
        $enabledSections = array_values(array_filter($allSections, static fn(Section $s): bool => $s->enabled));
        $sections = $enabledSections;

        if ($this->sectionsFilter !== null) {
            $filtered = [];
            foreach ($this->sectionsFilter as $name) {
                $found = false;
                foreach ($enabledSections as $section) {
                    if ($section->name === $name) {
                        $filtered[] = $section;
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    $this->messenger->warning("Section '{$name}' not found in config");
                }
            }
            $sections = $filtered;
        }

        if ($this->forceSections !== null) {
            $selectedNames = array_flip(array_map(static fn(Section $s): string => $s->name, $sections));
            foreach ($this->forceSections as $name) {
                if (isset($selectedNames[$name])) {
                    continue;
                }
                $found = false;
                foreach ($enabledSections as $section) {
                    if ($section->name === $name) {
                        $sections[] = $section;
                        $selectedNames[$name] = true;
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    $this->messenger->warning("Section '{$name}' not found in config (force-section)");
                }
            }
        }

        return $sections;
    }

    /**
     * @param array<int, Section> $sections
     */
    private function connectIfNeeded(array $sections): void
    {
        $hasSql = false;
        foreach ($sections as $section) {
            if ($section->source === Section::SOURCE_SQL) {
                $hasSql = true;
                break;
            }
        }

        if (!$hasSql) {
            return;
        }

        if ($this->config->database === null) {
            throw new ConfigException(
                "Config has SQL sections but 'database' section is missing. "
                . 'Add [database] section or use file/root sources.'
            );
        }

        $this->connector = ConnectionFactory::connect($this->config->database);
        $this->messenger->info('Database connection established.');
    }

    /**
     * @return array{0: array<int, string>, 1: int}
     */
    private function processSection(Section $section): array
    {
        $global = $this->config->global;

        $saver = new SitemapFileSaver(
            storagePath: $section->sitemapsStorage ?? $global->sitemapsStorage,
            domain: $section->siteHref ?? $global->sitehref,
            name: $section->radical,
            separator: $global->sitemapsFilenameSeparator,
            priority: $section->urlPriority,
            changefreq: $section->urlChangefreq,
            useGzip: $section->useGzip ?? $global->useGzip,
            maxSize: $global->limitBytes,
            maxLinks: $global->limitUrls,
            dateFormatType: $global->dateFormatType,
            filenameMask: $section->filenameMask,
            leadingZero: $section->leadingZero ?? $global->leadingZero,
            startingSuffix: $this->effectiveStartingSuffix($section),
        );

        $provider = $this->createProvider($section, $global->sleepBetweenChunks, $global->sleepBetweenSections);

        $count = 0;
        $start = microtime(true);
        foreach ($provider->yieldUrls() as [$location, $lastmod]) {
            $saver->push($location, $lastmod);
            $count++;
        }

        $files = [];
        if ($count > 0) {
            $saver->stop();
            $files = $saver->getIndex();
        }

        $this->messenger->info(
            "+ Generated " . str_pad((string)$count, 7, ' ', STR_PAD_LEFT) . " sitemap URLs. "
            . "Consumed time: " . round(microtime(true) - $start, 2) . " sec."
        );

        $sleepAfterSection = $section->sleepBetweenSections ?? $global->sleepBetweenSections;
        if ($sleepAfterSection > 0) {
            $this->messenger->info("  ...Sleeping for {$sleepAfterSection} ms.");
            usleep($sleepAfterSection * 1000);
        }

        $this->messenger->info('');

        return [$files, $count];
    }

    private function createProvider(Section $section, int $globalSleepChunks, int $globalSleepSections): DataProviderInterface
    {
        return match ($section->source) {
            Section::SOURCE_SQL => new SqlProvider(
                connector: $this->connector ?? throw new ConfigException(
                    "Section [{$section->name}] uses SQL source but no database connection available"
                ),
                section: $section,
                limitUrls: $this->config->global->limitUrls,
                sleepBetweenChunks: $section->sleepBetweenChunks ?? $globalSleepChunks,
                messenger: $this->messenger,
                offset: $this->effectiveOffset($section),
                limit: $this->effectiveLimit($section),
                fetchMode: $this->effectiveSqlFetchMode($section),
            ),
            Section::SOURCE_FILE => new FileProvider($section, $this->config->configDir),
            Section::SOURCE_ROOT => new RootProvider(),
            default => throw new ConfigException(
                "Unknown source type '{$section->source}' for section [{$section->name}]"
            ),
        };
    }

    /**
     * @param array<int, string> $indexOfSitemapFiles
     */
    private function writeSitemapIndex(array $indexOfSitemapFiles): void
    {
        $global = $this->config->global;

        SitemapIndexWriter::write(
            wwwLocation: $global->sitemapsHref,
            fsIndexLocation: $this->resolveMainindexPath(),
            files: $indexOfSitemapFiles,
            dateFormatType: $global->dateFormatType,
        );

        $this->messenger->info("+ Generated sitemap index (".count($indexOfSitemapFiles)." files).");
    }
}
