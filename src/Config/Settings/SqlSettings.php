<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config\Settings;

final class SqlSettings
{
    public function __construct(
        public readonly ?string $fetchMode = null,
        public readonly ?int $offset = null,
        public readonly ?int $limit = null,
        public readonly ?string $countRequest = null,
        public readonly ?string $countValue = null,
        public readonly string $dataRequest = '',
        public readonly string $dataId = '',
        public readonly string $dataLastmod = '',
    ) {
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        return new self(
            fetchMode: isset($raw['fetch_mode']) ? (string)$raw['fetch_mode'] : null,
            offset: isset($raw['offset']) ? (int)$raw['offset'] : null,
            limit: isset($raw['limit']) ? (int)$raw['limit'] : null,
            countRequest: isset($raw['count_request']) ? (string)$raw['count_request'] : null,
            countValue: isset($raw['count_value']) ? (string)$raw['count_value'] : null,
            dataRequest: (string)($raw['data_request'] ?? ''),
            dataId: (string)($raw['data_id'] ?? ''),
            dataLastmod: (string)($raw['data_lastmod'] ?? ''),
        );
    }
}
