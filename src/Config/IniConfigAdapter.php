<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config;

use Arris\SitemapGenerator\Exception\ConfigException;

final class IniConfigAdapter
{
    /**
     * Читает legacy INI-конфиг и преобразует его в актуальную схему (массив для ConfigValidator).
     *
     * @return array<string, mixed>
     */
    public static function load(string $file): array
    {
        $parsed = @parse_ini_file($file, true, INI_SCANNER_TYPED);
        if ($parsed === false) {
            throw new ConfigException("Unable to parse INI config `{$file}`");
        }

        $globalRaw = $parsed['___GLOBAL_SETTINGS___'] ?? null;
        if (!is_array($globalRaw)) {
            throw new ConfigException("INI config `{$file}`: missing section [___GLOBAL_SETTINGS___]");
        }

        $dbSuffix = array_key_exists('db_section_suffix', $globalRaw)
            ? (string)$globalRaw['db_section_suffix']
            : 'DATABASE';
        $dbSectionName = $dbSuffix !== '' ? "___GLOBAL_SETTINGS:{$dbSuffix}___" : null;
        $dbRaw = $dbSectionName !== null && isset($parsed[$dbSectionName]) && is_array($parsed[$dbSectionName])
            ? $parsed[$dbSectionName]
            : null;

        $global = [];
        if (array_key_exists('sitehref', $globalRaw)) {
            $global['href'] = (string)$globalRaw['sitehref'];
        }

        // Старый logging управлял выводом на экран и по умолчанию был включён.
        $global['verbose'] = array_key_exists('logging', $globalRaw)
            ? (bool)$globalRaw['logging']
            : true;
        $global['logging'] = false;

        if (array_key_exists('state_file', $globalRaw)) {
            $global['state_file'] = (string)$globalRaw['state_file'];
        }

        $output = [
            'directory' => (string)($globalRaw['sitemaps_storage'] ?? ''),
            'public_href' => (string)($globalRaw['sitemaps_href'] ?? ''),
            'index_file' => (string)($globalRaw['sitemaps_mainindex'] ?? 'sitemap.xml'),
            'filename_separator' => (string)($globalRaw['sitemaps_filename_separator'] ?? GlobalSettings::DEFAULT_SEPARATOR),
            'gzip' => array_key_exists('use_gzip', $globalRaw) ? (bool)$globalRaw['use_gzip'] : true,
            'date_format' => array_key_exists('date_format_type', $globalRaw)
                && (string)$globalRaw['date_format_type'] === 'iso8601'
                    ? 'iso8601'
                    : 'Y-m-d',
        ];

        $limits = [
            'urls_per_file' => (int)($globalRaw['limit_urls'] ?? GlobalSettings::DEFAULT_URLS_PER_FILE),
            // Старое значение по умолчанию отличалось от нового 50m (52 428 800).
            'bytes_per_file' => (int)($globalRaw['limit_bytes'] ?? 50000000),
        ];

        $sleep = [
            'between_sections' => (int)($globalRaw['sleep_between_sections'] ?? 0),
            'between_chunks' => (int)($globalRaw['sleep_between_chunks'] ?? 0),
        ];

        $rootPage = self::mapRootPage($globalRaw['include_root_page'] ?? null);

        $database = null;
        if ($dbRaw !== null) {
            $database = [
                'driver' => (string)($dbRaw['driver'] ?? DatabaseSettings::DEFAULT_DRIVER),
                'hostname' => (string)($dbRaw['hostname'] ?? DatabaseSettings::DEFAULT_HOSTNAME),
                'port' => $dbRaw['port'] ?? DatabaseSettings::DEFAULT_PORT,
                'username' => (string)($dbRaw['username'] ?? ''),
                'password' => (string)($dbRaw['password'] ?? ''),
                'database' => (string)($dbRaw['database'] ?? ''),
                'sql_fetch_mode' => 'stream',
            ];
            if (array_key_exists('charset', $dbRaw)) {
                $database['charset'] = (string)$dbRaw['charset'];
            }
            if (array_key_exists('charset_collate', $dbRaw)) {
                $database['charset_collate'] = (string)$dbRaw['charset_collate'];
            }
        }

        $sections = [];
        foreach ($parsed as $name => $values) {
            $name = (string)$name;
            if ($name === '___GLOBAL_SETTINGS___' || preg_match('/^___GLOBAL_SETTINGS:.*___$/', $name) === 1) {
                continue;
            }
            if (!is_array($values)) {
                continue;
            }
            $sections[$name] = $values;
        }

        $converted = [
            'global' => $global,
            'output' => $output,
            'limits' => $limits,
            'sleep' => $sleep,
            'sections' => $sections,
        ];

        if ($database !== null) {
            $converted['database'] = $database;
        }
        if ($rootPage !== null) {
            $converted['root_page'] = $rootPage;
        }

        return $converted;
    }

    /**
     * @return array{enabled: bool, file_prefix: string}|null
     */
    private static function mapRootPage(mixed $value): ?array
    {
        if ($value === null || $value === false || $value === 0 || $value === '0' || $value === '') {
            return null;
        }

        if (is_string($value)) {
            $prefix = trim($value);
            if ($prefix === '' || $prefix === '0') {
                return null;
            }
            return ['enabled' => true, 'file_prefix' => $prefix];
        }

        if ($value) {
            return ['enabled' => true, 'file_prefix' => GlobalSettings::DEFAULT_ROOT_PAGE_PREFIX];
        }

        return null;
    }
}
