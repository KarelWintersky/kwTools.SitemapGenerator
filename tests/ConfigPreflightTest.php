<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Config\ConfigLoader;
use Arris\SitemapGenerator\Config\ConfigPreflight;
use Arris\SitemapGenerator\Exception\ConfigException;

final class ConfigPreflightTest extends TestCase
{
    private function writeConfig(string $dir, string $sections = null): string
    {
        if (!is_file($dir . '/pages.txt')) {
            file_put_contents($dir . '/pages.txt', "alpha\n");
        }

        $sections ??= <<<YAML
  pages:
    source: 'file'
    filename: 'pages.txt'
    url_location: 'pages/%s/'
YAML;

        $config = <<<YAML
global_settings:
  sitehref: 'http://example.test/'
  sitemaps_href: 'http://example.test/sitemaps/'
  sitemaps_storage: '{$dir}/out/'
  sitemaps_mainindex: '\$sitemap.xml'
  use_gzip: false
  logging: false
  include_root_page: 0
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
    filename: 'missing.txt'
    url_location: 'pages/%s/'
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
    filename: 'missing.txt'
    url_location: 'pages/%s/'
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
        $this->expectExceptionMessage("Path for 'sitemaps_mainindex' is a directory");
        (new ConfigPreflight())->validate($config);
    }

    public function testStateFileAsDirectoryThrows(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeConfig($dir);
        mkdir($configPath . '.state.json');
        $config = ConfigLoader::load($configPath);

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('State file path is a directory');
        (new ConfigPreflight())->validate($config);
    }
}
