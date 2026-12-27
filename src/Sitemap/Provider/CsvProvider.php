<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Sitemap\Provider;

use Arris\SitemapGenerator\Config\ConfigValidator;
use Arris\SitemapGenerator\Config\Section;
use Arris\SitemapGenerator\Exception\ConfigException;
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
        $raw = $this->section->raw;
        $delimiter = $raw['csv_delimiter'] ?? $raw['csv_delimeter'] ?? ',';
        $enclosure = $raw['csv_enclosure'] ?? '"';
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
            $columns = $this->mapColumns(array_map('trim', $header));

            $record = 1;
            while (($row = fgetcsv($handle, null, $delimiter, $enclosure, '')) !== false) {
                $record++;
                if ($row === [null]) {
                    continue;
                }
                $where = "Section [{$this->section->name}], CSV record {$record}";
                if (count($row) !== count($header)) {
                    throw new ConfigException("{$where}: field count does not match the header");
                }

                $id = trim($row[$columns['id']]);
                if ($id === '') {
                    throw new ConfigException("{$where}: empty ID");
                }
                if (!mb_check_encoding($id, 'UTF-8')) {
                    throw new ConfigException("{$where}: ID must be UTF-8");
                }

                $lastmod = isset($columns['lastmod']) ? trim($row[$columns['lastmod']]) : '';
                $changefreq = isset($columns['changefreq']) ? trim($row[$columns['changefreq']]) : '';
                $priority = isset($columns['priority']) ? trim($row[$columns['priority']]) : '';
                if ($changefreq !== '' && !in_array($changefreq, ConfigValidator::CHANGEFREQS, true)) {
                    throw new ConfigException("{$where}: invalid changefreq");
                }
                if ($priority !== '' && (!is_numeric($priority) || (float)$priority < 0 || (float)$priority > 1)) {
                    throw new ConfigException("{$where}: priority must be a number in range 0..1");
                }

                yield [
                    sprintf($this->section->urlLocation, $id),
                    $lastmod !== '' ? $lastmod : null,
                    $changefreq !== '' ? $changefreq : null,
                    $priority !== '' ? (float)$priority : null,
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
        $columns = [];
        foreach (['id', 'lastmod', 'changefreq', 'priority'] as $key) {
            $name = trim($this->section->raw['csv_data_' . $key] ?? '');
            if ($name === '' && $key !== 'id') {
                continue;
            }
            $matches = array_keys($header, $name, true);
            if ($name === '' || count($matches) !== 1) {
                throw new ConfigException(
                    "Section [{$this->section->name}]: expected exactly one CSV column '{$name}' for csv_data_{$key}"
                );
            }
            $columns[$key] = $matches[0];
        }
        return $columns;
    }
}
