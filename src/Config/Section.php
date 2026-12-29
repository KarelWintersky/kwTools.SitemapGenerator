<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config;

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
     * @param string               $urlLocation sprintf-маска URL (без домена)
     * @param float|null           $urlPriority приоритет ссылок секции (null — не выводить для CSV)
     * @param string|null          $urlChangefreq частота обновления (null — не выводить для CSV)
     * @param string               $lastmod    значение lastmod по умолчанию ('NOW()' => текущее время)
     * @param bool|null            $useGzip    перекрытие output.gzip
     * @param string|null          $sitemapsStorage перекрытие output.directory
     * @param string|null          $siteHref    перекрытие global.href
     * @param int|null             $sleepBetweenSections пауза (мс) после секции
     * @param int|null             $sleepBetweenChunks  пауза (мс) между чанками SQL-выборки
     * @param string|null          $filenameMask маска имени файла с %s (без расширения)
     * @param int|null             $suffixWidth  ширина номера файла (общее число цифр)
     * @param int|null             $offset       SQL OFFSET для выборки
     * @param int|null             $limit        максимум строк за генерацию (0 = без лимита)
     * @param int|null             $startingSuffix первый номер файла секции
     * @param int|null             $refreshInterval период ротации в секундах
     * @param string|null          $sqlFetchMode режим SQL-выборки: auto | stream | chunks
     * @param array<string, mixed> $raw         оригинальная секция конфига
     */
    public function __construct(
        public readonly string $name,
        public readonly bool $enabled,
        public readonly string $source,
        public readonly string $radical,
        public readonly string $urlLocation,
        public readonly ?float $urlPriority,
        public readonly ?string $urlChangefreq,
        public readonly string $lastmod,
        public readonly ?bool $useGzip,
        public readonly ?string $sitemapsStorage,
        public readonly ?string $siteHref,
        public readonly ?int $sleepBetweenSections,
        public readonly ?int $sleepBetweenChunks,
        public readonly array $raw,
        public readonly ?string $filenameMask = null,
        public readonly ?int $suffixWidth = null,
        public readonly ?int $offset = null,
        public readonly ?int $limit = null,
        public readonly ?int $startingSuffix = null,
        public readonly ?int $refreshInterval = null,
        public readonly ?string $sqlFetchMode = null,
    ) {
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromArray(string $name, array $raw): self
    {
        $siteHref = $raw['site_href'] ?? $raw['sitehref'] ?? null;

        $isCsv = ($raw['source'] ?? null) === self::SOURCE_CSV;
        $priority = $raw['url_priority'] ?? ($isCsv ? null : GlobalSettings::DEFAULT_PRIORITY);
        $changefreq = $raw['url_changefreq'] ?? ($isCsv ? null : GlobalSettings::DEFAULT_CHANGEFREQ);

        return new self(
            name: $name,
            enabled: (bool)($raw['enabled'] ?? true),
            source: (string)($raw['source'] ?? ''),
            radical: (string)($raw['radical'] ?? $name),
            urlLocation: (string)($raw['url_location'] ?? ''),
            urlPriority: $priority !== null ? (float)$priority : null,
            urlChangefreq: $changefreq !== null ? (string)$changefreq : null,
            lastmod: (string)($raw['lastmod'] ?? 'NOW()'),
            useGzip: isset($raw['use_gzip']) ? (bool)$raw['use_gzip'] : null,
            sitemapsStorage: isset($raw['sitemaps_storage']) ? (string)$raw['sitemaps_storage'] : null,
            siteHref: ($siteHref !== null && $siteHref !== '') ? (string)$siteHref : null,
            sleepBetweenSections: isset($raw['sleep_between_sections']) ? (int)$raw['sleep_between_sections'] : null,
            sleepBetweenChunks: isset($raw['sleep_between_chunks']) ? (int)$raw['sleep_between_chunks'] : null,
            raw: $raw,
            filenameMask: isset($raw['filename_mask']) ? (string)$raw['filename_mask'] : null,
            suffixWidth: isset($raw['suffix_width']) ? (int)$raw['suffix_width'] : null,
            offset: isset($raw['offset']) ? (int)$raw['offset'] : null,
            limit: isset($raw['limit']) ? (int)$raw['limit'] : null,
            startingSuffix: isset($raw['starting_suffix']) ? (int)$raw['starting_suffix'] : null,
            refreshInterval: isset($raw['refresh_interval'])
                ? Duration::parse($raw['refresh_interval'], "Section '{$name}'.refresh_interval")
                : null,
            sqlFetchMode: isset($raw['sql_fetch_mode']) ? (string)$raw['sql_fetch_mode'] : null,
        );
    }
}
