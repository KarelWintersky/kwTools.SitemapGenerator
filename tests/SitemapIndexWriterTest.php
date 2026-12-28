<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Exception\SitemapGeneratorException;
use Arris\SitemapGenerator\Sitemap\SitemapIndexWriter;
use DOMDocument;

final class SitemapIndexWriterTest extends TestCase
{
    public function testWritesValidIndexAndReplacesExistingFile(): void
    {
        $dir = $this->createTempDir();
        $path = $dir . '/nested/sitemap.xml';

        SitemapIndexWriter::write(
            wwwLocation: 'http://example.test/sitemaps/',
            fsIndexLocation: $path,
            files: ['pages-1.xml.gz', 'pages-2.xml.gz'],
            lastmod: 1700000000,
            dateFormat: 'iso8601',
        );

        $contents = (string)file_get_contents($path);
        $dom = new DOMDocument();
        self::assertTrue($dom->loadXML($contents));
        self::assertSame(2, $dom->getElementsByTagName('sitemap')->length);

        $loc = $dom->getElementsByTagName('loc')->item(0)?->textContent;
        self::assertSame('http://example.test/sitemaps/pages-1.xml.gz', $loc);

        SitemapIndexWriter::write(
            wwwLocation: 'http://example.test/sitemaps/',
            fsIndexLocation: $path,
            files: ['pages-1.xml.gz'],
            dateFormat: 'iso8601',
        );

        $dom = new DOMDocument();
        self::assertTrue($dom->loadXML((string)file_get_contents($path)));
        self::assertSame(1, $dom->getElementsByTagName('sitemap')->length);

        $leftovers = array_filter(
            scandir(dirname($path)) ?: [],
            static fn(string $f): bool => str_starts_with($f, '.sitemap-')
        );
        self::assertSame([], array_values($leftovers));
    }

    public function testEscapesXmlEntitiesInSitemapLocation(): void
    {
        $path = $this->createTempDir() . '/sitemap.xml';
        SitemapIndexWriter::write('http://example.test/', $path, ["news&events'26.xml"]);

        $xml = (string)file_get_contents($path);
        self::assertStringContainsString('news&amp;events&apos;26.xml', $xml);

        $dom = new DOMDocument();
        self::assertTrue($dom->loadXML($xml));
        self::assertSame(
            "http://example.test/news&events'26.xml",
            $dom->getElementsByTagName('loc')->item(0)?->textContent
        );
    }

    public function testInvalidDateThrows(): void
    {
        $dir = $this->createTempDir();

        $this->expectException(SitemapGeneratorException::class);
        SitemapIndexWriter::write(
            wwwLocation: 'http://example.test/',
            fsIndexLocation: $dir . '/sitemap.xml',
            files: ['a-1.xml'],
            lastmod: 'not a date',
        );
    }

    public function testCustomDateFormat(): void
    {
        $dir = $this->createTempDir();
        $path = $dir . '/sitemap.xml';
        SitemapIndexWriter::write(
            wwwLocation: 'http://example.test/sitemaps/',
            fsIndexLocation: $path,
            files: ['pages-1.xml'],
            lastmod: '2024-01-02 10:30:00',
            dateFormat: 'Y-m-d',
        );

        self::assertStringContainsString('<lastmod>2024-01-02</lastmod>', (string)file_get_contents($path));
    }
}
