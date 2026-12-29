<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Sitemap\Provider;

use Arris\SitemapGenerator\Config\Section;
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
        $lastmod = ($this->section->lastmod === 'NOW()') ? null : $this->section->lastmod;
        $handle = SourceFile::open($this->section, $this->configDir);

        try {
            while (($line = fgets($handle)) !== false) {
                $value = trim($line);
                if ($value === '') {
                    continue;
                }

                if ($value === '/') {
                    $value = '';
                }

                $location = sprintf($this->section->url->location, $value);
                $location = preg_replace('#/+#', '/', $location) ?? $location;

                yield [$location, $lastmod, null, null, null];
            }
        } finally {
            fclose($handle);
        }
    }
}
