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
    ) {
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        $includeRootPage = $raw['include_root_page'] ?? 0;
        if (is_bool($includeRootPage)) {
            $includeRootPage = $includeRootPage ? 1 : 0;
        }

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
        );
    }

    public function isIso8601(): bool
    {
        return $this->dateFormatType === self::DATE_FORMAT_ISO8601;
    }
}
