<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator;

use Arris\SitemapGenerator\Config\Config;
use Arris\SitemapGenerator\Config\ConfigRules;
use Arris\SitemapGenerator\Config\DatabaseSettings;
use Arris\SitemapGenerator\Config\Section;
use Arris\SitemapGenerator\Database\ConnectionFactory;
use Arris\SitemapGenerator\Exception\ConfigException;
use Arris\SitemapGenerator\Exception\SitemapGeneratorException;
use Arris\SitemapGenerator\Io\AtomicFile;
use Arris\SitemapGenerator\Io\SitemapTransaction;
use Arris\SitemapGenerator\Feature\SingleFileGenerator;
use Arris\SitemapGenerator\Output\Messenger;
use Arris\SitemapGenerator\Sitemap\Provider\CsvProvider;
use Arris\SitemapGenerator\Sitemap\Provider\DataProviderInterface;
use Arris\SitemapGenerator\Sitemap\Provider\FileProvider;
use Arris\SitemapGenerator\Sitemap\Provider\RootProvider;
use Arris\SitemapGenerator\Sitemap\Provider\SourceFile;
use Arris\SitemapGenerator\Sitemap\Provider\SqlProvider;
use Arris\SitemapGenerator\Sitemap\SitemapFileSaver;
use Arris\SitemapGenerator\Sitemap\SitemapIndexWriter;
use Arris\SitemapGenerator\State\SectionState;
use Arris\SitemapGenerator\State\State;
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
            if ($this->config->global->output->singleFile) {
                if ($this->sectionsFilter !== null || $this->forceSections !== null) {
                    throw new SitemapGeneratorException(
                        'output.single_file cannot be combined with --sections or --force-section'
                    );
                }
                (new SingleFileGenerator($this->config, $this->messenger))->generate();
                return;
            }

            if (($this->sectionsFilter !== null || $this->forceSections !== null)
                && !ConfigRules::isStateEnabled($this->config)
            ) {
                throw new SitemapGeneratorException(
                    '--sections and --force-section require state to be enabled '
                    . '(set global.state_file or refresh_interval > 0)'
                );
            }

            $startTime = microtime(true);

            $this->messenger->info("<strong>Generating sitemap</strong>");

            $stateEnabled = ConfigRules::isStateEnabled($this->config);
            $stateStore = $stateEnabled ? new StateStore($this->resolveStatePath()) : null;
            $loadedState = $stateStore !== null ? $stateStore->load() : new State();

            $sectionStates = $loadedState->sections;
            $storedDatabase = $loadedState->database;
            $currentDatabase = ConfigRules::databaseIdentity($this->config);

            $allSections = $this->getConfiguredSections();
            $sections = $this->selectSections($allSections);

            $forceSectionMap = array_flip($this->forceSections ?? []);
            $now = time();
            $dueSections = [];

            foreach ($sections as $section) {
                $sectionState = $sectionStates[$section->name] ?? null;
                $forceThis = $this->force || isset($forceSectionMap[$section->name]);

                if ($this->isSectionDue(
                    $section,
                    $sectionState,
                    $forceThis,
                    $now,
                    $storedDatabase,
                    $currentDatabase,
                    $stateEnabled
                )) {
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
            $transactionalMode = $this->config->global->transactional;
            $transaction = $transactionalMode !== 'none' ? new SitemapTransaction() : null;
            $mainIndexPath = $this->resolveMainindexPath();

            try {
                if ($dueSections !== []) {
                    $this->connectIfNeeded($dueSections);

                    foreach ($dueSections as $section) {
                        $oldState = $sectionStates[$section->name] ?? null;
                        $this->messenger->info("<font color='yellow'>[{$section->name}]</font>");

                        try {
                            $sourceInfo = $this->buildSourceInfo($section);
                            [$files, $urlsTotal] = $this->processSection($section, $transaction);
                            $nowIso = date('c');
                            $interval = ConfigRules::effectiveRefreshInterval($this->config, $section);
                            $nextRunAt = $interval > 0 ? date('c', time() + $interval) : null;

                            $sectionStates[$section->name] = new SectionState(
                                status: SectionState::STATUS_OK,
                                generatedAt: $nowIso,
                                nextRunAt: $nextRunAt,
                                configHash: $this->computeSectionConfigHash($section, $sourceInfo),
                                queryFingerprint: $this->computeQueryFingerprint($section, $sourceInfo),
                                source: $sourceInfo,
                                files: $files,
                                urlsTotal: $urlsTotal,
                                startingSuffix: $this->effectiveStartingSuffix($section),
                                error: null,
                                lastErrorAt: $oldState?->lastErrorAt,
                                lastAttemptAt: $nowIso,
                            );

                            if ($transaction !== null) {
                                $storageDir = $this->effectiveStorageDir($section);
                                $stagingDir = $transaction->stagingDirectory($storageDir);
                                foreach ($files as $file) {
                                    $target = $this->storageFilePath($storageDir, $file['name']);
                                    $staged = $stagingDir . DIRECTORY_SEPARATOR . $file['name'];
                                    $transaction->registerWrite($target, $staged);
                                }
                                $this->cleanupStaleFiles($section, $files, $oldState, $transaction);
                            } else {
                                $this->cleanupStaleFiles($section, $files, $oldState);
                            }

                            $stateChanged = true;
                        } catch (\Throwable $e) {
                            if ($transactionalMode === 'full') {
                                throw new SitemapGeneratorException(
                                    "[{$section->name}] {$e->getMessage()}",
                                    0,
                                    $e
                                );
                            }

                            $transaction?->discardUncommitted();

                            $nowIso = date('c');
                            $sectionStates[$section->name] = new SectionState(
                                status: SectionState::STATUS_ERROR,
                                generatedAt: $oldState?->generatedAt,
                                nextRunAt: $oldState?->nextRunAt,
                                configHash: $oldState !== null ? $oldState->configHash : '',
                                queryFingerprint: $oldState?->queryFingerprint,
                                source: $oldState !== null ? $oldState->source : [],
                                files: $oldState !== null ? $oldState->files : [],
                                urlsTotal: $oldState !== null ? $oldState->urlsTotal : 0,
                                startingSuffix: $oldState?->startingSuffix,
                                error: $e->getMessage(),
                                lastErrorAt: $nowIso,
                                lastAttemptAt: $nowIso,
                            );
                            $stateChanged = true;
                            $errors[] = "[{$section->name}] {$e->getMessage()}";
                            $this->messenger->error("[{$section->name}] {$e->getMessage()}");
                            continue;
                        }

                        if ($transaction !== null && $transactionalMode === 'partial') {
                            $transaction->commitPending();
                        }
                    }

                    $this->connector = null;
                }

                $indexOfSitemapFiles = $this->collectIndexFiles($allSections, $sectionStates, $transaction);
                $needIndexWrite = $dueSections !== [] || !is_file($mainIndexPath);

                if ($needIndexWrite) {
                    if ($indexOfSitemapFiles === []) {
                        $this->messenger->warning('No sitemap URLs generated; writing empty sitemap index.');
                    }
                    if ($transaction !== null) {
                        $stagedIndex = $transaction->stagedPathFor($mainIndexPath);
                        $this->writeSitemapIndex($indexOfSitemapFiles, $stagedIndex);
                        $transaction->registerWrite($mainIndexPath, $stagedIndex);
                    } else {
                        $this->writeSitemapIndex($indexOfSitemapFiles, $mainIndexPath);
                    }
                } else {
                    $this->messenger->info('Nothing to do: all sections are up to date.');
                }

                if ($stateStore !== null && $stateChanged) {
                    $newState = new State($sectionStates, $currentDatabase);
                    if ($transaction !== null) {
                        $stagedState = $transaction->stagedPathFor($stateStore->getPath());
                        $stateStore->saveTo($stagedState, $newState);
                        $transaction->registerWrite($stateStore->getPath(), $stagedState);
                    } else {
                        $stateStore->save($newState);
                    }
                }

                if ($transaction !== null) {
                    $transaction->commitPending();
                }

                $this->messenger->info("<strong>Finished.</strong>");
                $this->messenger->info('Total spent time:  <strong>' . round(microtime(true) - $startTime, 2) . '</strong> seconds.');
                $this->messenger->info('Peak memory usage: <strong>' . (memory_get_peak_usage(true) >> 10) . '</strong> Kbytes.');
            } catch (\Throwable $e) {
                $transaction?->rollback();
                throw $e;
            } finally {
                $transaction?->finalize();
                $this->connector = null;
            }

            if ($errors !== []) {
                throw new SitemapGeneratorException('Sitemap generation failed for: ' . implode('; ', $errors));
            }
        } finally {
            $this->connector = null;
            $this->releaseLock($lock);
        }
    }

    private function storageFilePath(string $storageDir, string $file): string
    {
        return rtrim($storageDir, '/\\') . DIRECTORY_SEPARATOR . $file;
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
        $mainindex = $this->config->global->output->indexFile;
        if (str_starts_with($mainindex, '$')) {
            $mainindex = str_replace(
                '$',
                rtrim($this->config->global->output->directory, '/\\') . '/',
                $mainindex
            );
        }

        return $mainindex;
    }

    private function effectiveStartingSuffix(Section $section): int
    {
        return $section->startingSuffix ?? $this->config->global->startingSuffix;
    }

    private function effectiveStorageDir(Section $section): string
    {
        return rtrim($section->sitemapsStorage ?? $this->config->global->output->directory, '/\\');
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSourceInfo(Section $section): array
    {
        if ($section->source === Section::SOURCE_SQL) {
            $sql = $section->sql;
            return [
                'type' => 'sql',
                'sql_fetch_mode' => ConfigRules::effectiveSqlFetchMode($this->config, $section),
                'data_request' => $sql !== null ? $sql->dataRequest : '',
                'count_request' => $sql !== null ? $sql->countRequest : null,
                'count_value' => $sql !== null ? $sql->countValue : null,
                'data_id' => $sql !== null ? $sql->dataId : '',
                'data_lastmod' => $sql !== null ? $sql->dataLastmod : '',
            ];
        }

        if ($section->source === Section::SOURCE_FILE || $section->source === Section::SOURCE_CSV) {
            $path = SourceFile::resolvePath($section, $this->config->configDir);
            $exists = is_file($path);
            $mtime = $exists ? @filemtime($path) : false;
            $size = $exists ? @filesize($path) : false;
            $md5 = $exists ? @md5_file($path) : false;

            return [
                'type' => $section->source,
                'path' => $path,
                'mtime' => $mtime !== false ? $mtime : null,
                'size' => $size !== false ? $size : null,
                'md5' => $md5 !== false ? $md5 : null,
            ];
        }

        return ['type' => $section->source];
    }

    /**
     * @param array<string, mixed> $sourceInfo
     */
    private function computeSectionConfigHash(Section $section, array $sourceInfo): string
    {
        $global = $this->config->global;

        $raw = $section->raw;
        unset(
            $raw['refresh_interval'],
            $raw['sleep'],
            $raw['enabled']
        );

        $data = [
            'name' => $section->name,
            'source' => $section->source,
            'raw' => $raw,
            'source_info' => $sourceInfo,
            'radical' => $section->radical,
            'url_location' => $section->url->location,
            'url_priority' => $section->url->priority,
            'url_changefreq' => $section->url->changefreq,
            'lastmod' => $section->lastmod,
            'storage' => $section->sitemapsStorage ?? $global->output->directory,
            'site_href' => $section->siteHref ?? $global->href,
            'use_gzip' => $section->useGzip ?? $global->output->gzip,
            'filename_mask' => $section->filenameMask,
            'suffix_width' => $section->suffixWidth ?? $global->suffixWidth,
            'starting_suffix' => $this->effectiveStartingSuffix($section),
            'urls_per_file' => $global->limits->urlsPerFile,
            'bytes_per_file' => $global->limits->bytesPerFile,
            'date_format' => $global->output->dateFormat,
            'separator' => $global->output->filenameSeparator,
        ];

        return hash(
            'sha256',
            json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * @param array<string, mixed> $sourceInfo
     */
    private function computeQueryFingerprint(Section $section, array $sourceInfo): ?string
    {
        if ($section->source !== Section::SOURCE_SQL) {
            return null;
        }

        return hash(
            'sha256',
            json_encode($sourceInfo, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * @param array<string, string>|null $storedDatabase
     * @param array<string, string>|null $currentDatabase
     */
    private function isSectionDue(
        Section $section,
        ?SectionState $state,
        bool $force,
        int $now,
        ?array $storedDatabase,
        ?array $currentDatabase,
        bool $stateEnabled,
    ): bool {
        if (!$stateEnabled || $force) {
            return true;
        }

        if ($state === null || $state->status !== SectionState::STATUS_OK || $state->generatedAt === null) {
            return true;
        }

        if ($section->source === Section::SOURCE_SQL && $storedDatabase != $currentDatabase) {
            return true;
        }

        $sourceInfo = $this->buildSourceInfo($section);
        if ($state->configHash !== $this->computeSectionConfigHash($section, $sourceInfo)) {
            return true;
        }

        $storageDir = $this->effectiveStorageDir($section);
        foreach ($state->fileNames() as $file) {
            if (!is_file($storageDir . DIRECTORY_SEPARATOR . $file)) {
                return true;
            }
        }

        $interval = ConfigRules::effectiveRefreshInterval($this->config, $section);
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
     * @param array<int, Section>         $sections
     * @param array<string, SectionState> $state
     * @return array<int, string>
     */
    private function collectIndexFiles(
        array $sections,
        array $state,
        ?SitemapTransaction $transaction = null,
    ): array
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
            foreach ($sectionState->fileNames() as $file) {
                if (isset($seen[$file])) {
                    continue;
                }
                $filePath = $this->storageFilePath($storageDir, $file);
                if (!is_file($filePath) && ($transaction === null || !$transaction->isStaged($filePath))) {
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
        $lockPath = $this->resolveLockPath();

        $handle = @fopen($lockPath, 'c');
        if ($handle === false) {
            throw new SitemapGeneratorException("Cannot open lock file: {$lockPath}");
        }

        // Lock-файл может быть создан вручную от root; делаем его доступным на запись другим пользователям.
        @chmod($lockPath, 0666);

        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            throw new SitemapGeneratorException(
                "Another sitemap generator process is already running for this configuration (lock: {$lockPath})."
            );
        }

        return $handle;
    }

    private function resolveLockPath(): string
    {
        $indexPath = $this->resolveMainindexPath();
        $directory = dirname($indexPath);
        if ($directory === '') {
            $directory = '.';
        }

        AtomicFile::ensureDirectory($directory);
        $realDirectory = realpath($directory);
        if ($realDirectory === false) {
            $realDirectory = $directory;
        }

        $absoluteIndexPath = $realDirectory . DIRECTORY_SEPARATOR . basename($indexPath);

        return $realDirectory
            . DIRECTORY_SEPARATOR
            . '.sitemapgenerator-'
            . md5($absoluteIndexPath)
            . '.lock';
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
     * @param array<int, array{name: string, urls: int, id_first: string|null, id_last: string|null, ids_md5: string|null}> $newFiles
     */
    private function cleanupStaleFiles(
        Section $section,
        array $newFiles,
        ?SectionState $oldState,
        ?SitemapTransaction $transaction = null,
    ): void
    {
        $global = $this->config->global;
        $storageDir = $this->effectiveStorageDir($section);
        $newSet = [];
        foreach ($newFiles as $file) {
            $newSet[$file['name']] = true;
        }

        $candidates = $oldState !== null ? $oldState->fileNames() : [];
        if ($oldState === null) {
            $mask = $section->filenameMask
                ?? ($section->radical . $global->output->filenameSeparator . '%s');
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
            $path = $this->storageFilePath($storageDir, $file);
            if (!is_file($path)) {
                continue;
            }
            if ($transaction !== null) {
                $transaction->registerDeletion($path);
                $this->messenger->info("Removed stale sitemap file: {$file}");
            } else {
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

        if ($this->config->global->rootPage->enabled) {
            $sections[] = Section::fromArray('root', [
                'enabled' => 1,
                'source' => Section::SOURCE_ROOT,
                'radical' => $this->config->global->rootPage->filePrefix,
                'url' => [
                    'location' => '%s',
                    'priority' => 1,
                    'changefreq' => 'always',
                ],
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
                . 'Add [database] section or use file/csv/root sources.'
            );
        }

        $this->connector = ConnectionFactory::connect($this->config->database);
        $this->messenger->info('Database connection established.');
    }

    /**
     * @return array{0: array<int, array{name: string, urls: int, id_first: string|null, id_last: string|null, ids_md5: string|null}>, 1: int}
     */
    private function processSection(Section $section, ?SitemapTransaction $transaction = null): array
    {
        $global = $this->config->global;

        $storagePath = $section->sitemapsStorage ?? $global->output->directory;
        if ($transaction !== null) {
            $storagePath = $transaction->stagingDirectory($storagePath);
        }

        $saver = new SitemapFileSaver(
            storagePath: $storagePath,
            domain: $section->siteHref ?? $global->href,
            name: $section->radical,
            separator: $global->output->filenameSeparator,
            priority: $section->url->priority,
            changefreq: $section->url->changefreq,
            useGzip: $section->useGzip ?? $global->output->gzip,
            maxSize: $global->limits->bytesPerFile,
            maxLinks: $global->limits->urlsPerFile,
            dateFormat: $global->output->dateFormat,
            filenameMask: $section->filenameMask,
            suffixWidth: $section->suffixWidth ?? $global->suffixWidth,
            startingSuffix: $this->effectiveStartingSuffix($section),
        );

        $provider = $this->createProvider($section, $global->sleep->betweenChunks, $global->sleep->betweenSections);

        $count = 0;
        $start = microtime(true);
        foreach ($provider->yieldUrls() as $urlData) {
            $location = (string)$urlData[0];
            $lastmod = $urlData[1] ?? null;
            $id = $urlData[2] ?? null;
            $changefreq = $urlData[3] ?? null;
            $priority = $urlData[4] ?? null;
            if ($priority !== null) {
                $priority = (float)$priority;
            }
            $saver->push($location, $lastmod, $id, $changefreq, $priority);
            $count++;
        }

        $files = [];
        if ($count > 0) {
            $saver->stop();
            $files = $saver->getFilesMetadata();
        }

        $this->messenger->info(
            "+ Generated " . str_pad((string)$count, 7, ' ', STR_PAD_LEFT) . " sitemap URLs. "
            . "Consumed time: " . round(microtime(true) - $start, 2) . " sec."
        );

        $sleepAfterSection = $section->sleep !== null && $section->sleep->betweenSections !== null
            ? $section->sleep->betweenSections
            : $global->sleep->betweenSections;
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
                limitUrls: $this->config->global->limits->urlsPerFile,
                sleepBetweenChunks: $section->sleep !== null && $section->sleep->betweenChunks !== null
                    ? $section->sleep->betweenChunks
                    : $globalSleepChunks,
                messenger: $this->messenger,
                fetchMode: ConfigRules::effectiveSqlFetchMode($this->config, $section),
            ),
            Section::SOURCE_CSV => new CsvProvider($section, $this->config->configDir),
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
    private function writeSitemapIndex(array $indexOfSitemapFiles, ?string $targetPath = null): void
    {
        $global = $this->config->global;

        SitemapIndexWriter::write(
            wwwLocation: $global->output->publicHref,
            fsIndexLocation: $targetPath ?? $this->resolveMainindexPath(),
            files: $indexOfSitemapFiles,
            dateFormat: $global->output->dateFormat,
        );

        $this->messenger->info("+ Generated sitemap index (".count($indexOfSitemapFiles)." files).");
    }
}
