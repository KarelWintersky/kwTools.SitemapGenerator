<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config;

final class Section
{
    public const SOURCE_SQL = 'sql';
    public const SOURCE_FILE = 'file';
    public const SOURCE_ROOT = 'root';

    /**
     * @param string               $name       имя секции
     * @param bool                 $enabled    обрабатывать ли секцию
     * @param string               $source     источник данных: sql | file | root
     * @param string               $radical    корень имени файлов sitemap секции
     * @param string               $urlLocation sprintf-маска URL (без домена)
     * @param float                $urlPriority приоритет ссылок секции
     * @param string               $urlChangefreq частота обновления
     * @param string               $lastmod    значение lastmod по умолчанию ('NOW()' => текущее время)
     * @param bool|null            $useGzip    перекрытие глобального use_gzip
     * @param string|null          $sitemapsStorage перекрытие глобального sitemaps_storage
     * @param string|null          $siteHref    перекрытие глобального sitehref
     * @param int|null             $sleepBetweenSections пауза (мс) после секции
     * @param int|null             $sleepBetweenChunks  пауза (мс) между чанками SQL-выборки
     * @param array<string, mixed> $raw         оригинальная секция конфига
     */
    public function __construct(
        public readonly string $name,
        public readonly bool $enabled,
        public readonly string $source,
        public readonly string $radical,
        public readonly string $urlLocation,
        public readonly float $urlPriority,
        public readonly string $urlChangefreq,
        public readonly string $lastmod,
        public readonly ?bool $useGzip,
        public readonly ?string $sitemapsStorage,
        public readonly ?string $siteHref,
        public readonly ?int $sleepBetweenSections,
        public readonly ?int $sleepBetweenChunks,
        public readonly array $raw,
    ) {
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromArray(string $name, array $raw): self
    {
        $siteHref = $raw['site_href'] ?? $raw['sitehref'] ?? null;

        return new self(
            name: $name,
            enabled: (bool)($raw['enabled'] ?? true),
            source: (string)($raw['source'] ?? ''),
            radical: (string)($raw['radical'] ?? $name),
            urlLocation: (string)($raw['url_location'] ?? ''),
            urlPriority: (float)($raw['url_priority'] ?? GlobalSettings::DEFAULT_PRIORITY),
            urlChangefreq: (string)($raw['url_changefreq'] ?? GlobalSettings::DEFAULT_CHANGEFREQ),
            lastmod: (string)($raw['lastmod'] ?? 'NOW()'),
            useGzip: isset($raw['use_gzip']) ? (bool)$raw['use_gzip'] : null,
            sitemapsStorage: isset($raw['sitemaps_storage']) ? (string)$raw['sitemaps_storage'] : null,
            siteHref: ($siteHref !== null && $siteHref !== '') ? (string)$siteHref : null,
            sleepBetweenSections: isset($raw['sleep_between_sections']) ? (int)$raw['sleep_between_sections'] : null,
            sleepBetweenChunks: isset($raw['sleep_between_chunks']) ? (int)$raw['sleep_between_chunks'] : null,
            raw: $raw,
        );
    }
}
