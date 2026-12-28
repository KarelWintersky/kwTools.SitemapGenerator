<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config;

use Arris\SitemapGenerator\Exception\ConfigException;

final class ConfigValidator
{
    private const SOURCES = [Section::SOURCE_SQL, Section::SOURCE_FILE, Section::SOURCE_ROOT];
    private const CHANGEFREQS = ['always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never'];
    private const DB_DRIVERS = ['mysql', 'pgsql', 'sqlite'];
    private const SQL_FETCH_MODES = ['auto', 'stream', 'chunks'];
    private const MAX_URLS_PER_FILE = 50000;
    private const MAX_BYTES_PER_FILE = 52428800;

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

        $databaseFetchMode = (string)($raw['database']['sql_fetch_mode'] ?? DatabaseSettings::DEFAULT_SQL_FETCH_MODE);
        $driver = (string)($raw['database']['driver'] ?? DatabaseSettings::DEFAULT_DRIVER);
        $hasEnabledSqlSection = false;

        foreach ($raw['sections'] as $name => $section) {
            if (!is_array($section)) {
                throw new ConfigException("Section '{$name}' must be a mapping");
            }
            $name = (string)$name;
            $this->validateSection($name, $section, $databaseFetchMode, $driver);

            if ($this->isEnabled($section) && ($section['source'] ?? null) === Section::SOURCE_SQL) {
                $hasEnabledSqlSection = true;
            }
        }

        if ($hasEnabledSqlSection) {
            if (!isset($raw['database']) || !is_array($raw['database'])) {
                throw new ConfigException(
                    "Config has enabled SQL sections but 'database' section is missing"
                );
            }
            $this->validateDatabase($raw['database']);
        } elseif (isset($raw['database']) && is_array($raw['database'])) {
            $this->validateDatabase($raw['database']);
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
            if (!isset($global[$key]) || !is_string($global[$key]) || trim($global[$key]) === '') {
                throw new ConfigException("Missing required option '{$key}' in 'global_settings'");
            }
        }

        if (isset($global['limit_urls'])) {
            $limit = $this->intValue($global['limit_urls'], 'global_settings.limit_urls');
            if ($limit <= 0 || $limit > self::MAX_URLS_PER_FILE) {
                throw new ConfigException(
                    "Option 'limit_urls' must be in range 1.." . self::MAX_URLS_PER_FILE . ", got {$limit}"
                );
            }
        }

        if (isset($global['limit_bytes'])) {
            $limit = $this->intValue($global['limit_bytes'], 'global_settings.limit_bytes');
            if ($limit <= 0 || $limit > self::MAX_BYTES_PER_FILE) {
                throw new ConfigException(
                    "Option 'limit_bytes' must be in range 1.." . self::MAX_BYTES_PER_FILE . ", got {$limit}"
                );
            }
        }

        foreach (['sleep_between_sections', 'sleep_between_chunks'] as $key) {
            if (isset($global[$key])) {
                $value = $this->intValue($global[$key], "global_settings.{$key}");
                if ($value < 0) {
                    throw new ConfigException("Option '{$key}' must be >= 0, got {$value}");
                }
            }
        }

        if (isset($global['date_format_type'])
            && (!is_string($global['date_format_type']) || trim($global['date_format_type']) === '')
        ) {
            throw new ConfigException("Option 'date_format_type' must be a non-empty string");
        }

        if (isset($global['state_file'])
            && (!is_string($global['state_file']) || trim($global['state_file']) === '')
        ) {
            throw new ConfigException("Option 'state_file' must be a non-empty string");
        }

        $this->validateNumericOptions($global, 'global_settings');
    }

    /**
     * @param array<string, mixed> $values
     */
    private function validateNumericOptions(array $values, string $scope): void
    {
        if (isset($values['leading_zero'])) {
            $value = $this->intValue($values['leading_zero'], "{$scope}.leading_zero");
            if ($value < 0 || $value > 10) {
                throw new ConfigException("Option '{$scope}.leading_zero' must be in range 0..10, got {$value}");
            }
        }

        foreach (['offset', 'limit', 'starting_suffix'] as $key) {
            if (isset($values[$key])) {
                $value = $this->intValue($values[$key], "{$scope}.{$key}");
                if ($value < 0) {
                    throw new ConfigException("Option '{$scope}.{$key}' must be >= 0, got {$value}");
                }
            }
        }

        if (isset($values['refresh_interval'])) {
            Duration::parse($values['refresh_interval'], "{$scope}.refresh_interval");
        }
    }

    /**
     * @param array<string, mixed> $database
     */
    private function validateDatabase(array $database): void
    {
        $driver = $database['driver'] ?? DatabaseSettings::DEFAULT_DRIVER;
        if (!is_string($driver) || !in_array($driver, self::DB_DRIVERS, true)) {
            throw new ConfigException(
                "Unsupported database driver '" . (string)$driver . "' (allowed: " . implode(', ', self::DB_DRIVERS) . ')'
            );
        }

        if (!isset($database['hostname']) || !is_string($database['hostname']) || trim($database['hostname']) === '') {
            throw new ConfigException("Missing required option 'database.hostname'");
        }

        if ($driver !== 'sqlite') {
            foreach (['database', 'username'] as $key) {
                if (!isset($database[$key]) || !is_string($database[$key]) || trim($database[$key]) === '') {
                    throw new ConfigException("Missing required option 'database.{$key}'");
                }
            }
        }

        if (isset($database['port']) && !is_numeric($database['port'])) {
            throw new ConfigException("Option 'database.port' must be numeric");
        }

        if (isset($database['sql_fetch_mode'])) {
            $this->validateSqlFetchMode($database['sql_fetch_mode'], 'database.sql_fetch_mode');
        }
    }

    /**
     * @param array<string, mixed> $section
     */
    private function validateSection(string $name, array $section, string $databaseFetchMode, string $driver): void
    {
        if (!$this->isEnabled($section)) {
            return;
        }

        $source = $section['source'] ?? null;

        if (!in_array($source, self::SOURCES, true)) {
            throw new ConfigException(
                "Section '{$name}': invalid or missing 'source' (allowed: " . implode(', ', self::SOURCES) . ')'
            );
        }

        if ($source !== Section::SOURCE_ROOT) {
            $urlLocation = $section['url_location'] ?? null;
            if (!is_string($urlLocation) || trim($urlLocation) === '') {
                throw new ConfigException("Section '{$name}': missing 'url_location'");
            }
            if (!str_contains($urlLocation, '%s')) {
                throw new ConfigException("Section '{$name}': 'url_location' must contain '%s' placeholder");
            }
        }

        if (isset($section['url_priority'])) {
            if (!is_numeric($section['url_priority'])) {
                throw new ConfigException("Section '{$name}': 'url_priority' must be numeric");
            }
            $priority = (float)$section['url_priority'];
            if ($priority < 0 || $priority > 1) {
                throw new ConfigException("Section '{$name}': 'url_priority' must be in range 0..1");
            }
        }

        if (isset($section['url_changefreq'])) {
            if (!is_string($section['url_changefreq'])
                || !in_array($section['url_changefreq'], self::CHANGEFREQS, true)
            ) {
                throw new ConfigException(
                    "Section '{$name}': invalid 'url_changefreq' (allowed: " . implode(', ', self::CHANGEFREQS) . ')'
                );
            }
        }

        if (isset($section['lastmod']) && !is_string($section['lastmod'])) {
            throw new ConfigException("Section '{$name}': 'lastmod' must be a string");
        }

        if (isset($section['filename_mask'])) {
            if (!is_string($section['filename_mask']) || trim($section['filename_mask']) === '') {
                throw new ConfigException("Section '{$name}': 'filename_mask' must be a non-empty string");
            }
            $mask = $section['filename_mask'];
            if (substr_count($mask, '%s') !== 1) {
                throw new ConfigException("Section '{$name}': 'filename_mask' must contain exactly one '%s' placeholder");
            }
            if (preg_match('#[\\\\/]#', $mask)) {
                throw new ConfigException("Section '{$name}': 'filename_mask' must not contain path separators");
            }
            if (preg_match('/\.(xml\.gz|xml|gz)$/i', $mask)) {
                throw new ConfigException(
                    "Section '{$name}': 'filename_mask' must not include an extension (.xml/.gz is added automatically)"
                );
            }
        }

        if (isset($section['sql_fetch_mode'])) {
            $this->validateSqlFetchMode($section['sql_fetch_mode'], "Section '{$name}'.sql_fetch_mode");
        }

        $this->validateNumericOptions($section, "Section '{$name}'");

        match ($source) {
            Section::SOURCE_SQL => $this->validateSqlSection($name, $section, $databaseFetchMode, $driver),
            Section::SOURCE_FILE => $this->validateFileSection($name, $section),
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $section
     */
    private function validateSqlSection(string $name, array $section, string $databaseFetchMode, string $driver): void
    {
        foreach (['sql_data_request', 'sql_data_id', 'sql_data_lastmod'] as $key) {
            if (!isset($section[$key]) || !is_string($section[$key]) || trim($section[$key]) === '') {
                throw new ConfigException("Section '{$name}': missing '{$key}'");
            }
        }

        $mode = isset($section['sql_fetch_mode']) ? (string)$section['sql_fetch_mode'] : $databaseFetchMode;
        if ($mode === 'auto') {
            $mode = $driver === 'pgsql' ? 'chunks' : 'stream';
        }

        if ($mode === 'chunks') {
            foreach (['sql_count_request', 'sql_count_value'] as $key) {
                if (!isset($section[$key]) || !is_string($section[$key]) || trim($section[$key]) === '') {
                    throw new ConfigException("Section '{$name}': missing '{$key}' (required for sql_fetch_mode=chunks)");
                }
            }
        }

        if (!preg_match('/\border\s+by\b/i', $section['sql_data_request'])) {
            throw new ConfigException(
                "Section '{$name}': 'sql_data_request' must contain an ORDER BY clause for stable pagination"
            );
        }

        if (preg_match('/\blimit\b/i', $section['sql_data_request'])) {
            throw new ConfigException(
                "Section '{$name}': 'sql_data_request' must not contain LIMIT (it is added automatically)"
            );
        }
    }

    private function validateSqlFetchMode(mixed $value, string $option): void
    {
        if (!is_string($value) || !in_array($value, self::SQL_FETCH_MODES, true)) {
            throw new ConfigException(
                "Option '{$option}' must be one of: " . implode(', ', self::SQL_FETCH_MODES)
            );
        }
    }

    /**
     * @param array<string, mixed> $section
     */
    private function validateFileSection(string $name, array $section): void
    {
        if (!isset($section['filename']) || !is_string($section['filename']) || trim($section['filename']) === '') {
            throw new ConfigException("Section '{$name}': missing 'filename'");
        }
    }

    /**
     * @param array<string, mixed> $section
     */
    private function isEnabled(array $section): bool
    {
        return (bool)($section['enabled'] ?? true);
    }

    private function intValue(mixed $value, string $option): int
    {
        if (!is_int($value) && !(is_string($value) && preg_match('/^-?\d+$/', $value))) {
            throw new ConfigException("Option '{$option}' must be an integer");
        }

        return (int)$value;
    }
}
