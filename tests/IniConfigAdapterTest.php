<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Config\ConfigLoader;
use Arris\SitemapGenerator\Exception\ConfigException;
use Arris\SitemapGenerator\Generator;
use Arris\SitemapGenerator\Output\Messenger;

final class IniConfigAdapterTest extends TestCase
{
    private function writeIni(string $dir, string $content): string
    {
        $path = $dir . '/config.ini';
        file_put_contents($path, $content);
        return $path;
    }

    public function testFullLegacyIniMapping(): void
    {
        $dir = $this->createTempDir();
        $ini = <<<INI
[___GLOBAL_SETTINGS___]
sitehref = 'https://example.test/'
sitemaps_storage = '{$dir}/out/'
sitemaps_href = 'https://example.test/sitemaps/'
sitemaps_mainindex = '\$sitemap.xml'
sitemaps_filename_separator = '_'
limit_urls = 100
limit_bytes = 50000000
use_gzip = 0
logging = 0
date_format_type = 'iso8601'
db_section_suffix = 'DATABASE'
include_root_page = 'home'
sleep_between_sections = 10
sleep_between_chunks = 20

[___GLOBAL_SETTINGS:DATABASE___]
driver = 'sqlite'
hostname = '{$dir}/db.sqlite'
username = 'root'
password = 'password'
database = 'example'
port = 3306

[articles]
enabled = 1
source = 'sql'
radical = 'articles'
sql_count_request = 'SELECT COUNT(id) AS cnt FROM articles'
sql_count_value = 'cnt'
sql_data_request = 'SELECT id, cdate FROM articles'
sql_data_id = 'id'
sql_data_lastmod = 'cdate'
url_location = 'articles/%s/'
url_priority = '0.9'
url_changefreq = 'daily'

[countries]
source = 'file'
radical = 'countries'
filename = '\$/data.txt'
url_location = 'countries/%s/'
url_priority = '0.5'
url_changefreq = 'weekly'
lastmod = 'NOW()'
INI;
        $config = ConfigLoader::load($this->writeIni($dir, $ini));
        $global = $config->global;

        self::assertSame('https://example.test/', $global->href);
        self::assertFalse($global->verbose);
        self::assertFalse($global->logging);
        self::assertSame($dir . '/out/', $global->output->directory);
        self::assertSame('https://example.test/sitemaps/', $global->output->publicHref);
        self::assertSame('$sitemap.xml', $global->output->indexFile);
        self::assertSame('_', $global->output->filenameSeparator);
        self::assertFalse($global->output->gzip);
        self::assertSame('iso8601', $global->output->dateFormat);
        self::assertSame(100, $global->limits->urlsPerFile);
        self::assertSame(50000000, $global->limits->bytesPerFile);
        self::assertSame(10, $global->sleep->betweenSections);
        self::assertSame(20, $global->sleep->betweenChunks);
        self::assertTrue($global->rootPage->enabled);
        self::assertSame('home', $global->rootPage->filePrefix);
        self::assertNotNull($config->database);
        self::assertSame('sqlite', $config->database->driver);
        self::assertSame('stream', $config->database->sqlFetchMode);
        self::assertCount(2, $config->sections);
        self::assertSame('SELECT id, cdate FROM articles', $config->sections[0]->sql?->dataRequest);
        self::assertSame('$/data.txt', $config->sections[1]->file?->path);
        self::assertNotEmpty($config->validationWarnings);
        self::assertStringContainsString('ORDER BY', $config->validationWarnings[0]);
    }

    public function testLegacyDefaults(): void
    {
        $dir = $this->createTempDir();
        $ini = <<<INI
[___GLOBAL_SETTINGS___]
sitehref = 'https://example.test/'
sitemaps_storage = '{$dir}/out/'
sitemaps_href = 'https://example.test/sitemaps/'
sitemaps_mainindex = '\$sitemap.xml'

[pages]
source = 'file'
filename = 'pages.txt'
url_location = 'pages/%s/'
INI;
        $config = ConfigLoader::load($this->writeIni($dir, $ini));
        $global = $config->global;

        self::assertTrue($global->verbose);
        self::assertFalse($global->logging);
        self::assertTrue($global->output->gzip);
        self::assertSame('Y-m-d', $global->output->dateFormat);
        self::assertSame('-', $global->output->filenameSeparator);
        self::assertSame(50000, $global->limits->urlsPerFile);
        self::assertSame(50000000, $global->limits->bytesPerFile);
        self::assertSame(0, $global->sleep->betweenSections);
        self::assertSame(0, $global->sleep->betweenChunks);
        self::assertFalse($global->rootPage->enabled);
        self::assertNull($config->database);
        self::assertSame([], $config->validationWarnings);
    }

    public function testIncludeRootPageVariants(): void
    {
        $cases = [
            ['0', false, 'root'],
            ['1', true, 'root'],
            ['home', true, 'home'],
        ];

        foreach ($cases as [$value, $enabled, $prefix]) {
            $dir = $this->createTempDir();
            $ini = <<<INI
[___GLOBAL_SETTINGS___]
sitehref = 'https://example.test/'
sitemaps_storage = '{$dir}/out/'
sitemaps_href = 'https://example.test/sitemaps/'
sitemaps_mainindex = '\$sitemap.xml'
include_root_page = {$value}

[pages]
source = 'file'
filename = 'pages.txt'
url_location = 'pages/%s/'
INI;
            $config = ConfigLoader::load($this->writeIni($dir, $ini));
            self::assertSame($enabled, $config->global->rootPage->enabled, "include_root_page={$value}");
            self::assertSame($prefix, $config->global->rootPage->filePrefix, "include_root_page={$value}");
        }
    }

    public function testInvalidIniThrows(): void
    {
        $dir = $this->createTempDir();
        $path = $this->writeIni($dir, "[broken\nfoo=bar");

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('Unable to parse INI config');
        ConfigLoader::load($path);
    }

    public function testMissingGlobalSectionThrows(): void
    {
        $dir = $this->createTempDir();
        $path = $this->writeIni($dir, "[pages]\nsource = 'file'\nfilename = 'pages.txt'\nurl_location = 'pages/%s/'");

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('missing section [___GLOBAL_SETTINGS___]');
        ConfigLoader::load($path);
    }

    public function testE2eGenerationFromIni(): void
    {
        $dir = $this->createTempDir();
        file_put_contents($dir . '/pages.txt', "alpha\nbeta\n");
        $ini = <<<INI
[___GLOBAL_SETTINGS___]
sitehref = 'https://example.test/'
sitemaps_storage = '{$dir}/out/'
sitemaps_href = 'https://example.test/sitemaps/'
sitemaps_mainindex = '\$sitemap.xml'
use_gzip = 0
logging = 0
include_root_page = 1

[pages]
enabled = 1
source = 'file'
radical = 'pages'
filename = 'pages.txt'
url_location = 'pages/%s/'
lastmod = '2024-01-02 10:00:00'
INI;
        $configPath = $this->writeIni($dir, $ini);

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();

        self::assertFileExists($dir . '/out/pages-1.xml');
        self::assertFileExists($dir . '/out/root-1.xml');
        self::assertFileExists($dir . '/out/sitemap.xml');
        self::assertFileDoesNotExist($configPath . '.state.json');
        self::assertStringContainsString('pages/alpha/', (string)file_get_contents($dir . '/out/pages-1.xml'));
    }
}
