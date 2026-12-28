<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Sitemap\Provider;

use Arris\SitemapGenerator\Config\Section;
use Arris\SitemapGenerator\Exception\ConfigException;
use Generator;

final class FileProvider implements DataProviderInterface
{
    public function __construct(
        private readonly Section $section,
        private readonly string $configDir,
    ) {
    }

    public function yieldUrls(): Generator
    {
        $filename = $this->section->raw['filename'];

        if (str_contains($filename, '$')) {
            $filename = str_replace('$', $this->configDir, $filename);
        } elseif (!str_starts_with($filename, '/') && !preg_match('#^[A-Za-z]:[\\\\/]#', $filename)) {
            $filename = rtrim($this->configDir, '/\\') . '/' . $filename;
        }

        if (!is_file($filename) || !is_readable($filename)) {
            throw new ConfigException(
                "File `{$filename}` declared in section [{$this->section->name}], option 'filename': not found!"
            );
        }

        $lastmod = ($this->section->lastmod === 'NOW()') ? null : $this->section->lastmod;

        $handle = fopen($filename, 'rb');
        if ($handle === false) {
            throw new ConfigException("Cannot open file `{$filename}`");
        }

        try {
            while (($line = fgets($handle)) !== false) {
                $value = trim($line);
                if ($value === '') {
                    continue;
                }

                if ($value === '/') {
                    $value = '';
                }

                $location = sprintf($this->section->urlLocation, $value);
                $location = preg_replace('#/+#', '/', $location) ?? $location;

                yield [$location, $lastmod, null];
            }
        } finally {
            fclose($handle);
        }
    }
}
