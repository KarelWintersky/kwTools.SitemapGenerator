<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Config\ConfigLoader;
use Arris\SitemapGenerator\Generator;
use Arris\SitemapGenerator\Output\Messenger;
use DOMDocument;

final class GeneratorTest extends TestCase
{
    private function writeConfig(string $dir, string $pagesContent, bool $useGzip = true): string
    {
        file_put_contents($dir . '/pages.txt', $pagesContent);

        $gzipValue = $useGzip ? 'true' : 'false';
        $config = <<<YAML
global_settings:
  sitehref: 'http://example.test/'
  sitemaps_href: 'http://example.test/sitemaps/'
  sitemaps_storage: '{$dir}/out/'
  sitemaps_mainindex: '\$sitemap.xml'
  limit_urls: 2
  use_gzip: {$gzipValue}
  logging: false
  date_format_type: 'iso8601'
  include_root_page: 1
  log_file: '{$dir}/run.log'
sections:
  pages:
    source: 'file'
    radical: 'pages'
    filename: 'pages.txt'
    url_location: 'pages/%s/'
    url_priority: '0.5'
    url_changefreq: 'weekly'
    lastmod: '2024-01-02 10:00:00'
YAML;

        $path = $dir . '/config.yaml';
        file_put_contents($path, $config);
        return $path;
    }

    public function testGeneratesSitemapsIndexLogAndCleansStaleFiles(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeConfig($dir, "alpha\nbeta\ngamma\n");

        $config = ConfigLoader::load($configPath);
        $messenger = new Messenger(true, $config->global->logFile);
        ob_start();
        (new Generator($config, $messenger))->generate();
        ob_end_clean();

        $out = $dir . '/out';
        self::assertFileExists($out . '/pages-1.xml.gz');
        self::assertFileExists($out . '/pages-2.xml.gz');
        self::assertFileExists($out . '/root-1.xml.gz');
        self::assertFileExists($out . '/sitemap.xml');
        self::assertFileExists($dir . '/run.log');

        $dom = new DOMDocument();
        self::assertTrue($dom->load($out . '/sitemap.xml'));
        self::assertSame(3, $dom->getElementsByTagName('sitemap')->length);

        // Повторная генерация с меньшим числом страниц должна удалить устаревший pages-2
        file_put_contents($dir . '/pages.txt', "alpha\n");
        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();

        self::assertFileExists($out . '/pages-1.xml.gz');
        self::assertFileDoesNotExist($out . '/pages-2.xml.gz');
    }

    public function testSectionCanEnableGzipWhenGlobalDisabled(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeConfig($dir, "alpha\n", false);

        $configText = (string)file_get_contents($configPath);
        $configText = str_replace("    lastmod: '2024-01-02 10:00:00'", "    lastmod: '2024-01-02 10:00:00'\n    use_gzip: true", $configText);
        file_put_contents($configPath, $configText);

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();

        self::assertFileExists($dir . '/out/pages-1.xml.gz');
        self::assertFileDoesNotExist($dir . '/out/pages-1.xml');
    }

    public function testEmptyResultDoesNotOverwriteExistingIndex(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeConfig($dir, "alpha\n");
        $out = $dir . '/out';
        mkdir($out, 0775, true);
        file_put_contents($out . '/sitemap.xml', 'existing-index');

        $config = ConfigLoader::load($configPath);
        (new Generator($config, new Messenger(false), ['nonexistent']))->generate();

        self::assertSame('existing-index', file_get_contents($out . '/sitemap.xml'));
    }
}
