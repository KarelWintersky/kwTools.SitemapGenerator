<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Sitemap\Provider;

use Generator;

interface DataProviderInterface
{
    /**
     * Итерирует URL-ы секции.
     *
     * @return Generator<int, array{0: string, 1: int|string|null, 2: string|null, 3: string|null, 4: float|null}, void, void>
     *         кортежи [location, lastmod, id, changefreq, priority]; lastmod === null означает текущее время,
     *         id/changefreq/priority === null — для источников без соответствующего значения
     */
    public function yieldUrls(): Generator;
}
