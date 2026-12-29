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
        'offset',
        'limit',
        'url_location',
        'url_priority',
        'url_changefreq',
        'lastmod',
        'sql_data_request',
        'sql_data_id',
        'sql_data_lastmod',
        'sql_fetch_mode',
        'sql_count_request',
        'sql_count_value',
        'filename',
        'csv_data_id',
        'csv_data_lastmod',
        'csv_data_changefreq',
        'csv_data_priority',
        'csv_delimiter',
        'csv_enclosure',
        'sleep_between_sections',
        'sleep_between_chunks',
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
                if ($key === 'leading_zero') {
                    throw new ConfigException(
                        "Section '{$name}': option 'leading_zero' was renamed to 'suffix_width'"
                    );
                }
                if (!in_array((string)$key, self::ALLOWED_SECTION_KEYS, true)) {
                    throw new ConfigException(
                        "Section '{$name}': option '{$key}' is not allowed in output.single_file mode"
                    );
                }
            }
        }
    }
}
