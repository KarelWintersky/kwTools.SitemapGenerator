<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Exception\SitemapGeneratorException;
use Arris\SitemapGenerator\Sitemap\SitemapFileSaver;
use DOMDocument;

final class SitemapFileSaverTest extends TestCase
{
    public function testSplitsByLinkLimitAndCompresses(): void
    {
        $dir = $this->createTempDir();

        $saver = new SitemapFileSaver(
            storagePath: $dir,
            domain: 'http://example.test/',
            name: 'pages',
            useGzip: true,
            maxLinks: 2,
        );

        for ($i = 1; $i <= 5; $i++) {
            $saver->push("pages/{$i}/", 1700000000 + $i);
        }
        $saver->stop();

        self::assertSame(['pages-1.xml.gz', 'pages-2.xml.gz', 'pages-3.xml.gz'], $saver->getIndex());

        $totalUrls = 0;
        foreach ($saver->getIndex() as $filename) {
            $xml = gzdecode((string)file_get_contents($dir . '/' . $filename));
            self::assertNotFalse($xml);

            $dom = new DOMDocument();
            self::assertTrue($dom->loadXML($xml));
            $totalUrls += $dom->getElementsByTagName('url')->length;
        }

        self::assertSame(5, $totalUrls);
    }

    public function testSplitsByByteLimitEnforcingSize(): void
    {
        $dir = $this->createTempDir();
        $maxSize = 400;

        $saver = new SitemapFileSaver(
            storagePath: $dir,
            domain: 'http://example.test/',
            name: 'pages',
            useGzip: false,
            maxSize: $maxSize,
            maxLinks: 100,
        );

        for ($i = 1; $i <= 10; $i++) {
            $saver->push("pages/{$i}/", 1700000000);
        }
        $saver->stop();

        self::assertGreaterThan(1, count($saver->getIndex()));
        foreach ($saver->getIndex() as $filename) {
            $contents = (string)file_get_contents($dir . '/' . $filename);
            self::assertLessThanOrEqual($maxSize, strlen($contents), "File {$filename} exceeds byte limit");
        }
    }

    public function testUrlEncodingInLocation(): void
    {
        $dir = $this->createTempDir();

        $saver = new SitemapFileSaver(
            storagePath: $dir,
            domain: 'http://example.test/',
            name: 'pages',
            useGzip: false,
        );
        $saver->push('pages/привет мир/%20/?q=a b', 1700000000);
        $saver->stop();

        $contents = (string)file_get_contents($dir . '/pages-1.xml');
        $dom = new DOMDocument();
        self::assertTrue($dom->loadXML($contents));

        $loc = $dom->getElementsByTagName('loc')->item(0)?->textContent;
        self::assertSame(
            'http://example.test/pages/%D0%BF%D1%80%D0%B8%D0%B2%D0%B5%D1%82%20%D0%BC%D0%B8%D1%80/%20/?q=a%20b',
            $loc
        );
    }

    public function testEscapesXmlEntitiesAfterUrlEncoding(): void
    {
        $dir = $this->createTempDir();
        $saver = new SitemapFileSaver($dir, 'http://example.test/', 'pages', useGzip: false);
        $saver->push("O'Neil?q=<test>&lang=%27");
        $saver->stop();

        $xml = (string)file_get_contents($dir . '/pages-1.xml');
        self::assertStringContainsString('O&apos;Neil?q=%3Ctest%3E&amp;lang=%27', $xml);

        $dom = new DOMDocument();
        self::assertTrue($dom->loadXML($xml));
        self::assertSame(
            "http://example.test/O'Neil?q=%3Ctest%3E&lang=%27",
            $dom->getElementsByTagName('loc')->item(0)?->textContent
        );
    }

    public function testInvalidDateThrows(): void
    {
        $dir = $this->createTempDir();
        $saver = new SitemapFileSaver($dir, 'http://example.test/', 'pages');

        $this->expectException(SitemapGeneratorException::class);
        $this->expectExceptionMessage("Invalid date value: 'not a date'");
        $saver->push('pages/1/', 'not a date');
    }

    public function testFormatDate(): void
    {
        self::assertSame(date('Y-m-d', 1700000000), SitemapFileSaver::formatDate(1700000000, 'Y-m-d'));
        self::assertSame(date('Y-m-d', 1700000000), SitemapFileSaver::formatDate('1700000000', 'Y-m-d'));
        self::assertSame('2024-01-02', SitemapFileSaver::formatDate('2024-01-02 10:00:00', 'Y-m-d'));
    }

    public function testCreatesNestedStorageDirectory(): void
    {
        $dir = $this->createTempDir() . '/nested/output';

        $saver = new SitemapFileSaver($dir, 'http://example.test/', 'pages', useGzip: false);
        $saver->push('pages/1/');
        $saver->stop();

        self::assertFileExists($dir . '/pages-1.xml');
    }

    public function testStopWithoutPushWritesNothing(): void
    {
        $dir = $this->createTempDir();
        $saver = new SitemapFileSaver($dir, 'http://example.test/', 'pages');

        $saver->stop();

        self::assertSame([], $saver->getIndex());
        self::assertSame([], array_values(array_diff(scandir($dir) ?: [], ['.', '..'])));
    }

    public function testCustomFilenameMaskPaddingAndStartingSuffix(): void
    {
        $dir = $this->createTempDir();

        $saver = new SitemapFileSaver(
            storagePath: $dir,
            domain: 'http://example.test/',
            name: 'pages',
            useGzip: false,
            maxLinks: 2,
            filenameMask: 'static-%s',
            suffixWidth: 2,
            startingSuffix: 0,
        );

        for ($i = 1; $i <= 5; $i++) {
            $saver->push("pages/{$i}/", 1700000000);
        }
        $saver->stop();

        self::assertSame(['static-00.xml', 'static-01.xml', 'static-02.xml'], $saver->getIndex());
    }

    public function testDefaultNamingRemainsBackwardCompatible(): void
    {
        $dir = $this->createTempDir();
        $saver = new SitemapFileSaver(
            storagePath: $dir,
            domain: 'http://example.test/',
            name: 'pages',
            separator: '-',
            useGzip: true,
            maxLinks: 1,
        );
        $saver->push('pages/1/');
        $saver->push('pages/2/');
        $saver->stop();

        self::assertSame(['pages-1.xml.gz', 'pages-2.xml.gz'], $saver->getIndex());
    }

    public function testFilesMetadataContainsUrlsAndIdsMd5(): void
    {
        $dir = $this->createTempDir();
        $saver = new SitemapFileSaver(
            storagePath: $dir,
            domain: 'http://example.test/',
            name: 'pages',
            useGzip: false,
            maxLinks: 2,
        );

        $saver->push('pages/1/', 1700000000, 101);
        $saver->push('pages/2/', 1700000000, 102);
        $saver->push('pages/3/', 1700000000, 103);
        $saver->stop();

        $meta = $saver->getFilesMetadata();
        self::assertCount(2, $meta);
        self::assertSame('pages-1.xml', $meta[0]['name']);
        self::assertSame(2, $meta[0]['urls']);
        self::assertSame('101', $meta[0]['id_first']);
        self::assertSame('102', $meta[0]['id_last']);
        self::assertSame(md5('101,102'), $meta[0]['ids_md5']);
        self::assertSame(1, $meta[1]['urls']);
        self::assertSame('103', $meta[1]['id_first']);
        self::assertSame('103', $meta[1]['id_last']);
        self::assertSame(md5('103'), $meta[1]['ids_md5']);
    }

    public function testCustomDateFormatIsPassedToDate(): void
    {
        $dir = $this->createTempDir();
        $saver = new SitemapFileSaver($dir, 'http://example.test/', 'pages', useGzip: false, dateFormat: 'Y-m-d H:i');
        $saver->push('pages/1/', '2024-01-02 10:30:00');
        $saver->stop();

        self::assertStringContainsString('<lastmod>2024-01-02 10:30</lastmod>', (string)file_get_contents($dir . '/pages-1.xml'));
    }

    public function testSuffixWidthIsTotalDigitsNotLeadingZerosCount(): void
    {
        foreach ([[0, 'pages-1.xml'], [1, 'pages-1.xml'], [2, 'pages-01.xml'], [5, 'pages-00001.xml']] as [$width, $expectedName]) {
            $dir = $this->createTempDir();
            $saver = new SitemapFileSaver(
                storagePath: $dir,
                domain: 'http://example.test/',
                name: 'pages',
                useGzip: false,
                suffixWidth: $width,
            );
            $saver->push('pages/1/', 1700000000);
            $saver->stop();

            self::assertSame([$expectedName], $saver->getIndex(), "suffix_width={$width}");
        }
    }
}
