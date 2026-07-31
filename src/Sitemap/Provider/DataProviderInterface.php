<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Sitemap\Provider;

use Generator;

interface DataProviderInterface
{
    /**
     * Итерирует URL-ы секции.
     *
     * @return Generator<int, array{0: string, 1: int|string|null}, void, void>
     *         пары [location, lastmod]; lastmod === null означает текущее время
     */
    public function yieldUrls(): Generator;
}
