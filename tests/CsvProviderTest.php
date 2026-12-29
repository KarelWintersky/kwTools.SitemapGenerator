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
        $config = [
            'source' => 'csv',
            'url' => ['location' => 'pages/%s/'],
            'csv' => [
                'path' => 'pages.csv',
                'data_id' => 'slug',
            ],
        ];
        foreach ($options as $key => $value) {
            $key = (string)$key;
            if (str_starts_with($key, 'csv_data_')) {
                $config['csv']['data_' . substr($key, 9)] = $value;
            } elseif ($key === 'csv_delimiter') {
                $config['csv']['delimiter'] = $value;
            } elseif ($key === 'csv_enclosure') {
                $config['csv']['enclosure'] = $value;
            } elseif (str_starts_with($key, 'url_')) {
                $config['url'][substr($key, 4)] = $value;
            } else {
                $config[$key] = $value;
            }
        }

        $section = Section::fromArray('pages', $config);

        return new CsvProvider($section, $dir);
    }

    public function testMapsColumnsAndPreservesZeroValuesWithFallbacks(): void
    {
        $provider = $this->provider(
            "\xEF\xBB\xBF\"weight\",slug,updated,frequency\r\n"
            . "0,\"a,b\",2024-01-02,weekly\r\n\r\n"
            . ",0,,\r\n",
            [
                'csv_data_lastmod' => 'updated',
                'csv_data_changefreq' => 'frequency',
                'csv_data_priority' => 'weight',
                'url_changefreq' => 'weekly',
                'url_priority' => 0.7,
                'lastmod' => '2024-01-01',
            ]
        );

        self::assertSame([
            ['pages/a,b/', '2024-01-02', 'a,b', 'weekly', 0.0],
            ['pages/0/', '2024-01-01', '0', 'weekly', 0.7],
        ], iterator_to_array($provider->yieldUrls()));
    }

    public function testEmptySectionDefaultsOmitMetadataAndUseNowFallback(): void
    {
        $provider = $this->provider(
            "slug,updated\n"
            . "foo,\n"
            . "bar,2024-03-01\n",
            ['csv_data_lastmod' => 'updated']
        );

        self::assertSame([
            ['pages/foo/', null, 'foo', null, null],
            ['pages/bar/', '2024-03-01', 'bar', null, null],
        ], iterator_to_array($provider->yieldUrls()));
    }

    public function testCustomDialectAndSectionLastmodFallback(): void
    {
        $provider = $this->provider(
            "slug;priority;changefreq\n'x;y';0.8;daily\n",
            [
                'csv_delimiter' => ';',
                'csv_enclosure' => "'",
                'csv_data_priority' => 'priority',
                'csv_data_changefreq' => 'changefreq',
                'lastmod' => '2024-05-06',
            ]
        );

        self::assertSame([
            ['pages/x;y/', '2024-05-06', 'x;y', 'daily', 0.8],
        ], iterator_to_array($provider->yieldUrls()));
    }

    #[DataProvider('invalidCsvProvider')]
    public function testInvalidCsvThrows(string $csv, array $options = [], ?string $expectedMessage = null): void
    {
        $provider = $this->provider($csv, $options);

        $this->expectException(ConfigException::class);
        if ($expectedMessage !== null) {
            $this->expectExceptionMessage($expectedMessage);
        }
        iterator_to_array($provider->yieldUrls());
    }

    public static function invalidCsvProvider(): array
    {
        return [
            'empty file' => ['', [], 'missing CSV header'],
            'duplicate ID column' => ["slug,slug\nfoo,bar\n", [], 'expected exactly one CSV column'],
            'invalid UTF-8 ID' => ["slug\ncaf\xE9\n", [], 'ID must be UTF-8'],
            'missing ID column' => ["title\nfoo\n", [], 'expected exactly one CSV column'],
            'missing mapped column' => ["slug\nfoo\n", ['csv_data_lastmod' => 'date'], 'expected exactly one CSV column'],
            'short record' => ["slug,title\nfoo\n", [], 'field count does not match the header'],
            'empty ID' => ["slug,title\n,foo\n", [], 'empty ID'],
            'unknown frequency' => ["slug,freq\nfoo,often\n", ['csv_data_changefreq' => 'freq'], 'invalid changefreq'],
            'out of range priority' => ["slug,p\nfoo,1.1\n", ['csv_data_priority' => 'p'], 'priority must be a number in range 0..1'],
            'non-numeric priority' => ["slug,p\nfoo,high\n", ['csv_data_priority' => 'p'], 'priority must be a number in range 0..1'],
            'invalid lastmod' => ["slug,date\nfoo,not-a-date\n", ['csv_data_lastmod' => 'date'], 'CSV record 2: invalid lastmod value'],
        ];
    }
}
