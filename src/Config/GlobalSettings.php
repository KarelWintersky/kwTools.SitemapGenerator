<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config;

final class GlobalSettings
{
    public const DEFAULT_LIMIT_URLS = 50000;
    public const DEFAULT_LIMIT_BYTES = 50000000;
    public const DEFAULT_CHANGEFREQ = 'never';
    public const DEFAULT_PRIORITY = 0.5;
    public const DEFAULT_SEPARATOR = '-';
    public const DATE_FORMAT_ISO8601 = 'iso8601';
    public const DEFAULT_LEADING_ZERO = 0;
    public const DEFAULT_OFFSET = 0;
    public const DEFAULT_LIMIT = 0;
    public const DEFAULT_STARTING_SUFFIX = 1;
    public const DEFAULT_REFRESH_INTERVAL = 0;
    public const DEFAULT_SQL_FETCH_MODE = 'auto';

    public function __construct(
        public readonly string $sitehref,
        public readonly string $sitemapsHref,
        public readonly string $sitemapsStorage,
        public readonly string $sitemapsMainindex,
        public readonly string $sitemapsFilenameSeparator,
        public readonly int $limitUrls,
        public readonly int $limitBytes,
        public readonly bool $useGzip,
        public readonly bool $logging,
        public readonly string $dateFormatType,
        public readonly string $dbSectionSuffix,
        public readonly int|string $includeRootPage,
        public readonly int $sleepBetweenSections,
        public readonly int $sleepBetweenChunks,
        public readonly string $locale,
        public readonly string $logFile,
        public readonly string $stateFile,
        public readonly int $leadingZero,
        public readonly int $offset,
        public readonly int $limit,
        public readonly int $startingSuffix,
        public readonly int $refreshInterval,
        public readonly string $sqlFetchMode,
    ) {
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromArray(array $raw, string $configFile = ''): self
    {
        $includeRootPage = $raw['include_root_page'] ?? 0;
        if (is_bool($includeRootPage)) {
            $includeRootPage = $includeRootPage ? 1 : 0;
        }

        $stateFile = (string)($raw['state_file'] ?? '');
        if ($stateFile === '' && $configFile !== '') {
            $stateFile = $configFile . '.state.json';
        } elseif ($stateFile !== '' && str_contains($stateFile, '$') && $configFile !== '') {
            $stateFile = str_replace('$', dirname($configFile), $stateFile);
        }

        $refreshInterval = isset($raw['refresh_interval'])
            ? Duration::parse($raw['refresh_interval'], 'global_settings.refresh_interval')
            : self::DEFAULT_REFRESH_INTERVAL;

        return new self(
            sitehref: (string)($raw['sitehref'] ?? ''),
            sitemapsHref: (string)($raw['sitemaps_href'] ?? ''),
            sitemapsStorage: (string)($raw['sitemaps_storage'] ?? ''),
            sitemapsMainindex: (string)($raw['sitemaps_mainindex'] ?? 'sitemap.xml'),
            sitemapsFilenameSeparator: (string)($raw['sitemaps_filename_separator'] ?? self::DEFAULT_SEPARATOR),
            limitUrls: (int)($raw['limit_urls'] ?? self::DEFAULT_LIMIT_URLS),
            limitBytes: (int)($raw['limit_bytes'] ?? self::DEFAULT_LIMIT_BYTES),
            useGzip: (bool)($raw['use_gzip'] ?? true),
            logging: (bool)($raw['logging'] ?? true),
            dateFormatType: (string)($raw['date_format_type'] ?? 'YMD'),
            dbSectionSuffix: (string)($raw['db_section_suffix'] ?? ''),
            includeRootPage: $includeRootPage,
            sleepBetweenSections: (int)($raw['sleep_between_sections'] ?? 0),
            sleepBetweenChunks: (int)($raw['sleep_between_chunks'] ?? 0),
            locale: (string)($raw['locale'] ?? 'en'),
            logFile: (string)($raw['log_file'] ?? ''),
            stateFile: $stateFile,
            leadingZero: (int)($raw['leading_zero'] ?? self::DEFAULT_LEADING_ZERO),
            offset: (int)($raw['offset'] ?? self::DEFAULT_OFFSET),
            limit: (int)($raw['limit'] ?? self::DEFAULT_LIMIT),
            startingSuffix: (int)($raw['starting_suffix'] ?? self::DEFAULT_STARTING_SUFFIX),
            refreshInterval: $refreshInterval,
            sqlFetchMode: (string)($raw['sql_fetch_mode'] ?? self::DEFAULT_SQL_FETCH_MODE),
        );
    }

    public function isIso8601(): bool
    {
        return $this->dateFormatType === self::DATE_FORMAT_ISO8601;
    }
}
