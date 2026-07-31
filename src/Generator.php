<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator;

use Arris\SitemapGenerator\Config\Config;
use Arris\SitemapGenerator\Config\Section;
use Arris\SitemapGenerator\Database\ConnectionFactory;
use Arris\SitemapGenerator\Exception\ConfigException;
use Arris\SitemapGenerator\Output\Messenger;
use Arris\SitemapGenerator\Sitemap\Provider\DataProviderInterface;
use Arris\SitemapGenerator\Sitemap\Provider\FileProvider;
use Arris\SitemapGenerator\Sitemap\Provider\RootProvider;
use Arris\SitemapGenerator\Sitemap\Provider\SqlProvider;
use Arris\SitemapGenerator\Sitemap\SitemapFileSaver;
use Arris\SitemapGenerator\Sitemap\SitemapIndexWriter;

final class Generator
{
    private ?\Arris\Database\Connector $connector = null;

    /**
     * @param Config                       $config
     * @param Messenger                    $messenger
     * @param array<int, string>|null      $sectionsFilter список имён секций для обработки (null => все)
     */
    public function __construct(
        private readonly Config $config,
        private readonly Messenger $messenger,
        private readonly ?array $sectionsFilter = null,
    ) {
    }

    public function generate(): void
    {
        $startTime = microtime(true);
        $global = $this->config->global;

        $this->messenger->info("<strong>Generating sitemap</strong>");

        $sections = $this->selectSections();

        $this->connectIfNeeded($sections);

        $indexOfSitemapFiles = [];

        foreach ($sections as $section) {
            $this->processSection($section, $indexOfSitemapFiles);
        }

        $this->writeSitemapIndex($indexOfSitemapFiles);

        $this->connector = null;

        $this->messenger->info("<strong>Finished.</strong>");
        $this->messenger->info('Total spent time:  <strong>' . round(microtime(true) - $startTime, 2) . '</strong> seconds.');
        $this->messenger->info('Peak memory usage: <strong>' . (memory_get_peak_usage(true) >> 10) . '</strong> Kbytes.');
    }

    /**
     * @return array<int, Section>
     */
    private function selectSections(): array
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

        if ($this->sectionsFilter !== null) {
            $filtered = [];
            foreach ($this->sectionsFilter as $name) {
                $found = false;
                foreach ($sections as $section) {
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

        return array_values(array_filter($sections, static fn(Section $s): bool => $s->enabled));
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
     * @param array<int, string> $indexOfSitemapFiles
     */
    private function processSection(Section $section, array &$indexOfSitemapFiles): void
    {
        $global = $this->config->global;

        $this->messenger->info("<font color='yellow'>[{$section->name}]</font>");

        $saver = new SitemapFileSaver(
            storagePath: $section->sitemapsStorage ?? $global->sitemapsStorage,
            domain: $section->siteHref ?? $global->sitehref,
            name: $section->radical,
            separator: $global->sitemapsFilenameSeparator,
            priority: $section->urlPriority,
            changefreq: $section->urlChangefreq,
            useGzip: ($section->useGzip ?? true) && $global->useGzip,
            maxSize: $global->limitBytes,
            maxLinks: $global->limitUrls,
            dateFormatType: $global->dateFormatType,
        );

        $provider = $this->createProvider($section, $global->sleepBetweenChunks, $global->sleepBetweenSections);

        $count = 0;
        $start = microtime(true);
        foreach ($provider->yieldUrls() as [$location, $lastmod]) {
            $saver->push($location, $lastmod);
            $count++;
        }

        if ($count > 0) {
            $saver->stop();
            $indexOfSitemapFiles = array_merge($indexOfSitemapFiles, $saver->getIndex());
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

        $mainindex = $global->sitemapsMainindex;
        if (str_starts_with($mainindex, '$')) {
            $mainindex = str_replace('$', rtrim($global->sitemapsStorage, '/\\') . '/', $mainindex);
        }

        SitemapIndexWriter::write(
            wwwLocation: $global->sitemapsHref,
            fsIndexLocation: $mainindex,
            files: $indexOfSitemapFiles,
            dateFormatType: $global->dateFormatType,
        );

        $this->messenger->info("+ Generated sitemap index (".count($indexOfSitemapFiles)." files).");
    }
}
