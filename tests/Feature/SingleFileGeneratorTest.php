<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests\Feature;

use Arris\SitemapGenerator\Config\ConfigLoader;
use Arris\SitemapGenerator\Exception\SitemapGeneratorException;
use Arris\SitemapGenerator\Generator;
use Arris\SitemapGenerator\Output\Messenger;
use Arris\SitemapGenerator\Tests\TestCase;
use DOMDocument;
use Symfony\Component\Yaml\Yaml;

final class SingleFileGeneratorTest extends TestCase
{
    /**
     * @param array<int, array<string, mixed>> $sections
     */
    private function writeConfig(string $dir, array $sections, array $limits = [], bool $withRoot = true): string
    {
        $config = [
            'global' => [
                'href' => 'http://example.test/',
                'verbose' => false,
                'logging' => false,
            ],
            'output' => [
                'directory' => $dir . '/out/',
                'public_href' => 'http://example.test/sitemaps/',
                'index_file' => '$sitemap.xml',
                'gzip' => false,
                'date_format' => 'Y-m-d',
                'single_file' => true,
            ],
            'limits' => array_replace([
                'urls_per_file' => 100,
                'bytes_per_file' => '50m',
            ], $limits),
            'sections' => $sections,
        ];

        if ($withRoot) {
            $config['root_page'] = ['enabled' => true, 'file_prefix' => 'root'];
        }

        $path = $dir . '/config.yaml';
        file_put_contents($path, Yaml::dump($config, 10));
        return $path;
    }

    public function testGeneratesSingleFileWithAllSourcesRootAndMetadata(): void
    {
        $dir = $this->createTempDir();
        file_put_contents($dir . '/pages.txt', "p1\np2\n");
        file_put_contents($dir . '/products.csv', "slug,updated,frequency,weight\nprod1,,,0\nprod2,2024-05-06,daily,0.8\n");
        $configPath = $this->writeConfig($dir, [
            'pages' => [
                'source' => 'file',
                'lastmod' => '2024-01-02',
                'file' => ['path' => 'pages.txt'],
                'url' => [
                    'location' => 'pages/%s/',
                    'priority' => 0.4,
                    'changefreq' => 'weekly',
                ],
            ],
            'products' => [
                'source' => 'csv',
                'csv' => [
                    'path' => 'products.csv',
                    'data_id' => 'slug',
                    'data_lastmod' => 'updated',
                    'data_changefreq' => 'frequency',
                    'data_priority' => 'weight',
                ],
                'url' => [
                    'location' => 'products/%s/',
                    'priority' => 0.6,
                    'changefreq' => 'monthly',
                ],
            ],
        ]);

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();

        $indexPath = $dir . '/out/sitemap.xml';
        self::assertFileExists($indexPath);
        self::assertFileDoesNotExist($dir . '/out/pages-1.xml');
        self::assertFileDoesNotExist($dir . '/out/products-1.xml');
        self::assertFileDoesNotExist($dir . '/out/root-1.xml');
        self::assertFileDoesNotExist($configPath . '.state.json');

        $dom = new DOMDocument();
        self::assertTrue($dom->load($indexPath));
        self::assertSame('urlset', $dom->documentElement?->nodeName);
        self::assertSame(5, $dom->getElementsByTagName('url')->length);

        $locs = [];
        foreach ($dom->getElementsByTagName('loc') as $node) {
            $locs[] = $node->textContent;
        }
        self::assertSame([
            'http://example.test/pages/p1/',
            'http://example.test/pages/p2/',
            'http://example.test/products/prod1/',
            'http://example.test/products/prod2/',
            'http://example.test/',
        ], $locs);

        self::assertSame('weekly', $dom->getElementsByTagName('changefreq')->item(0)?->textContent);
        self::assertSame('0.4', $dom->getElementsByTagName('priority')->item(0)?->textContent);
        self::assertSame('2024-01-02', $dom->getElementsByTagName('lastmod')->item(0)?->textContent);

        // CSV row prod1: пустые freq/date -> секционные monthly / NOW(), priority=0 сохраняется
        self::assertSame('monthly', $dom->getElementsByTagName('changefreq')->item(2)?->textContent);
        self::assertSame('0', $dom->getElementsByTagName('priority')->item(2)?->textContent);
        self::assertSame(date('Y-m-d'), $dom->getElementsByTagName('lastmod')->item(2)?->textContent);

        // CSV row prod2: значения из строки
        self::assertSame('daily', $dom->getElementsByTagName('changefreq')->item(3)?->textContent);
        self::assertSame('0.8', $dom->getElementsByTagName('priority')->item(3)?->textContent);
        self::assertSame('2024-05-06', $dom->getElementsByTagName('lastmod')->item(3)?->textContent);

        // root_page
        self::assertSame('always', $dom->getElementsByTagName('changefreq')->item(4)?->textContent);
        self::assertSame('1', $dom->getElementsByTagName('priority')->item(4)?->textContent);
    }

    public function testLimitExceededKeepsOldIndexUntouched(): void
    {
        $dir = $this->createTempDir();
        file_put_contents($dir . '/pages.txt', "a\nb\n");
        $configPath = $this->writeConfig($dir, [
            'pages' => [
                'source' => 'file',
                'file' => ['path' => 'pages.txt'],
                'url' => ['location' => 'pages/%s/'],
            ],
        ], ['urls_per_file' => 1]);
        mkdir($dir . '/out');
        file_put_contents($dir . '/out/sitemap.xml', 'OLD-INDEX');

        try {
            (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
            self::fail('Expected SitemapGeneratorException');
        } catch (SitemapGeneratorException $e) {
            self::assertStringContainsString('exceeds configured limits', $e->getMessage());
        }

        self::assertSame('OLD-INDEX', (string)file_get_contents($dir . '/out/sitemap.xml'));
        self::assertFileDoesNotExist($dir . '/out/pages-1.xml');
    }

    public function testSectionsFiltersAreRejectedInSingleFileMode(): void
    {
        $dir = $this->createTempDir();
        file_put_contents($dir . '/pages.txt', "a\n");
        $configPath = $this->writeConfig($dir, [
            'pages' => [
                'source' => 'file',
                'file' => ['path' => 'pages.txt'],
                'url' => ['location' => 'pages/%s/'],
            ],
        ]);
        $config = ConfigLoader::load($configPath);

        foreach ([[['pages'], null], [null, ['pages']]] as [$filter, $force]) {
            try {
                (new Generator($config, new Messenger(false), $filter, false, $force))->generate();
                self::fail('Expected SitemapGeneratorException');
            } catch (SitemapGeneratorException $e) {
                self::assertStringContainsString('cannot be combined with --sections or --force-section', $e->getMessage());
            }
        }
    }

    public function testEmptyResultWritesEmptyUrlset(): void
    {
        $dir = $this->createTempDir();
        file_put_contents($dir . '/pages.txt', '');
        $configPath = $this->writeConfig($dir, [
            'pages' => [
                'source' => 'file',
                'file' => ['path' => 'pages.txt'],
                'url' => ['location' => 'pages/%s/'],
            ],
        ], [], false);
        mkdir($dir . '/out');
        file_put_contents($dir . '/out/sitemap.xml', 'OLD-INDEX');

        (new Generator(ConfigLoader::load($configPath), $this->quietMessenger()))->generate();

        $contents = (string)file_get_contents($dir . '/out/sitemap.xml');
        self::assertStringNotContainsString('OLD-INDEX', $contents);
        $dom = new DOMDocument();
        self::assertTrue($dom->loadXML($contents));
        self::assertSame('urlset', $dom->documentElement?->localName);
        self::assertSame(0, $dom->getElementsByTagName('url')->length);
    }
}
