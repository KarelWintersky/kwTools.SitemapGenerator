<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Sitemap\Provider;

use Arris\SitemapGenerator\Config\Section;
use Arris\SitemapGenerator\Exception\ConfigException;

final class SourceFile
{
    /**
     * @return resource
     */
    public static function open(Section $section, string $configDir)
    {
        $filename = $section->raw['filename'];

        if (str_contains($filename, '$')) {
            $filename = str_replace('$', $configDir, $filename);
        } elseif (!str_starts_with($filename, '/') && !preg_match('#^[A-Za-z]:[\\\\/]#', $filename)) {
            $filename = rtrim($configDir, '/\\') . '/' . $filename;
        }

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
