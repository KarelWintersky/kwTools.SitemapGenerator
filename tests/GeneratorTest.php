<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Config\ConfigLoader;
use Arris\SitemapGenerator\Exception\SitemapGeneratorException;
use Arris\SitemapGenerator\Generator;
use Arris\SitemapGenerator\Output\Messenger;
use Arris\SitemapGenerator\State\SectionState;
use Arris\SitemapGenerator\State\StateStore;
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

    public function testCsvMetadataOverridesAndFallbacks(): void
    {
        $dir = $this->createTempDir();
        file_put_contents($dir . '/pages.csv', "slug;date;freq;weight\nfirst;2024-03-01;daily;0\nsecond;;;\nthird;;;0.00001\n");
        $path = $dir . '/config.yaml';
        file_put_contents($path, <<<YAML
global_settings:
  sitehref: 'http://example.test/'
  sitemaps_href: 'http://example.test/sitemaps/'
  sitemaps_storage: '{$dir}/out/'
  sitemaps_mainindex: '\$sitemap.xml'
  use_gzip: false
  date_format_type: 'YMD'
sections:
  pages:
    source: csv
    filename: '\$/pages.csv'
    csv_delimiter: ';'
    csv_data_id: slug
    csv_data_lastmod: date
    csv_data_changefreq: freq
    csv_data_priority: weight
    url_location: 'pages/%s/'
    url_changefreq: weekly
    url_priority: 0.7
  other:
    source: csv
    filename: pages.csv
    csv_delimiter: ';'
    csv_data_id: slug
    url_location: 'other/%s/'
YAML);

        $today = date('Y-m-d');
        (new Generator(ConfigLoader::load($path), new Messenger(false)))->generate();

        $dom = new DOMDocument();
        self::assertTrue($dom->load($dir . '/out/pages-1.xml'));
        self::assertSame('http://example.test/pages/first/', $dom->getElementsByTagName('loc')->item(0)?->textContent);
        self::assertSame('2024-03-01', $dom->getElementsByTagName('lastmod')->item(0)?->textContent);
        self::assertContains($dom->getElementsByTagName('lastmod')->item(1)?->textContent, [$today, date('Y-m-d')]);
        self::assertSame('daily', $dom->getElementsByTagName('changefreq')->item(0)?->textContent);
        self::assertSame('0', $dom->getElementsByTagName('priority')->item(0)?->textContent);
        self::assertSame('weekly', $dom->getElementsByTagName('changefreq')->item(1)?->textContent);
        self::assertSame('0.7', $dom->getElementsByTagName('priority')->item(1)?->textContent);
        self::assertSame('0.00001', $dom->getElementsByTagName('priority')->item(2)?->textContent);

        self::assertTrue($dom->load($dir . '/out/other-1.xml'));
        self::assertSame(3, $dom->getElementsByTagName('url')->length);
        self::assertSame(0, $dom->getElementsByTagName('priority')->length);
        self::assertSame(0, $dom->getElementsByTagName('changefreq')->length);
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

    private function writeRotationConfig(string $dir, string $refreshInterval = '24h'): string
    {
        file_put_contents($dir . '/pages.txt', "alpha\n");

        $config = <<<YAML
global_settings:
  sitehref: 'http://example.test/'
  sitemaps_href: 'http://example.test/sitemaps/'
  sitemaps_storage: '{$dir}/out/'
  sitemaps_mainindex: '\$sitemap.xml'
  use_gzip: false
  logging: false
  include_root_page: 0
  refresh_interval: '{$refreshInterval}'
sections:
  pages:
    source: 'file'
    radical: 'pages'
    filename: 'pages.txt'
    url_location: 'pages/%s/'
    lastmod: '2024-01-02 10:00:00'
YAML;

        $path = $dir . '/config.yaml';
        file_put_contents($path, $config);
        return $path;
    }

    public function testFreshSectionIsSkippedAndRegeneratedAfterInterval(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeRotationConfig($dir);
        $out = $dir . '/out';

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        self::assertStringContainsString('pages/alpha/', (string)file_get_contents($out . '/pages-1.xml'));

        // Меняем исходник: при свежем TTL секция должна быть пропущена
        file_put_contents($dir . '/pages.txt', "beta\n");
        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        self::assertStringContainsString('pages/alpha/', (string)file_get_contents($out . '/pages-1.xml'));
        self::assertStringNotContainsString('pages/beta/', (string)file_get_contents($out . '/pages-1.xml'));

        // Имитируем истечение TTL в state-файле
        $statePath = $configPath . '.state.json';
        self::assertFileExists($statePath);
        $stateStore = new StateStore($statePath);
        $state = $stateStore->load();
        $old = $state['pages'];
        $state['pages'] = new SectionState(
            status: $old->status,
            generatedAt: date('c', time() - 90000),
            nextRunAt: date('c', time() - 1),
            configHash: $old->configHash,
            files: $old->files,
            offset: $old->offset,
            limit: $old->limit,
            startingSuffix: $old->startingSuffix,
        );
        $stateStore->save($state);

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        $contents = (string)file_get_contents($out . '/pages-1.xml');
        self::assertStringContainsString('pages/beta/', $contents);
        self::assertStringNotContainsString('pages/alpha/', $contents);
    }

    public function testForceBypassesRefreshInterval(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeRotationConfig($dir);
        $out = $dir . '/out';

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        file_put_contents($dir . '/pages.txt', "gamma\n");

        (new Generator(ConfigLoader::load($configPath), new Messenger(false), null, true))->generate();

        self::assertStringContainsString('pages/gamma/', (string)file_get_contents($out . '/pages-1.xml'));
    }

    public function testForceSectionRegeneratesOnlyNamedSection(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeRotationConfig($dir);
        $out = $dir . '/out';

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();

        file_put_contents($dir . '/pages.txt', "delta\n");
        file_put_contents($dir . '/other.txt', "one\n");
        $configText = (string)file_get_contents($configPath);
        $configText .= "\n  other:\n    source: 'file'\n    radical: 'other'\n    filename: 'other.txt'\n    url_location: 'other/%s/'\n    lastmod: '2024-01-02 10:00:00'\n";
        file_put_contents($configPath, $configText);

        // other — новая секция (сгенерируется), pages свежая, но её форсируем
        (new Generator(ConfigLoader::load($configPath), new Messenger(false), null, false, ['pages']))->generate();

        self::assertStringContainsString('pages/delta/', (string)file_get_contents($out . '/pages-1.xml'));
        self::assertFileExists($out . '/other-1.xml');
    }

    public function testConfigChangeInvalidatesFreshState(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeRotationConfig($dir);
        $out = $dir . '/out';

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();

        $configText = str_replace("url_location: 'pages/%s/'", "url_location: 'articles/%s/'", (string)file_get_contents($configPath));
        file_put_contents($configPath, $configText);

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();

        self::assertStringContainsString('articles/alpha/', (string)file_get_contents($out . '/pages-1.xml'));
    }

    public function testMissingGeneratedFileTriggersRegeneration(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeRotationConfig($dir);
        $out = $dir . '/out';

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        unlink($out . '/pages-1.xml');
        file_put_contents($dir . '/pages.txt', "fresh\n");

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();

        self::assertFileExists($out . '/pages-1.xml');
        self::assertStringContainsString('pages/fresh/', (string)file_get_contents($out . '/pages-1.xml'));
    }

    public function testNoDueSectionsSkipsIndexAndStateRewrite(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeRotationConfig($dir);
        $out = $dir . '/out';

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        $statePath = $configPath . '.state.json';
        $stateBefore = (string)file_get_contents($statePath);
        file_put_contents($out . '/sitemap.xml', 'sentinel-index');

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();

        self::assertSame('sentinel-index', (string)file_get_contents($out . '/sitemap.xml'));
        self::assertSame($stateBefore, (string)file_get_contents($statePath));
    }

    public function testFreshSqlSectionDoesNotConnectToDatabase(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('pdo_sqlite extension is not loaded');
        }

        $dir = $this->createTempDir();
        $dbPath = $dir . '/test.sqlite';
        $pdo = new \PDO('sqlite:' . $dbPath);
        $pdo->exec('CREATE TABLE articles (id INTEGER PRIMARY KEY, cdate TEXT)');
        $pdo->exec("INSERT INTO articles VALUES (1, '2024-01-01 12:00:00')");
        $pdo = null;

        $config = <<<YAML
global_settings:
  sitehref: 'http://example.test/'
  sitemaps_href: 'http://example.test/sitemaps/'
  sitemaps_storage: '{$dir}/out/'
  sitemaps_mainindex: '\$sitemap.xml'
  use_gzip: false
  logging: false
  include_root_page: 0
  refresh_interval: '24h'
database:
  driver: 'sqlite'
  hostname: '{$dbPath}'
sections:
  articles:
    source: 'sql'
    radical: 'articles'
    sql_count_request: 'SELECT COUNT(id) AS cnt FROM articles'
    sql_count_value: 'cnt'
    sql_data_request: 'SELECT id, cdate FROM articles ORDER BY id'
    sql_data_id: 'id'
    sql_data_lastmod: 'cdate'
    url_location: 'articles/%s/'
YAML;
        $configPath = $dir . '/config.yaml';
        file_put_contents($configPath, $config);

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        self::assertFileExists($dir . '/out/articles-1.xml');

        // Ломаем БД и путь к ней: при свежем TTL генератор не должен пытаться подключаться
        unlink($dbPath);
        $brokenConfig = str_replace($dbPath, $dir . '/missing.sqlite', $config);
        file_put_contents($configPath, $brokenConfig);

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        self::assertFileExists($dir . '/out/articles-1.xml');
    }

    public function testSectionErrorPreservesOldFilesIndexAndState(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeRotationConfig($dir);
        $out = $dir . '/out';

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        $indexBefore = (string)file_get_contents($out . '/sitemap.xml');
        unlink($dir . '/pages.txt');

        try {
            (new Generator(ConfigLoader::load($configPath), new Messenger(false), null, true))->generate();
            self::fail('Expected SitemapGeneratorException');
        } catch (SitemapGeneratorException $e) {
            self::assertStringContainsString('[pages]', $e->getMessage());
        }

        self::assertFileExists($out . '/pages-1.xml');
        self::assertSame($indexBefore, (string)file_get_contents($out . '/sitemap.xml'));

        $state = (new StateStore($configPath . '.state.json'))->load();
        self::assertSame(SectionState::STATUS_ERROR, $state['pages']->status);
        self::assertSame(['pages-1.xml'], $state['pages']->files);
        self::assertNotNull($state['pages']->error);
        self::assertNotNull($state['pages']->lastErrorAt);
    }

    public function testIndexIsBuiltFromStateForUnselectedSections(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeRotationConfig($dir);
        $out = $dir . '/out';

        file_put_contents($dir . '/other.txt', "one\n");
        $configText = (string)file_get_contents($configPath);
        $configText .= "\n  other:\n    source: 'file'\n    radical: 'other'\n    filename: 'other.txt'\n    url_location: 'other/%s/'\n    lastmod: '2024-01-02 10:00:00'\n";
        file_put_contents($configPath, $configText);

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();

        // Перегенерируем только pages; other должен остаться в индексе из state
        (new Generator(ConfigLoader::load($configPath), new Messenger(false), ['pages'], true))->generate();

        $dom = new DOMDocument();
        self::assertTrue($dom->load($out . '/sitemap.xml'));
        $locs = [];
        foreach ($dom->getElementsByTagName('loc') as $node) {
            $locs[] = $node->textContent;
        }
        sort($locs);
        self::assertSame([
            'http://example.test/sitemaps/other-1.xml',
            'http://example.test/sitemaps/pages-1.xml',
        ], $locs);
    }
}
