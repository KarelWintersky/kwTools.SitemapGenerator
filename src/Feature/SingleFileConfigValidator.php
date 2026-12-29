<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Feature;

use Arris\SitemapGenerator\Config\Duration;
use Arris\SitemapGenerator\Exception\ConfigException;

final class SingleFileConfigValidator
{
    private const ALLOWED_SECTION_KEYS = [
        'enabled',
        'source',
        'url',
        'sql',
        'csv',
        'file',
        'sleep',
        'lastmod',
    ];

    private const ALLOWED_BLOCK_KEYS = [
        'url' => ['location', 'priority', 'changefreq'],
        'sql' => ['fetch_mode', 'offset', 'limit', 'count_request', 'count_value', 'data_request', 'data_id', 'data_lastmod'],
        'csv' => ['path', 'data_id', 'data_lastmod', 'data_changefreq', 'data_priority', 'delimiter', 'enclosure'],
        'file' => ['path'],
        'sleep' => ['between_sections', 'between_chunks'],
    ];

    private const LEGACY_SECTION_KEYS = [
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

    /**
     * @param array<string, mixed> $raw
     */
    public static function validate(array $raw): void
    {
        /** @var array<string, mixed> $global */
        $global = is_array($raw['global'] ?? null) ? $raw['global'] : [];
        /** @var array<string, mixed> $output */
        $output = is_array($raw['output'] ?? null) ? $raw['output'] : [];

        $gzip = true;
        if (array_key_exists('gzip', $output)) {
            $gzip = (bool)$output['gzip'];
        } elseif (array_key_exists('use_gzip', $output)) {
            $gzip = (bool)$output['use_gzip'];
        }
        if ($gzip) {
            throw new ConfigException(
                "Option 'output.gzip' must be false when 'output.single_file' is true"
            );
        }

        if (isset($global['state_file']) && trim((string)$global['state_file']) !== '') {
            throw new ConfigException(
                "Option 'global.state_file' cannot be used with 'output.single_file'"
            );
        }

        if (isset($global['refresh_interval'])) {
            $interval = Duration::parse($global['refresh_interval'], 'global.refresh_interval');
            if ($interval > 0) {
                throw new ConfigException(
                    "Option 'global.refresh_interval' must be 0 when 'output.single_file' is true"
                );
            }
        }

        $sections = $raw['sections'] ?? [];
        if (!is_array($sections)) {
            return;
        }

        foreach ($sections as $name => $section) {
            if (!is_array($section)) {
                continue;
            }
            foreach ($section as $key => $value) {
                $key = (string)$key;
                if ($key === 'leading_zero') {
                    throw new ConfigException(
                        "Section '{$name}': option 'leading_zero' was renamed to 'suffix_width'"
                    );
                }
                if ($key === 'csv_delimeter') {
                    throw new ConfigException(
                        "Section '{$name}': option 'csv_delimeter' is not allowed (did you mean 'csv.delimiter'?)"
                    );
                }
                if (isset(self::LEGACY_SECTION_KEYS[$key])) {
                    $target = self::LEGACY_SECTION_KEYS[$key];
                    if ($key === 'filename') {
                        $target = ($section['source'] ?? null) === 'csv' ? 'csv.path' : 'file.path';
                    }
                    throw new ConfigException(
                        "Section '{$name}': option '{$key}' is not allowed, use '{$target}'"
                    );
                }
                if (!in_array($key, self::ALLOWED_SECTION_KEYS, true)) {
                    throw new ConfigException(
                        "Section '{$name}': option '{$key}' is not allowed in output.single_file mode"
                    );
                }
                if (isset(self::ALLOWED_BLOCK_KEYS[$key])) {
                    if (!is_array($value)) {
                        throw new ConfigException("Section '{$name}': '{$key}' must be a mapping");
                    }
                    foreach ($value as $subKey => $subValue) {
                        if (!in_array((string)$subKey, self::ALLOWED_BLOCK_KEYS[$key], true)) {
                            throw new ConfigException(
                                "Section '{$name}': option '{$key}.{$subKey}' is not allowed in output.single_file mode"
                            );
                        }
                    }
                }
            }
        }
    }
}
