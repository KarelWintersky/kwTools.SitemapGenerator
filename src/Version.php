<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator;

final class Version
{
    public const VERSION = '2.302.0';

    public const NAME = 'KW Sitemap Generator';

    public const STABLE = true;

    public static function full(?bool $stable = null): string
    {
        $stable ??= self::STABLE;
        return self::VERSION . ($stable ? '' : ' UNSTABLE');
    }
}
