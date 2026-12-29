<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config;

use Arris\SitemapGenerator\Exception\ConfigException;
use Arris\SitemapGenerator\Feature\SingleFileConfigValidator;

final class ConfigValidator
{
    private const SOURCES = [Section::SOURCE_SQL, Section::SOURCE_FILE, Section::SOURCE_CSV, Section::SOURCE_ROOT];
    public const CHANGEFREQS = ['always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never'];
    private const DB_DRIVERS = ['mysql', 'pgsql', 'sqlite'];
    private const SQL_FETCH_MODES = ['auto', 'stream', 'chunks'];
    private const MAX_URLS_PER_FILE = 50000;
    private const MAX_BYTES_PER_FILE = 52428800;

    /** @var array<int, string> */
    private array $warnings = [];

    /**
     * @return array<int, string>
     */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    /**
     * @param array<string, mixed> $raw
     */
    public function validate(array $raw): void
    {
        $this->warnings = [];

        $this->validateGlobal($raw);
        $this->validateOutput($raw);
        $this->validateLimits($raw);
        $this->validateSleep($raw);
        $this->validateRootPage($raw);

        if ((bool)($raw['output']['single_file'] ?? false)) {
            SingleFileConfigValidator::validate($raw);
        }

        if (isset($raw['database']) && !is_array($raw['database'])) {
            throw new ConfigException("'database' must be a mapping");
        }

        $databaseFetchMode = DatabaseSettings::DEFAULT_SQL_FETCH_MODE;
        $driver = DatabaseSettings::DEFAULT_DRIVER;

        if (isset($raw['database']) && is_array($raw['database'])) {
            $this->validateDatabase($raw['database']);
            $databaseFetchMode = (string)($raw['database']['sql_fetch_mode'] ?? DatabaseSettings::DEFAULT_SQL_FETCH_MODE);
            $driver = (string)($raw['database']['driver'] ?? DatabaseSettings::DEFAULT_DRIVER);
        }

        if (!isset($raw['sections']) || !is_array($raw['sections']) || $raw['sections'] === []) {
            throw new ConfigException("Missing required section 'sections'");
        }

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

        if ($hasEnabledSqlSection && (!isset($raw['database']) || !is_array($raw['database']))) {
            throw new ConfigException(
                "Config has enabled SQL sections but 'database' section is missing"
            );
        }
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function validateGlobal(array $raw): void
    {
        if (!isset($raw['global']) || !is_array($raw['global'])) {
            throw new ConfigException("Missing required section 'global'");
        }

        /** @var array<string, mixed> $global */
        $global = $raw['global'];

        if (isset($global['leading_zero'])) {
            throw new ConfigException("Option 'leading_zero' was renamed to 'suffix_width'");
        }

        if (!isset($global['href']) || !is_string($global['href']) || trim($global['href']) === '') {
            throw new ConfigException("Missing required option 'href' in 'global'");
        }

        foreach (['verbose', 'logging'] as $key) {
            if (isset($global[$key])) {
                $this->boolValue($global[$key], "global.{$key}");
            }
        }

        if (isset($global['log_file']) && !is_string($global['log_file'])) {
            throw new ConfigException("Option 'global.log_file' must be a string");
        }
        if ((bool)($global['logging'] ?? false) && trim((string)($global['log_file'] ?? '')) === '') {
            throw new ConfigException("Option 'global.logging' requires a non-empty 'global.log_file'");
        }

        if (isset($global['state_file'])
            && (!is_string($global['state_file']) || trim($global['state_file']) === '')
        ) {
            throw new ConfigException("Option 'global.state_file' must be a non-empty string");
        }

        $this->validateNumericOptions($global, 'global');
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function validateOutput(array $raw): void
    {
        if (!isset($raw['output']) || !is_array($raw['output'])) {
            throw new ConfigException("Missing required section 'output'");
        }

        /** @var array<string, mixed> $output */
        $output = $raw['output'];

        foreach (['directory', 'public_href', 'index_file'] as $key) {
            if (!isset($output[$key]) || !is_string($output[$key]) || trim($output[$key]) === '') {
                throw new ConfigException("Missing required option '{$key}' in 'output'");
            }
        }

        if (isset($output['filename_separator']) && !is_string($output['filename_separator'])) {
            throw new ConfigException("Option 'output.filename_separator' must be a string");
        }

        if (isset($output['gzip'])) {
            $this->boolValue($output['gzip'], 'output.gzip');
        }

        if (isset($output['single_file'])) {
            $this->boolValue($output['single_file'], 'output.single_file');
        }

        if (isset($output['use_gzip'])) {
            $this->boolValue($output['use_gzip'], 'output.use_gzip');
            $this->warnings[] = "Option 'output.use_gzip' is deprecated; use 'output.gzip'";
        }

        if (isset($output['date_format'])
            && (!is_string($output['date_format']) || trim($output['date_format']) === '')
        ) {
            throw new ConfigException("Option 'output.date_format' must be a non-empty string");
        }
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function validateLimits(array $raw): void
    {
        if (!isset($raw['limits'])) {
            return;
        }
        if (!is_array($raw['limits'])) {
            throw new ConfigException("'limits' must be a mapping");
        }

        /** @var array<string, mixed> $limits */
        $limits = $raw['limits'];

        if (isset($limits['urls_per_file'])) {
            $value = $this->intValue($limits['urls_per_file'], 'limits.urls_per_file');
            if ($value <= 0 || $value > self::MAX_URLS_PER_FILE) {
                throw new ConfigException(
                    "Option 'limits.urls_per_file' must be in range 1.." . self::MAX_URLS_PER_FILE . ", got {$value}"
                );
            }
        }

        if (isset($limits['bytes_per_file'])) {
            $value = ByteSize::parse($limits['bytes_per_file'], 'limits.bytes_per_file');
            if ($value <= 0 || $value > self::MAX_BYTES_PER_FILE) {
                throw new ConfigException(
                    "Option 'limits.bytes_per_file' must be in range 1.." . self::MAX_BYTES_PER_FILE . " bytes, got {$value}"
                );
            }
        }
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function validateSleep(array $raw): void
    {
        if (!isset($raw['sleep'])) {
            return;
        }
        if (!is_array($raw['sleep'])) {
            throw new ConfigException("'sleep' must be a mapping");
        }

        /** @var array<string, mixed> $sleep */
        $sleep = $raw['sleep'];

        foreach (['between_sections', 'between_chunks'] as $key) {
            if (isset($sleep[$key])) {
                $value = $this->intValue($sleep[$key], "sleep.{$key}");
                if ($value < 0) {
                    throw new ConfigException("Option 'sleep.{$key}' must be >= 0, got {$value}");
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function validateRootPage(array $raw): void
    {
        if (!isset($raw['root_page'])) {
            return;
        }
        if (!is_array($raw['root_page'])) {
            throw new ConfigException("'root_page' must be a mapping");
        }

        /** @var array<string, mixed> $rootPage */
        $rootPage = $raw['root_page'];

        if (isset($rootPage['enabled'])) {
            $this->boolValue($rootPage['enabled'], 'root_page.enabled');
        }

        if (isset($rootPage['file_prefix'])) {
            $prefix = $rootPage['file_prefix'];
            if (!is_string($prefix) || trim($prefix) === '') {
                throw new ConfigException("Option 'root_page.file_prefix' must be a non-empty string");
            }
            if (preg_match('#[\\\\/]#', $prefix)) {
                throw new ConfigException("Option 'root_page.file_prefix' must not contain path separators");
            }
        }
    }

    /**
     * @param array<string, mixed> $values
     */
    private function validateNumericOptions(array $values, string $scope): void
    {
        if (isset($values['suffix_width'])) {
            $value = $this->intValue($values['suffix_width'], "{$scope}.suffix_width");
            if ($value < 0 || $value > 10) {
                throw new ConfigException("Option '{$scope}.suffix_width' must be in range 0..10, got {$value}");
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
        if (isset($section['leading_zero'])) {
            throw new ConfigException("Section '{$name}': option 'leading_zero' was renamed to 'suffix_width'");
        }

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
            Section::SOURCE_CSV => $this->validateCsvSection($name, $section),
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

            if (!preg_match('/\border\s+by\b/i', $section['sql_data_request'])) {
                throw new ConfigException(
                    "Section '{$name}': 'sql_data_request' must contain an ORDER BY clause for stable pagination"
                );
            }
        } elseif (!preg_match('/\border\s+by\b/i', $section['sql_data_request'])) {
            $this->warnings[] = "Section '{$name}': 'sql_data_request' has no ORDER BY clause (allowed in stream mode, row order is not guaranteed)";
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
    private function validateCsvSection(string $name, array $section): void
    {
        $this->validateFileSection($name, $section);

        if (isset($section['csv_delimeter'])) {
            throw new ConfigException(
                "Section '{$name}': unknown option 'csv_delimeter' (did you mean 'csv_delimiter'?)"
            );
        }

        if (!isset($section['csv_data_id']) || !is_string($section['csv_data_id']) || trim($section['csv_data_id']) === '') {
            throw new ConfigException("Section '{$name}': missing 'csv_data_id'");
        }

        foreach (['csv_data_lastmod', 'csv_data_changefreq', 'csv_data_priority'] as $key) {
            if (isset($section[$key]) && !is_string($section[$key])) {
                throw new ConfigException("Section '{$name}': '{$key}' must be a column name");
            }
        }

        foreach (['csv_delimiter', 'csv_enclosure'] as $key) {
            if (isset($section[$key]) && (!is_string($section[$key]) || strlen($section[$key]) !== 1)) {
                throw new ConfigException("Section '{$name}': '{$key}' must be a single byte");
            }
        }

        $delimiter = $section['csv_delimiter'] ?? ',';
        $enclosure = $section['csv_enclosure'] ?? '"';
        if ($delimiter === $enclosure) {
            throw new ConfigException("Section '{$name}': CSV delimiter and enclosure must differ");
        }
    }

    /**
     * @param array<string, mixed> $section
     */
    private function isEnabled(array $section): bool
    {
        return (bool)($section['enabled'] ?? true);
    }

    private function boolValue(mixed $value, string $option): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) && ($value === 0 || $value === 1)) {
            return $value === 1;
        }
        throw new ConfigException("Option '{$option}' must be a boolean");
    }

    private function intValue(mixed $value, string $option): int
    {
        if (!is_int($value) && !(is_string($value) && preg_match('/^-?\d+$/', $value))) {
            throw new ConfigException("Option '{$option}' must be an integer");
        }

        return (int)$value;
    }
}
