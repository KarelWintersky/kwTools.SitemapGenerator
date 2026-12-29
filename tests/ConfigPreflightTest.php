<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Config\ConfigLoader;
use Arris\SitemapGenerator\Config\ConfigPreflight;
use Arris\SitemapGenerator\Exception\ConfigException;

final class ConfigPreflightTest extends TestCase
{
    private function writeConfig(string $dir, ?string $sections = null, bool $rotation = false): string
    {
        if (!is_file($dir . '/pages.txt')) {
            file_put_contents($dir . '/pages.txt', "alpha\n");
        }

        $sections ??= <<<YAML
  pages:
    source: 'file'
    file:
      path: 'pages.txt'
    url:
      location: 'pages/%s/'
YAML;

        $refresh = $rotation ? "  refresh_interval: '24h'\n" : '';

        $config = <<<YAML
global:
  href: 'http://example.test/'
{$refresh}output:
  directory: '{$dir}/out/'
  public_href: 'http://example.test/sitemaps/'
  index_file: '\$sitemap.xml'
  gzip: false
  date_format: 'iso8601'
sections:
{$sections}
YAML;

        $path = $dir . '/config.yaml';
        file_put_contents($path, $config);
        return $path;
    }

    public function testValidConfigPassesAndCreatesNothing(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeConfig($dir);
        $config = ConfigLoader::load($configPath);

        (new ConfigPreflight())->validate($config);

        self::assertDirectoryDoesNotExist($dir . '/out');
        self::assertFileDoesNotExist($configPath . '.state.json');
    }

    public function testMissingFileSectionThrows(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeConfig($dir, <<<YAML
  pages:
    source: 'file'
    file:
      path: 'missing.txt'
    url:
      location: 'pages/%s/'
YAML);
        $config = ConfigLoader::load($configPath);

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('not found!');
        (new ConfigPreflight())->validate($config);
    }

    public function testDisabledFileSectionIsIgnored(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeConfig($dir, <<<YAML
  pages:
    enabled: 0
    source: 'file'
    file:
      path: 'missing.txt'
    url:
      location: 'pages/%s/'
YAML);
        $config = ConfigLoader::load($configPath);

        (new ConfigPreflight())->validate($config);
        $this->addToAssertionCount(1);
    }

    public function testStoragePathAsFileThrows(): void
    {
        $dir = $this->createTempDir();
        file_put_contents($dir . '/out', 'not a directory');
        $configPath = $this->writeConfig($dir);
        $config = ConfigLoader::load($configPath);

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('exists and is not a directory');
        (new ConfigPreflight())->validate($config);
    }

    public function testMainIndexPathAsDirectoryThrows(): void
    {
        $dir = $this->createTempDir();
        mkdir($dir . '/out');
        mkdir($dir . '/out/sitemap.xml');
        $configPath = $this->writeConfig($dir);
        $config = ConfigLoader::load($configPath);

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage("Path for 'output.index_file' is a directory");
        (new ConfigPreflight())->validate($config);
    }

    public function testStateFileAsDirectoryThrows(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeConfig($dir, null, true);
        mkdir($configPath . '.state.json');
        $config = ConfigLoader::load($configPath);

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('State file path is a directory');
        (new ConfigPreflight())->validate($config);
    }

    public function testMissingCsvFileThrows(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeConfig($dir, <<<YAML
  products:
    source: 'csv'
    csv:
      path: 'missing.csv'
      data_id: 'slug'
    url:
      location: 'products/%s/'
YAML);
        $config = ConfigLoader::load($configPath);

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('not found!');
        (new ConfigPreflight())->validate($config);
    }

    public function testExistingCsvFilePasses(): void
    {
        $dir = $this->createTempDir();
        file_put_contents($dir . '/products.csv', "slug\nalpha\n");
        $configPath = $this->writeConfig($dir, <<<YAML
  products:
    source: 'csv'
    csv:
      path: 'products.csv'
      data_id: 'slug'
    url:
      location: 'products/%s/'
YAML);
        $config = ConfigLoader::load($configPath);

        (new ConfigPreflight())->validate($config);
        $this->addToAssertionCount(1);
    }
}
