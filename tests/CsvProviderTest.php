<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Config\Section;
use Arris\SitemapGenerator\Exception\ConfigException;
use Arris\SitemapGenerator\Sitemap\Provider\CsvProvider;
use PHPUnit\Framework\Attributes\DataProvider;

final class CsvProviderTest extends TestCase
{
    private function provider(string $csv, array $options = []): CsvProvider
    {
        $dir = $this->createTempDir();
        file_put_contents($dir . '/pages.csv', $csv);
        $section = Section::fromArray('pages', [
            'source' => 'csv',
            'filename' => 'pages.csv',
            'url_location' => 'pages/%s/',
            'csv_data_id' => 'slug',
        ] + $options);

        return new CsvProvider($section, $dir);
    }

    public function testMapsQuotedHeaderAndPreservesZeroValues(): void
    {
        $provider = $this->provider(
            "\xEF\xBB\xBF\"weight\",slug,updated,frequency\r\n"
            . "0,\"a,b\",2024-01-02,weekly\r\n\r\n"
            . ",0,,\r\n",
            [
                'csv_data_lastmod' => 'updated',
                'csv_data_changefreq' => 'frequency',
                'csv_data_priority' => 'weight',
            ]
        );

        self::assertSame([
            ['pages/a,b/', '2024-01-02', 'weekly', 0.0],
            ['pages/0/', null, null, null],
        ], iterator_to_array($provider->yieldUrls()));
    }

    public function testCustomDialectAndUnmappedColumns(): void
    {
        $provider = $this->provider("slug;priority;changefreq\n'x;y';0.8;daily\n", [
            'csv_delimeter' => ';',
            'csv_data_priority' => '',
            'csv_enclosure' => "'",
        ]);

        self::assertSame([['pages/x;y/', null, null, null]], iterator_to_array($provider->yieldUrls()));
    }

    #[DataProvider('invalidCsvProvider')]
    public function testInvalidCsvThrows(string $csv, array $options = []): void
    {
        $provider = $this->provider($csv, $options);
        $this->expectException(ConfigException::class);
        iterator_to_array($provider->yieldUrls());
    }

    public static function invalidCsvProvider(): array
    {
        return [
            'empty file' => [''],
            'duplicate ID column' => ["slug,slug\nfoo,bar\n"],
            'invalid UTF-8 ID' => ["slug\ncaf\xE9\n"],
            'missing ID column' => ["title\nfoo\n"],
            'missing mapped column' => ["slug\nfoo\n", ['csv_data_lastmod' => 'date']],
            'short record' => ["slug,title\nfoo\n"],
            'empty ID' => ["slug,title\n,foo\n"],
            'unknown frequency' => ["slug,freq\nfoo,often\n", ['csv_data_changefreq' => 'freq']],
            'out of range priority' => ["slug,p\nfoo,1.1\n", ['csv_data_priority' => 'p']],
            'non-numeric priority' => ["slug,p\nfoo,high\n", ['csv_data_priority' => 'p']],
        ];
    }
}
