<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Sitemap\Provider;

use Generator;

final class RootProvider implements DataProviderInterface
{
    public function yieldUrls(): Generator
    {
        yield ['', null, null, null, null];
    }
}
