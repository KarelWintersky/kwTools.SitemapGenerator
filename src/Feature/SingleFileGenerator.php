<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Feature;

use Arris\Database\Connector;
use Arris\SitemapGenerator\Config\Config;
use Arris\SitemapGenerator\Config\ConfigRules;
use Arris\SitemapGenerator\Config\Section;
use Arris\SitemapGenerator\Database\ConnectionFactory;
use Arris\SitemapGenerator\Exception\ConfigException;
use Arris\SitemapGenerator\Output\Messenger;
use Arris\SitemapGenerator\Sitemap\Provider\CsvProvider;
use Arris\SitemapGenerator\Sitemap\Provider\FileProvider;
use Arris\SitemapGenerator\Sitemap\Provider\RootProvider;
use Arris\SitemapGenerator\Sitemap\Provider\SqlProvider;

final class SingleFileGenerator
{
    private ?Connector $connector = null;

    public function __construct(
        private readonly Config $config,
        private readonly Messenger $messenger,
    ) {
    }

    public function generate(): void
    {
        $startTime = microtime(true);
        $this->messenger->info("<strong>Generating sitemap</strong>");

        try {
            $global = $this->config->global;
            $sections = $this->getConfiguredSections();
            $this->connectIfNeeded($sections);

            $outputPath = $this->resolveIndexPath();
            $saver = new SingleFileSaver(
                outputPath: $outputPath,
                domain: $global->href,
                dateFormat: $global->output->dateFormat,
                maxLinks: $global->limits->urlsPerFile,
                maxSize: $global->limits->bytesPerFile,
            );

            $total = 0;

            foreach ($sections as $section) {
                $this->messenger->info("<font color='yellow'>[{$section->name}]</font>");

                $provider = $this->createProvider($section, $global->sleep->betweenChunks);
                $count = 0;
                $start = microtime(true);

                foreach ($provider->yieldUrls() as $urlData) {
                    $location = (string)$urlData[0];
                    $lastmod = $urlData[1] ?? null;
                    $rowChangefreq = $urlData[3] ?? null;
                    $rowPriority = $urlData[4] ?? null;

                    $changefreq = $rowChangefreq ?? $section->url->changefreq;
                    $priority = $rowPriority;
                    if ($priority === null) {
                        $priority = $section->url->priority;
                    } else {
                        $priority = (float)$priority;
                    }

                    $saver->push($location, $lastmod, $changefreq, $priority);
                    $count++;
                }
                $total += $count;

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
            }

            if ($total === 0) {
                $this->messenger->warning('No sitemap URLs generated; sitemap index is left unchanged.');
            } else {
                $saver->stop();
                $this->messenger->info("+ Generated single-file sitemap ({$total} URLs) to {$outputPath}.");
            }

            $this->messenger->info("<strong>Finished.</strong>");
            $this->messenger->info('Total spent time:  <strong>' . round(microtime(true) - $startTime, 2) . '</strong> seconds.');
            $this->messenger->info('Peak memory usage: <strong>' . (memory_get_peak_usage(true) >> 10) . '</strong> Kbytes.');
        } finally {
            $this->connector = null;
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
                . 'Add [database] section or use file/csv/root sources.'
            );
        }

        $this->connector = ConnectionFactory::connect($this->config->database);
        $this->messenger->info('Database connection established.');
    }

    private function createProvider(Section $section, int $globalSleepChunks): \Arris\SitemapGenerator\Sitemap\Provider\DataProviderInterface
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
                offset: $section->sql !== null && $section->sql->offset !== null
                    ? $section->sql->offset
                    : $this->config->global->offset,
                limit: $section->sql !== null && $section->sql->limit !== null
                    ? $section->sql->limit
                    : $this->config->global->limit,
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

    private function resolveIndexPath(): string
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
}
