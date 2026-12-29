<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Sitemap\Provider;

use Arris\SitemapGenerator\Config\ConfigValidator;
use Arris\SitemapGenerator\Config\Section;
use Arris\SitemapGenerator\Exception\ConfigException;
use Arris\SitemapGenerator\Exception\SitemapGeneratorException;
use Arris\SitemapGenerator\Sitemap\SitemapFileSaver;
use Generator;

final class CsvProvider implements DataProviderInterface
{
    public function __construct(
        private readonly Section $section,
        private readonly string $configDir,
    ) {
    }

    public function yieldUrls(): Generator
    {
        $csv = $this->section->csv ?? throw new ConfigException(
            "Section [{$this->section->name}]: missing 'csv' settings"
        );
        $delimiter = $csv->delimiter;
        $enclosure = $csv->enclosure;
        $handle = SourceFile::open($this->section, $this->configDir);

        try {
            // BOM нужно убрать до разбора первого поля в кавычках.
            if (fread($handle, 3) !== "\xEF\xBB\xBF") {
                rewind($handle);
            }

            $header = fgetcsv($handle, null, $delimiter, $enclosure, '');
            if ($header === false || $header === [null]) {
                throw new ConfigException("Section [{$this->section->name}]: missing CSV header");
            }
            $headerCount = count($header);
            $header = array_map(static fn(mixed $value): string => trim((string)$value), $header);
            $columns = $this->mapColumns($header);

            $record = 1;
            while (($row = fgetcsv($handle, null, $delimiter, $enclosure, '')) !== false) {
                $record++;
                if ($row === [null]) {
                    continue;
                }

                $where = "Section [{$this->section->name}], CSV record {$record}";

                if (count($row) !== $headerCount) {
                    throw new ConfigException("{$where}: field count does not match the header");
                }

                $id = trim((string)$row[$columns['id']]);
                if ($id === '') {
                    throw new ConfigException("{$where}: empty ID");
                }
                if (!mb_check_encoding($id, 'UTF-8')) {
                    throw new ConfigException("{$where}: ID must be UTF-8");
                }

                $lastmodCell = isset($columns['lastmod']) ? trim((string)$row[$columns['lastmod']]) : '';
                if ($lastmodCell !== '') {
                    try {
                        SitemapFileSaver::formatDate($lastmodCell);
                    } catch (SitemapGeneratorException) {
                        throw new ConfigException("{$where}: invalid lastmod value");
                    }
                    $lastmod = $lastmodCell;
                } else {
                    $lastmod = $this->section->lastmod === 'NOW()' ? null : $this->section->lastmod;
                }

                $changefreqCell = isset($columns['changefreq']) ? trim((string)$row[$columns['changefreq']]) : '';
                if ($changefreqCell !== '') {
                    if (!in_array($changefreqCell, ConfigValidator::CHANGEFREQS, true)) {
                        throw new ConfigException("{$where}: invalid changefreq");
                    }
                    $changefreq = $changefreqCell;
                } else {
                    $changefreq = $this->section->url->changefreq;
                }

                $priorityCell = isset($columns['priority']) ? trim((string)$row[$columns['priority']]) : '';
                if ($priorityCell !== '') {
                    if (!is_numeric($priorityCell) || (float)$priorityCell < 0 || (float)$priorityCell > 1) {
                        throw new ConfigException("{$where}: priority must be a number in range 0..1");
                    }
                    $priority = (float)$priorityCell;
                } else {
                    $priority = $this->section->url->priority;
                }

                yield [
                    sprintf($this->section->url->location, $id),
                    $lastmod,
                    $id,
                    $changefreq,
                    $priority,
                ];
            }

            if (!feof($handle)) {
                throw new ConfigException("Section [{$this->section->name}]: error reading CSV");
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param array<int, string> $header
     * @return array<string, int>
     */
    private function mapColumns(array $header): array
    {
        $csv = $this->section->csv;
        if ($csv === null) {
            throw new ConfigException("Section [{$this->section->name}]: missing 'csv' settings");
        }

        $names = [
            'id' => $csv->dataId,
            'lastmod' => $csv->dataLastmod ?? '',
            'changefreq' => $csv->dataChangefreq ?? '',
            'priority' => $csv->dataPriority ?? '',
        ];

        $columns = [];
        foreach ($names as $key => $rawName) {
            $name = trim($rawName);
            if ($name === '') {
                if ($key === 'id') {
                    throw new ConfigException(
                        "Section [{$this->section->name}]: missing 'csv.data_id'"
                    );
                }
                continue;
            }

            $matches = array_keys($header, $name, true);
            if (count($matches) !== 1) {
                throw new ConfigException(
                    "Section [{$this->section->name}]: expected exactly one CSV column '{$name}' for csv.data_{$key}"
                );
            }
            $columns[$key] = $matches[0];
        }

        return $columns;
    }
}
