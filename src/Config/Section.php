<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config;

use Arris\SitemapGenerator\Config\Settings\CsvSettings;
use Arris\SitemapGenerator\Config\Settings\FileSettings;
use Arris\SitemapGenerator\Config\Settings\SleepSettings;
use Arris\SitemapGenerator\Config\Settings\SqlSettings;
use Arris\SitemapGenerator\Config\Settings\UrlSettings;

final class Section
{
    public const SOURCE_SQL = 'sql';
    public const SOURCE_FILE = 'file';
    public const SOURCE_CSV = 'csv';
    public const SOURCE_ROOT = 'root';

    /**
     * @param string               $name       имя секции
     * @param bool                 $enabled    обрабатывать ли секцию
     * @param string               $source     источник данных: sql | file | csv | root
     * @param string               $radical    корень имени файлов sitemap секции
     * @param string               $lastmod    значение lastmod по умолчанию ('NOW()' => текущее время)
     * @param bool|null            $useGzip    перекрытие output.gzip
     * @param string|null          $sitemapsStorage перекрытие output.directory
     * @param string|null          $siteHref    перекрытие global.href
     * @param array<string, mixed> $raw         оригинальная секция конфига
     * @param string|null          $filenameMask маска имени файла с %s (без расширения)
     * @param int|null             $suffixWidth  ширина номера файла (общее число цифр)
     * @param int|null             $startingSuffix первый номер файла секции
     * @param int|null             $refreshInterval период ротации в секундах
     */
    public function __construct(
        public readonly string $name,
        public readonly bool $enabled,
        public readonly string $source,
        public readonly string $radical,
        public readonly string $lastmod,
        public readonly ?bool $useGzip,
        public readonly ?string $sitemapsStorage,
        public readonly ?string $siteHref,
        public readonly array $raw,
        public readonly UrlSettings $url,
        public readonly ?SqlSettings $sql = null,
        public readonly ?CsvSettings $csv = null,
        public readonly ?FileSettings $file = null,
        public readonly ?SleepSettings $sleep = null,
        public readonly ?string $filenameMask = null,
        public readonly ?int $suffixWidth = null,
        public readonly ?int $startingSuffix = null,
        public readonly ?int $refreshInterval = null,
    ) {
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromArray(string $name, array $raw): self
    {
        $siteHref = $raw['site_href'] ?? $raw['sitehref'] ?? null;
        $source = (string)($raw['source'] ?? '');
        $isCsv = $source === self::SOURCE_CSV;

        $urlRaw = is_array($raw['url'] ?? null) ? $raw['url'] : [];
        $sqlRaw = is_array($raw['sql'] ?? null) ? $raw['sql'] : null;
        $csvRaw = is_array($raw['csv'] ?? null) ? $raw['csv'] : null;
        $fileRaw = is_array($raw['file'] ?? null) ? $raw['file'] : null;
        $sleepRaw = is_array($raw['sleep'] ?? null) ? $raw['sleep'] : null;

        return new self(
            name: $name,
            enabled: (bool)($raw['enabled'] ?? true),
            source: $source,
            radical: (string)($raw['radical'] ?? $name),
            lastmod: (string)($raw['lastmod'] ?? 'NOW()'),
            useGzip: isset($raw['use_gzip']) ? (bool)$raw['use_gzip'] : null,
            sitemapsStorage: isset($raw['sitemaps_storage']) ? (string)$raw['sitemaps_storage'] : null,
            siteHref: ($siteHref !== null && $siteHref !== '') ? (string)$siteHref : null,
            raw: $raw,
            url: UrlSettings::fromArray($urlRaw, $isCsv),
            sql: $sqlRaw !== null ? SqlSettings::fromArray($sqlRaw) : null,
            csv: $csvRaw !== null ? CsvSettings::fromArray($csvRaw) : null,
            file: $fileRaw !== null ? FileSettings::fromArray($fileRaw) : null,
            sleep: $sleepRaw !== null ? SleepSettings::fromArray($sleepRaw) : null,
            filenameMask: isset($raw['filename_mask']) ? (string)$raw['filename_mask'] : null,
            suffixWidth: isset($raw['suffix_width']) ? (int)$raw['suffix_width'] : null,
            startingSuffix: isset($raw['starting_suffix']) ? (int)$raw['starting_suffix'] : null,
            refreshInterval: isset($raw['refresh_interval'])
                ? Duration::parse($raw['refresh_interval'], "Section '{$name}'.refresh_interval")
                : null,
        );
    }
}
