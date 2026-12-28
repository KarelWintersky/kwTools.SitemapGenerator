<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Sitemap\Provider;

use Generator;

interface DataProviderInterface
{
    /**
     * Итерирует URL-ы секции.
     *
     * @return Generator<int, array{0: string, 1: int|string|null, 2: string|null}, void, void>
     *         тройки [location, lastmod, id]; lastmod === null означает текущее время,
     *         id === null — для источников без идентификатора (file/root)
     */
    public function yieldUrls(): Generator;
}
