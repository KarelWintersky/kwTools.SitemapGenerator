<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config;

use Arris\SitemapGenerator\Exception\ConfigException;

final class ConfigValidator
{
    private const SOURCES = [Section::SOURCE_SQL, Section::SOURCE_FILE, Section::SOURCE_ROOT];

    /**
     * @param array<string, mixed> $raw
     */
    public function validate(array $raw): void
    {
        $this->validateGlobal($raw);

        if (isset($raw['database']) && !is_array($raw['database'])) {
            throw new ConfigException("'database' must be a mapping");
        }

        if (!isset($raw['sections']) || !is_array($raw['sections']) || $raw['sections'] === []) {
            throw new ConfigException("Missing required section 'sections'");
        }

        foreach ($raw['sections'] as $name => $section) {
            if (!is_array($section)) {
                throw new ConfigException("Section '{$name}' must be a mapping");
            }
            $this->validateSection((string)$name, $section);
        }
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function validateGlobal(array $raw): void
    {
        if (!isset($raw['global_settings']) || !is_array($raw['global_settings'])) {
            throw new ConfigException("Missing required section 'global_settings'");
        }

        $global = $raw['global_settings'];

        foreach (['sitehref', 'sitemaps_href', 'sitemaps_storage', 'sitemaps_mainindex'] as $key) {
            if (empty($global[$key])) {
                throw new ConfigException("Missing required option '{$key}' in 'global_settings'");
            }
        }
    }

    /**
     * @param array<string, mixed> $section
     */
    private function validateSection(string $name, array $section): void
    {
        $source = $section['source'] ?? null;

        if (!in_array($source, self::SOURCES, true)) {
            throw new ConfigException(
                "Section '{$name}': invalid or missing 'source' (allowed: " . implode(', ', self::SOURCES) . ')'
            );
        }

        if (empty($section['url_location']) && $source !== Section::SOURCE_ROOT) {
            throw new ConfigException("Section '{$name}': missing 'url_location'");
        }

        match ($source) {
            Section::SOURCE_SQL => $this->validateSqlSection($name, $section),
            Section::SOURCE_FILE => $this->validateFileSection($name, $section),
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $section
     */
    private function validateSqlSection(string $name, array $section): void
    {
        foreach (['sql_count_request', 'sql_count_value', 'sql_data_request', 'sql_data_id', 'sql_data_lastmod'] as $key) {
            if (empty($section[$key])) {
                throw new ConfigException("Section '{$name}': missing '{$key}'");
            }
        }
    }

    /**
     * @param array<string, mixed> $section
     */
    private function validateFileSection(string $name, array $section): void
    {
        if (empty($section['filename'])) {
            throw new ConfigException("Section '{$name}': missing 'filename'");
        }
    }
}
