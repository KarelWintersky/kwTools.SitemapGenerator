<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config\Settings;

final class CsvSettings
{
    public function __construct(
        public readonly string $path = '',
        public readonly string $dataId = '',
        public readonly ?string $dataLastmod = null,
        public readonly ?string $dataChangefreq = null,
        public readonly ?string $dataPriority = null,
        public readonly string $delimiter = ',',
        public readonly string $enclosure = '"',
    ) {
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        return new self(
            path: (string)($raw['path'] ?? ''),
            dataId: (string)($raw['data_id'] ?? ''),
            dataLastmod: isset($raw['data_lastmod']) ? (string)$raw['data_lastmod'] : null,
            dataChangefreq: isset($raw['data_changefreq']) ? (string)$raw['data_changefreq'] : null,
            dataPriority: isset($raw['data_priority']) ? (string)$raw['data_priority'] : null,
            delimiter: isset($raw['delimiter']) ? (string)$raw['delimiter'] : ',',
            enclosure: isset($raw['enclosure']) ? (string)$raw['enclosure'] : '"',
        );
    }
}
