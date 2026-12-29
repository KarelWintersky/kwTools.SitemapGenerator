<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Sitemap\Provider;

use Arris\SitemapGenerator\Config\ConfigRules;
use Arris\SitemapGenerator\Config\Section;
use Arris\SitemapGenerator\Exception\ConfigException;

final class SourceFile
{
    public static function resolvePath(Section $section, string $configDir): string
    {
        return ConfigRules::resolveFileSourcePath($section, $configDir);
    }

    /**
     * @return resource
     */
    public static function open(Section $section, string $configDir)
    {
        $filename = self::resolvePath($section, $configDir);

        if (!is_file($filename) || !is_readable($filename)) {
            throw new ConfigException(
                "File `{$filename}` declared in section [{$section->name}], option 'filename': not found!"
            );
        }

        $handle = fopen($filename, 'rb');
        if ($handle === false) {
            throw new ConfigException("Cannot open file `{$filename}`");
        }

        return $handle;
    }
}
