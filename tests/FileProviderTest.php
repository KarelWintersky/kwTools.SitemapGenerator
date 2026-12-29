<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Config\Section;
use Arris\SitemapGenerator\Exception\ConfigException;
use Arris\SitemapGenerator\Sitemap\Provider\FileProvider;

final class FileProviderTest extends TestCase
{
    public function testRelativeFilenameAndSlashNormalization(): void
    {
        $dir = $this->createTempDir();
        file_put_contents($dir . '/pages.txt', "alpha\n/\n\nbeta\n");

        $section = Section::fromArray('pages', [
            'source' => 'file',
            'file' => ['path' => 'pages.txt'],
            'url' => ['location' => 'pages/%s/'],
            'lastmod' => 'NOW()',
        ]);

        $urls = iterator_to_array((new FileProvider($section, $dir))->yieldUrls());

        self::assertSame([
            ['pages/alpha/', null, null, null, null],
            ['pages/', null, null, null, null],
            ['pages/beta/', null, null, null, null],
        ], $urls);
    }

    public function testDollarFilenameUsesConfigDir(): void
    {
        $dir = $this->createTempDir();
        file_put_contents($dir . '/pages.txt', "alpha\n");

        $section = Section::fromArray('pages', [
            'source' => 'file',
            'file' => ['path' => '$/pages.txt'],
            'url' => ['location' => 'pages/%s/'],
            'lastmod' => '2024-01-02',
        ]);

        $urls = iterator_to_array((new FileProvider($section, $dir))->yieldUrls());

        self::assertSame([['pages/alpha/', '2024-01-02', null, null, null]], $urls);
    }

    public function testMissingFileThrows(): void
    {
        $dir = $this->createTempDir();
        $section = Section::fromArray('pages', [
            'source' => 'file',
            'file' => ['path' => 'missing.txt'],
            'url' => ['location' => 'pages/%s/'],
        ]);

        $this->expectException(ConfigException::class);
        iterator_to_array((new FileProvider($section, $dir))->yieldUrls());
    }
}
