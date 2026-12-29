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

    private const GLOBAL_KEYS = [
        'href', 'verbose', 'logging', 'log_file', 'state_file', 'suffix_width',
        'offset', 'limit', 'starting_suffix', 'refresh_interval', 'transactional',
    ];

    private const GLOBAL_LEGACY_KEYS = [
        'sitehref' => 'href',
        'sitemaps_storage' => 'output.directory',
        'sitemaps_href' => 'output.public_href',
        'sitemaps_mainindex' => 'output.index_file',
        'sitemaps_filename_separator' => 'output.filename_separator',
        'use_gzip' => 'output.gzip',
        'date_format_type' => 'output.date_format',
        'limit_urls' => 'limits.urls_per_file',
        'limit_bytes' => 'limits.bytes_per_file',
        'include_root_page' => 'root_page.enabled / root_page.file_prefix',
        'sleep_between_sections' => 'sleep.between_sections',
        'sleep_between_chunks' => 'sleep.between_chunks',
        'db_section_suffix' => '',
        'locale' => '',
    ];

    private const OUTPUT_KEYS = [
        'directory', 'public_href', 'index_file', 'filename_separator',
        'gzip', 'use_gzip', 'date_format', 'single_file',
    ];

    private const LIMITS_KEYS = ['urls_per_file', 'bytes_per_file'];
    private const SLEEP_KEYS = ['between_sections', 'between_chunks'];
    private const DATABASE_KEYS = [
        'driver', 'hostname', 'port', 'username', 'password', 'database',
        'charset', 'charset_collate', 'sql_fetch_mode',
    ];
    private const ROOT_PAGE_KEYS = ['enabled', 'file_prefix'];

    private const SECTION_TOP_KEYS = [
        'enabled', 'source', 'radical', 'filename_mask', 'suffix_width', 'starting_suffix',
        'refresh_interval', 'lastmod', 'use_gzip', 'sitemaps_storage', 'site_href',
        'url', 'sql', 'csv', 'file', 'sleep',
    ];

    private const SECTION_LEGACY_KEYS = [
        'url_location' => 'url.location',
        'url_priority' => 'url.priority',
        'url_changefreq' => 'url.changefreq',
        'sql_count_request' => 'sql.count_request',
        'sql_count_value' => 'sql.count_value',
        'sql_data_request' => 'sql.data_request',
        'sql_data_id' => 'sql.data_id',
        'sql_data_lastmod' => 'sql.data_lastmod',
        'sql_fetch_mode' => 'sql.fetch_mode',
        'offset' => 'sql.offset',
        'limit' => 'sql.limit',
        'csv_data_id' => 'csv.data_id',
        'csv_data_lastmod' => 'csv.data_lastmod',
        'csv_data_changefreq' => 'csv.data_changefreq',
        'csv_data_priority' => 'csv.data_priority',
        'csv_delimiter' => 'csv.delimiter',
        'csv_enclosure' => 'csv.enclosure',
        'filename' => 'file.path',
        'sleep_between_sections' => 'sleep.between_sections',
        'sleep_between_chunks' => 'sleep.between_chunks',
        'sitehref' => 'site_href',
    ];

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

        $transactional = $raw['global']['transactional'] ?? false;
        if (is_bool($transactional)) {
            $transactional = $transactional ? 'full' : 'none';
        }
        if ((bool)($raw['output']['single_file'] ?? false) && $transactional !== 'none') {
            $this->warnings[] = "Option 'global.transactional' is ignored when 'output.single_file' is true";
        }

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

        foreach ($global as $key => $value) {
            $key = (string)$key;
            if ($key === 'leading_zero') {
                throw new ConfigException("Option 'leading_zero' was renamed to 'suffix_width'");
            }
            if (array_key_exists($key, self::GLOBAL_LEGACY_KEYS)) {
                $target = self::GLOBAL_LEGACY_KEYS[$key];
                if ($target === '') {
                    throw new ConfigException("Option '{$key}' is no longer supported (removed)");
                }
                throw new ConfigException("Option '{$key}' is not allowed, use '{$target}'");
            }
            if (!in_array($key, self::GLOBAL_KEYS, true)) {
                $this->warnings[] = "Option 'global.{$key}' is unknown (ignored)";
            }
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

        if (array_key_exists('transactional', $global)) {
            $value = $global['transactional'];
            $valid = is_bool($value)
                || (is_string($value) && in_array($value, GlobalSettings::TRANSACTIONAL_VALUES, true));
            if (!$valid) {
                throw new ConfigException(
                    "Option 'global.transactional' must be false, true, or one of: "
                    . implode(', ', GlobalSettings::TRANSACTIONAL_VALUES)
                );
            }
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
        $this->warnUnknownOptionKeys('output', $output, self::OUTPUT_KEYS);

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
        $this->warnUnknownOptionKeys('limits', $limits, self::LIMITS_KEYS);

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
        $this->warnUnknownOptionKeys('sleep', $sleep, self::SLEEP_KEYS);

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
        $this->warnUnknownOptionKeys('root_page', $rootPage, self::ROOT_PAGE_KEYS);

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
        $this->warnUnknownOptionKeys('database', $database, self::DATABASE_KEYS);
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
        $source = (string)($section['source'] ?? '');

        foreach ($section as $key => $value) {
            $key = (string)$key;
            if ($key === 'leading_zero') {
                throw new ConfigException("Section '{$name}': option 'leading_zero' was renamed to 'suffix_width'");
            }
            if ($key === 'csv_delimeter') {
                throw new ConfigException(
                    "Section '{$name}': option 'csv_delimeter' is not allowed (did you mean 'csv.delimiter'?)"
                );
            }
            if (isset(self::SECTION_LEGACY_KEYS[$key])) {
                $target = self::SECTION_LEGACY_KEYS[$key];
                if ($key === 'filename') {
                    $target = $source === Section::SOURCE_CSV ? 'csv.path' : 'file.path';
                }
                throw new ConfigException(
                    "Section '{$name}': option '{$key}' is not allowed, use '{$target}'"
                );
            }
            if (!in_array($key, self::SECTION_TOP_KEYS, true)) {
                $this->warnings[] = "Section '{$name}': unknown option '{$key}' (ignored)";
            }
        }

        if (!$this->isEnabled($section)) {
            return;
        }

        if (!in_array($source, self::SOURCES, true)) {
            throw new ConfigException(
                "Section '{$name}': invalid or missing 'source' (allowed: " . implode(', ', self::SOURCES) . ')'
            );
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

        $this->validateNumericOptions($section, "Section '{$name}'");
        $this->validateUrlBlock($name, $section, $source);
        $this->validateSleepBlock($name, $section);

        match ($source) {
            Section::SOURCE_SQL => $this->validateSqlSection($name, $section, $databaseFetchMode, $driver),
            Section::SOURCE_CSV => $this->validateCsvSection($name, $section),
            Section::SOURCE_FILE => $this->validateFileSection($name, $section),
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $section
     */
    private function validateUrlBlock(string $name, array $section, string $source): void
    {
        if (isset($section['url']) && !is_array($section['url'])) {
            throw new ConfigException("Section '{$name}': 'url' must be a mapping");
        }
        /** @var array<string, mixed> $url */
        $url = is_array($section['url'] ?? null) ? $section['url'] : [];
        $this->warnUnknownBlockKeys($name, 'url', $url, ['location', 'priority', 'changefreq']);

        if ($source !== Section::SOURCE_ROOT) {
            $location = $url['location'] ?? null;
            if (!is_string($location) || trim($location) === '') {
                throw new ConfigException("Section '{$name}': missing 'url.location'");
            }
            if (!str_contains($location, '%s')) {
                throw new ConfigException("Section '{$name}': 'url.location' must contain '%s' placeholder");
            }
        } elseif (isset($url['location']) && !is_string($url['location'])) {
            throw new ConfigException("Section '{$name}': 'url.location' must be a string");
        }

        if (isset($url['priority'])) {
            if (!is_numeric($url['priority'])) {
                throw new ConfigException("Section '{$name}': 'url.priority' must be numeric");
            }
            $priority = (float)$url['priority'];
            if ($priority < 0 || $priority > 1) {
                throw new ConfigException("Section '{$name}': 'url.priority' must be in range 0..1");
            }
        }

        if (isset($url['changefreq'])) {
            if (!is_string($url['changefreq']) || !in_array($url['changefreq'], self::CHANGEFREQS, true)) {
                throw new ConfigException(
                    "Section '{$name}': invalid 'url.changefreq' (allowed: " . implode(', ', self::CHANGEFREQS) . ')'
                );
            }
        }
    }

    /**
     * @param array<string, mixed> $section
     */
    private function validateSleepBlock(string $name, array $section): void
    {
        if (!isset($section['sleep'])) {
            return;
        }
        if (!is_array($section['sleep'])) {
            throw new ConfigException("Section '{$name}': 'sleep' must be a mapping");
        }
        /** @var array<string, mixed> $sleep */
        $sleep = $section['sleep'];
        $this->warnUnknownBlockKeys($name, 'sleep', $sleep, ['between_sections', 'between_chunks']);

        foreach (['between_sections', 'between_chunks'] as $key) {
            if (isset($sleep[$key])) {
                $value = $this->intValue($sleep[$key], "Section '{$name}'.sleep.{$key}");
                if ($value < 0) {
                    throw new ConfigException("Section '{$name}': 'sleep.{$key}' must be >= 0, got {$value}");
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $section
     */
    private function validateSqlSection(string $name, array $section, string $databaseFetchMode, string $driver): void
    {
        if (!isset($section['sql']) || !is_array($section['sql'])) {
            throw new ConfigException("Section '{$name}': missing 'sql' block");
        }
        /** @var array<string, mixed> $sql */
        $sql = $section['sql'];
        $this->warnUnknownBlockKeys($name, 'sql', $sql, [
            'fetch_mode', 'offset', 'limit', 'count_request', 'count_value',
            'data_request', 'data_id', 'data_lastmod',
        ]);

        if (isset($sql['fetch_mode'])) {
            $this->validateSqlFetchMode($sql['fetch_mode'], "Section '{$name}'.sql.fetch_mode");
        }

        foreach (['offset', 'limit'] as $key) {
            if (isset($sql[$key])) {
                $value = $this->intValue($sql[$key], "Section '{$name}'.sql.{$key}");
                if ($value < 0) {
                    throw new ConfigException("Section '{$name}': 'sql.{$key}' must be >= 0, got {$value}");
                }
            }
        }

        foreach (['data_request', 'data_id', 'data_lastmod'] as $key) {
            if (!isset($sql[$key]) || !is_string($sql[$key]) || trim($sql[$key]) === '') {
                throw new ConfigException("Section '{$name}': missing 'sql.{$key}'");
            }
        }

        $mode = isset($sql['fetch_mode']) ? (string)$sql['fetch_mode'] : $databaseFetchMode;
        if ($mode === 'auto') {
            $mode = $driver === 'pgsql' ? 'chunks' : 'stream';
        }

        if ($mode === 'chunks') {
            foreach (['count_request', 'count_value'] as $key) {
                if (!isset($sql[$key]) || !is_string($sql[$key]) || trim($sql[$key]) === '') {
                    throw new ConfigException("Section '{$name}': missing 'sql.{$key}' (required for sql.fetch_mode=chunks)");
                }
            }

            if (!preg_match('/\border\s+by\b/i', $sql['data_request'])) {
                throw new ConfigException(
                    "Section '{$name}': 'sql.data_request' must contain an ORDER BY clause for stable pagination"
                );
            }
        } elseif (!preg_match('/\border\s+by\b/i', $sql['data_request'])) {
            $this->warnings[] = "Section '{$name}': 'sql.data_request' has no ORDER BY clause (allowed in stream mode, row order is not guaranteed)";
        }

        if (preg_match('/\blimit\b/i', $sql['data_request'])) {
            throw new ConfigException(
                "Section '{$name}': 'sql.data_request' must not contain LIMIT (it is added automatically)"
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
        if (isset($section['file']) && !is_array($section['file'])) {
            throw new ConfigException("Section '{$name}': 'file' must be a mapping");
        }
        /** @var array<string, mixed> $file */
        $file = is_array($section['file'] ?? null) ? $section['file'] : [];
        $this->warnUnknownBlockKeys($name, 'file', $file, ['path']);

        if (!isset($file['path']) || !is_string($file['path']) || trim($file['path']) === '') {
            throw new ConfigException("Section '{$name}': missing 'file.path'");
        }
    }

    /**
     * @param array<string, mixed> $section
     */
    private function validateCsvSection(string $name, array $section): void
    {
        if (isset($section['csv']) && !is_array($section['csv'])) {
            throw new ConfigException("Section '{$name}': 'csv' must be a mapping");
        }
        /** @var array<string, mixed> $csv */
        $csv = is_array($section['csv'] ?? null) ? $section['csv'] : [];
        if (array_key_exists('delimeter', $csv)) {
            throw new ConfigException(
                "Section '{$name}': unknown option 'csv.delimeter' (did you mean 'csv.delimiter'?)"
            );
        }
        $this->warnUnknownBlockKeys($name, 'csv', $csv, [
            'path', 'data_id', 'data_lastmod', 'data_changefreq', 'data_priority', 'delimiter', 'enclosure',
        ]);

        if (!isset($csv['path']) || !is_string($csv['path']) || trim($csv['path']) === '') {
            throw new ConfigException("Section '{$name}': missing 'csv.path'");
        }
        if (!isset($csv['data_id']) || !is_string($csv['data_id']) || trim($csv['data_id']) === '') {
            throw new ConfigException("Section '{$name}': missing 'csv.data_id'");
        }

        foreach (['data_lastmod', 'data_changefreq', 'data_priority'] as $key) {
            if (isset($csv[$key]) && !is_string($csv[$key])) {
                throw new ConfigException("Section '{$name}': 'csv.{$key}' must be a column name");
            }
        }

        foreach (['delimiter', 'enclosure'] as $key) {
            if (isset($csv[$key]) && (!is_string($csv[$key]) || strlen($csv[$key]) !== 1)) {
                throw new ConfigException("Section '{$name}': 'csv.{$key}' must be a single byte");
            }
        }

        $delimiter = $csv['delimiter'] ?? ',';
        $enclosure = $csv['enclosure'] ?? '"';
        if ($delimiter === $enclosure) {
            throw new ConfigException("Section '{$name}': CSV delimiter and enclosure must differ");
        }
    }

    /**
     * @param array<string, mixed> $values
     * @param array<int, string>   $allowed
     */
    private function warnUnknownOptionKeys(string $prefix, array $values, array $allowed): void
    {
        foreach ($values as $key => $value) {
            if (!in_array((string)$key, $allowed, true)) {
                $this->warnings[] = "Option '{$prefix}.{$key}' is unknown (ignored)";
            }
        }
    }

    /**
     * @param array<string, mixed> $block
     * @param array<int, string>   $allowed
     */
    private function warnUnknownBlockKeys(string $name, string $blockName, array $block, array $allowed): void
    {
        foreach ($block as $key => $value) {
            if (!in_array((string)$key, $allowed, true)) {
                $this->warnings[] = "Section '{$name}': unknown option '{$blockName}.{$key}' (ignored)";
            }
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
