<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Config\ConfigLoader;
use Arris\SitemapGenerator\Exception\SitemapGeneratorException;
use Arris\SitemapGenerator\Generator;
use Arris\SitemapGenerator\Output\Messenger;
use Arris\SitemapGenerator\State\SectionState;
use Arris\SitemapGenerator\State\State;
use Arris\SitemapGenerator\State\StateStore;
use DOMDocument;

final class GeneratorTest extends TestCase
{
    private function writeConfig(string $dir, string $pagesContent, bool $useGzip = true): string
    {
        file_put_contents($dir . '/pages.txt', $pagesContent);

        $gzipValue = $useGzip ? 'true' : 'false';
        $config = <<<YAML
global:
  href: 'http://example.test/'
  verbose: false
  logging: false
  log_file: '{$dir}/run.log'
output:
  directory: '{$dir}/out/'
  public_href: 'http://example.test/sitemaps/'
  index_file: '\$sitemap.xml'
  filename_separator: '-'
  gzip: {$gzipValue}
  date_format: 'iso8601'
limits:
  urls_per_file: 2
  bytes_per_file: 50m
sleep:
  between_sections: 0
  between_chunks: 0
root_page:
  enabled: true
sections:
  pages:
    source: 'file'
    radical: 'pages'
    lastmod: '2024-01-02 10:00:00'
    file:
      path: 'pages.txt'
    url:
      location: 'pages/%s/'
      priority: '0.5'
      changefreq: 'weekly'
YAML;

        $path = $dir . '/config.yaml';
        file_put_contents($path, $config);
        return $path;
    }

    private function writeRotationConfig(string $dir, string $refreshInterval = '24h', bool $withRoot = false): string
    {
        file_put_contents($dir . '/pages.txt', "alpha\n");

        $root = $withRoot ? "root_page:\n  enabled: true\n" : '';
        $config = <<<YAML
global:
  href: 'http://example.test/'
  verbose: false
  logging: false
  refresh_interval: '{$refreshInterval}'
output:
  directory: '{$dir}/out/'
  public_href: 'http://example.test/sitemaps/'
  index_file: '\$sitemap.xml'
  filename_separator: '-'
  gzip: false
  date_format: 'iso8601'
{$root}sections:
  pages:
    source: 'file'
    radical: 'pages'
    lastmod: '2024-01-02 10:00:00'
    file:
      path: 'pages.txt'
    url:
      location: 'pages/%s/'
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
        $messenger = new Messenger(false, true, $config->global->logFile);
        (new Generator($config, $messenger))->generate();

        $out = $dir . '/out';
        self::assertFileExists($out . '/pages-1.xml.gz');
        self::assertFileExists($out . '/pages-2.xml.gz');
        self::assertFileExists($out . '/root-1.xml.gz');
        self::assertFileExists($out . '/sitemap.xml');
        self::assertFileExists($dir . '/run.log');
        self::assertFileDoesNotExist($configPath . '.state.json');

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
        $configText = str_replace(
            "global:\n  href: 'http://example.test/'\n",
            "global:\n  href: 'http://example.test/'\n  state_file: '{$dir}/state.json'\n",
            (string)file_get_contents($configPath)
        );
        file_put_contents($configPath, $configText);
        $out = $dir . '/out';
        mkdir($out, 0775, true);
        file_put_contents($out . '/sitemap.xml', 'existing-index');

        $config = ConfigLoader::load($configPath);
        (new Generator($config, $this->quietMessenger(), ['nonexistent']))->generate();

        self::assertSame('existing-index', file_get_contents($out . '/sitemap.xml'));
    }

    public function testSectionFiltersRequireEnabledState(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeConfig($dir, "alpha\n");
        $config = ConfigLoader::load($configPath);

        try {
            (new Generator($config, $this->quietMessenger(), ['pages']))->generate();
            self::fail('Expected SitemapGeneratorException for --sections without state');
        } catch (SitemapGeneratorException $e) {
            self::assertStringContainsString('--sections and --force-section require state', $e->getMessage());
        }

        try {
            (new Generator($config, $this->quietMessenger(), null, false, ['pages']))->generate();
            self::fail('Expected SitemapGeneratorException for --force-section without state');
        } catch (SitemapGeneratorException $e) {
            self::assertStringContainsString('--sections and --force-section require state', $e->getMessage());
        }
    }

    public function testExplicitStateFileIsCreatedEvenWithoutRotation(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeConfig($dir, "alpha\n");
        $configText = str_replace(
            "global:\n  href: 'http://example.test/'\n",
            "global:\n  href: 'http://example.test/'\n  state_file: '{$dir}/explicit.state.json'\n",
            (string)file_get_contents($configPath)
        );
        file_put_contents($configPath, $configText);

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();

        self::assertFileExists($dir . '/explicit.state.json');
        self::assertFileDoesNotExist($configPath . '.state.json');
    }

    public function testFreshSectionIsSkippedAndRegeneratedAfterInterval(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeRotationConfig($dir);
        $out = $dir . '/out';

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        self::assertStringContainsString('pages/alpha/', (string)file_get_contents($out . '/pages-1.xml'));

        $statePath = $configPath . '.state.json';
        self::assertFileExists($statePath);
        $stateStore = new StateStore($statePath);
        $state = $stateStore->load();
        self::assertNull($state->sections['pages']->queryFingerprint);
        self::assertSame('file', $state->sections['pages']->source['type'] ?? null);

        // Свежий TTL и неизменённый исходник: секция пропускается, индекс/файлы не трогаем
        file_put_contents($out . '/pages-1.xml', 'sentinel');
        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        self::assertSame('sentinel', (string)file_get_contents($out . '/pages-1.xml'));

        // Имитируем истечение TTL в state-файле
        $state = $stateStore->load();
        $old = $state->sections['pages'];
        $sections = $state->sections;
        $sections['pages'] = new SectionState(
            status: $old->status,
            generatedAt: date('c', time() - 90000),
            nextRunAt: date('c', time() - 1),
            configHash: $old->configHash,
            queryFingerprint: $old->queryFingerprint,
            source: $old->source,
            files: $old->files,
            urlsTotal: $old->urlsTotal,
            startingSuffix: $old->startingSuffix,
        );
        $stateStore->save(new State($sections, $state->database));

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        self::assertStringContainsString('pages/alpha/', (string)file_get_contents($out . '/pages-1.xml'));
    }

    public function testFileContentChangeInvalidatesFreshState(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeRotationConfig($dir);
        $out = $dir . '/out';

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        file_put_contents($dir . '/pages.txt', "beta\n");

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();

        self::assertStringContainsString('pages/beta/', (string)file_get_contents($out . '/pages-1.xml'));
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
        $configText .= "\n  other:\n    source: 'file'\n    radical: 'other'\n    lastmod: '2024-01-02 10:00:00'\n    file:\n      path: 'other.txt'\n    url:\n      location: 'other/%s/'\n";
        file_put_contents($configPath, $configText);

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

        $configText = str_replace("location: 'pages/%s/'", "location: 'articles/%s/'", (string)file_get_contents($configPath));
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

    private function writeSqlConfig(string $dir, string $dbPath, string $refreshInterval = '24h'): string
    {
        $config = <<<YAML
global:
  href: 'http://example.test/'
  verbose: false
  logging: false
  refresh_interval: '{$refreshInterval}'
output:
  directory: '{$dir}/out/'
  public_href: 'http://example.test/sitemaps/'
  index_file: '\$sitemap.xml'
  gzip: false
  date_format: 'iso8601'
limits:
  urls_per_file: 2
  bytes_per_file: 50m
database:
  driver: 'sqlite'
  hostname: '{$dbPath}'
sections:
  articles:
    source: 'sql'
    radical: 'articles'
    url:
      location: 'articles/%s/'
    sql:
      data_request: 'SELECT id, cdate FROM articles ORDER BY id'
      data_id: 'id'
      data_lastmod: 'cdate'
YAML;
        $path = $dir . '/config.yaml';
        file_put_contents($path, $config);
        return $path;
    }

    private function createSqlite(string $dbPath): void
    {
        $pdo = new \PDO('sqlite:' . $dbPath);
        $pdo->exec('CREATE TABLE articles (id INTEGER PRIMARY KEY, cdate TEXT)');
        $pdo->exec("INSERT INTO articles VALUES (1, '2024-01-01 12:00:00'), (2, '2024-02-03 15:30:00'), (3, '2024-03-04 00:00:00')");
    }

    public function testSqlStateContainsQueryAndFileMetadata(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('pdo_sqlite extension is not loaded');
        }

        $dir = $this->createTempDir();
        $dbPath = $dir . '/test.sqlite';
        $this->createSqlite($dbPath);
        $configPath = $this->writeSqlConfig($dir, $dbPath);

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();

        $state = (new StateStore($configPath . '.state.json'))->load();
        self::assertSame('sqlite', $state->database['driver'] ?? null);
        self::assertArrayNotHasKey('password', $state->database ?? []);
        $articles = $state->sections['articles'];
        self::assertSame(3, $articles->urlsTotal);
        self::assertCount(2, $articles->files);
        self::assertSame('1', $articles->files[0]['id_first']);
        self::assertSame('2', $articles->files[0]['id_last']);
        self::assertSame(md5('1,2'), $articles->files[0]['ids_md5']);
        self::assertSame(2, $articles->files[0]['urls']);
        self::assertSame('3', $articles->files[1]['id_first']);
        self::assertSame(md5('3'), $articles->files[1]['ids_md5']);
        self::assertSame('sql', $articles->source['type'] ?? null);
        self::assertSame('SELECT id, cdate FROM articles ORDER BY id', $articles->source['data_request'] ?? null);
        self::assertNotNull($articles->queryFingerprint);
    }

    public function testFreshSqlSectionDoesNotConnectToDatabase(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('pdo_sqlite extension is not loaded');
        }

        $dir = $this->createTempDir();
        $dbPath = $dir . '/test.sqlite';
        $this->createSqlite($dbPath);
        $configPath = $this->writeSqlConfig($dir, $dbPath);

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        self::assertFileExists($dir . '/out/articles-1.xml');

        // Удаляем БД: при свежем TTL генератор не должен пытаться подключаться
        unlink($dbPath);

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        self::assertFileExists($dir . '/out/articles-1.xml');
    }

    public function testDatabaseIdentityChangeInvalidatesSqlState(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('pdo_sqlite extension is not loaded');
        }

        $dir = $this->createTempDir();
        $dbPath = $dir . '/test.sqlite';
        $this->createSqlite($dbPath);
        $configPath = $this->writeSqlConfig($dir, $dbPath);

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();

        $configText = str_replace("hostname: '{$dbPath}'", "hostname: '{$dir}/other.sqlite'", (string)file_get_contents($configPath));
        file_put_contents($configPath, $configText);

        // Другая БД должна считаться изменением идентичности и перегенерировать SQL-секцию
        $this->createSqlite($dir . '/other.sqlite');

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        $state = (new StateStore($configPath . '.state.json'))->load();
        self::assertSame($dir . '/other.sqlite', $state->database['hostname'] ?? null);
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
            (new Generator(ConfigLoader::load($configPath), $this->quietMessenger(), null, true))->generate();
            self::fail('Expected SitemapGeneratorException');
        } catch (SitemapGeneratorException $e) {
            self::assertStringContainsString('[pages]', $e->getMessage());
        }

        self::assertFileExists($out . '/pages-1.xml');
        self::assertSame($indexBefore, (string)file_get_contents($out . '/sitemap.xml'));

        $state = (new StateStore($configPath . '.state.json'))->load();
        self::assertSame(SectionState::STATUS_ERROR, $state->sections['pages']->status);
        self::assertSame(['pages-1.xml'], $state->sections['pages']->fileNames());
        self::assertNotNull($state->sections['pages']->error);
        self::assertNotNull($state->sections['pages']->lastErrorAt);
    }

    public function testIndexIsBuiltFromStateForUnselectedSections(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeRotationConfig($dir);
        $out = $dir . '/out';

        file_put_contents($dir . '/other.txt', "one\n");
        $configText = (string)file_get_contents($configPath);
        $configText .= "\n  other:\n    source: 'file'\n    radical: 'other'\n    lastmod: '2024-01-02 10:00:00'\n    file:\n      path: 'other.txt'\n    url:\n      location: 'other/%s/'\n";
        file_put_contents($configPath, $configText);

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();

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

    public function testCustomDateFormat(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeRotationConfig($dir);
        $configText = str_replace("date_format: 'iso8601'", "date_format: 'Y-m-d'", (string)file_get_contents($configPath));
        file_put_contents($configPath, $configText);

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();

        $contents = (string)file_get_contents($dir . '/out/pages-1.xml');
        self::assertStringContainsString('<lastmod>2024-01-02</lastmod>', $contents);
    }

    public function testCsvGenerationMetadataFallbacksAndState(): void
    {
        $dir = $this->createTempDir();
        file_put_contents($dir . '/pages.csv', "slug;date;freq;weight\nfirst;2024-03-01;daily;0\nsecond;;;\nthird;;;0.00001\n");
        $config = <<<YAML
global:
  href: 'http://example.test/'
  refresh_interval: '24h'
output:
  directory: '{$dir}/out/'
  public_href: 'http://example.test/sitemaps/'
  index_file: '\$sitemap.xml'
  gzip: false
  date_format: 'Y-m-d'
limits:
  urls_per_file: 2
  bytes_per_file: 50m
sections:
  products:
    source: 'csv'
    radical: 'products'
    lastmod: '2024-02-02'
    csv:
      path: 'pages.csv'
      delimiter: ';'
      data_id: 'slug'
      data_lastmod: 'date'
      data_changefreq: 'freq'
      data_priority: 'weight'
    url:
      location: 'products/%s/'
      changefreq: 'weekly'
      priority: 0.7
YAML;
        $configPath = $dir . '/config.yaml';
        file_put_contents($configPath, $config);

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();

        $dom = new DOMDocument();
        self::assertTrue($dom->load($dir . '/out/products-1.xml'));
        self::assertSame('http://example.test/products/first/', $dom->getElementsByTagName('loc')->item(0)?->textContent);
        self::assertSame('2024-03-01', $dom->getElementsByTagName('lastmod')->item(0)?->textContent);
        self::assertSame('daily', $dom->getElementsByTagName('changefreq')->item(0)?->textContent);
        self::assertSame('0', $dom->getElementsByTagName('priority')->item(0)?->textContent);
        self::assertSame('http://example.test/products/second/', $dom->getElementsByTagName('loc')->item(1)?->textContent);
        self::assertSame('2024-02-02', $dom->getElementsByTagName('lastmod')->item(1)?->textContent);
        self::assertSame('weekly', $dom->getElementsByTagName('changefreq')->item(1)?->textContent);
        self::assertSame('0.7', $dom->getElementsByTagName('priority')->item(1)?->textContent);

        $dom2 = new DOMDocument();
        self::assertTrue($dom2->load($dir . '/out/products-2.xml'));
        self::assertSame('http://example.test/products/third/', $dom2->getElementsByTagName('loc')->item(0)?->textContent);
        self::assertSame('0.00001', $dom2->getElementsByTagName('priority')->item(0)?->textContent);

        $state = (new StateStore($configPath . '.state.json'))->load();
        $products = $state->sections['products'];
        self::assertSame('csv', $products->source['type'] ?? null);
        self::assertNotNull($products->source['md5'] ?? null);
        self::assertSame(3, $products->urlsTotal);
        self::assertSame('first', $products->files[0]['id_first']);
        self::assertSame('second', $products->files[0]['id_last']);
        self::assertSame(md5('first,second'), $products->files[0]['ids_md5']);
        self::assertSame('third', $products->files[1]['id_first']);
        self::assertSame(md5('third'), $products->files[1]['ids_md5']);
    }

    public function testCsvOmitsMissingChangefreqAndPriority(): void
    {
        $dir = $this->createTempDir();
        file_put_contents($dir . '/pages.csv', "slug,date\nfoo,\n");
        $config = <<<YAML
global:
  href: 'http://example.test/'
output:
  directory: '{$dir}/out/'
  public_href: 'http://example.test/sitemaps/'
  index_file: '\$sitemap.xml'
  gzip: false
  date_format: 'Y-m-d'
sections:
  pages:
    source: 'csv'
    csv:
      path: 'pages.csv'
      data_id: 'slug'
      data_lastmod: 'date'
    url:
      location: 'pages/%s/'
YAML;
        $configPath = $dir . '/config.yaml';
        file_put_contents($configPath, $config);

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();

        $xml = (string)file_get_contents($dir . '/out/pages-1.xml');
        self::assertStringContainsString('<loc>http://example.test/pages/foo/</loc>', $xml);
        self::assertStringNotContainsString('<changefreq>', $xml);
        self::assertStringNotContainsString('<priority>', $xml);
    }

    public function testEmptyResultWritesEmptyIndexAndRemovesStaleFiles(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeRotationConfig($dir);
        $out = $dir . '/out';

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        self::assertFileExists($out . '/pages-1.xml');
        $dom = new DOMDocument();
        self::assertTrue($dom->load($out . '/sitemap.xml'));
        self::assertSame(1, $dom->getElementsByTagName('sitemap')->length);

        file_put_contents($dir . '/pages.txt', '');
        (new Generator(ConfigLoader::load($configPath), $this->quietMessenger(), null, true))->generate();

        self::assertFileDoesNotExist($out . '/pages-1.xml');
        $index = new DOMDocument();
        self::assertTrue($index->load($out . '/sitemap.xml'));
        self::assertSame('sitemapindex', $index->documentElement?->localName);
        self::assertSame(0, $index->getElementsByTagName('sitemap')->length);
        self::assertSame(0, $index->getElementsByTagName('loc')->length);

        $state = (new StateStore($configPath . '.state.json'))->load();
        self::assertSame(SectionState::STATUS_OK, $state->sections['pages']->status);
        self::assertSame(0, $state->sections['pages']->urlsTotal);
        self::assertSame([], $state->sections['pages']->fileNames());
    }

    public function testEmptyResultWithTransactionalFullWritesEmptyIndex(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeRotationConfig($dir);
        $configText = str_replace(
            "  refresh_interval: '24h'\n",
            "  refresh_interval: '24h'\n  transactional: 'full'\n",
            (string)file_get_contents($configPath)
        );
        file_put_contents($configPath, $configText);
        $out = $dir . '/out';

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        self::assertFileExists($out . '/pages-1.xml');

        file_put_contents($dir . '/pages.txt', '');
        (new Generator(ConfigLoader::load($configPath), $this->quietMessenger(), null, true))->generate();

        self::assertFileDoesNotExist($out . '/pages-1.xml');
        $index = new DOMDocument();
        self::assertTrue($index->load($out . '/sitemap.xml'));
        self::assertSame('sitemapindex', $index->documentElement?->localName);
        self::assertSame(0, $index->getElementsByTagName('sitemap')->length);
        self::assertSame([], $this->stagingEntries($out));
        self::assertSame([], $this->stagingEntries($dir));
    }

    public function testLockUsesAbsoluteIndexPathAndAllowsOtherSites(): void
    {
        $dirA = $this->createTempDir();
        $dirB = $this->createTempDir();
        $configA = $this->writeConfig($dirA, "alpha\n");
        $configB = $this->writeConfig($dirB, "beta\n");
        $outA = $dirA . '/out';
        $outB = $dirB . '/out';

        (new Generator(ConfigLoader::load($configA), $this->quietMessenger()))->generate();
        self::assertFileExists($outA . '/sitemap.xml');

        $expectedLockA = $outA . '/.sitemapgenerator-' . md5((string)realpath($outA) . '/sitemap.xml') . '.lock';
        self::assertFileExists($expectedLockA);
        self::assertSame(0666, fileperms($expectedLockA) & 0777);

        $handle = fopen($expectedLockA, 'c');
        self::assertNotFalse($handle);
        self::assertTrue(flock($handle, LOCK_EX | LOCK_NB));

        try {
            // Тот же сайт (тот же абсолютный индекс) заблокирован
            try {
                (new Generator(ConfigLoader::load($configA), $this->quietMessenger()))->generate();
                self::fail('Expected lock exception for the same site');
            } catch (SitemapGeneratorException $e) {
                self::assertStringContainsString('Another sitemap generator process is already running', $e->getMessage());
            }

            // Другой сайт с тем же сырым index_file '$sitemap.xml' не блокируется
            (new Generator(ConfigLoader::load($configB), $this->quietMessenger()))->generate();
            self::assertFileExists($outB . '/sitemap.xml');
            self::assertFileExists($outB . '/.sitemapgenerator-' . md5((string)realpath($outB) . '/sitemap.xml') . '.lock');
            self::assertNotSame($expectedLockA, $outB . '/.sitemapgenerator-' . md5((string)realpath($outB) . '/sitemap.xml') . '.lock');

            // Другой конфиг, указывающий на тот же абсолютный индекс, тоже заблокирован
            $configTextB = str_replace(
                "index_file: '\$sitemap.xml'",
                "index_file: '{$outA}/sitemap.xml'",
                (string)file_get_contents($configB)
            );
            $configPathC = $dirB . '/config-absolute.yaml';
            file_put_contents($configPathC, $configTextB);
            try {
                (new Generator(ConfigLoader::load($configPathC), $this->quietMessenger()))->generate();
                self::fail('Expected lock exception for the same absolute index');
            } catch (SitemapGeneratorException $e) {
                self::assertStringContainsString('Another sitemap generator process is already running', $e->getMessage());
            }
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        (new Generator(ConfigLoader::load($configA), $this->quietMessenger()))->generate();
        self::assertFileExists($outA . '/sitemap.xml');
    }

    private function writeTransactionalCsvConfig(string $dir, string $transactional = 'full'): string
    {
        $config = <<<YAML
global:
  href: 'http://example.test/'
  refresh_interval: '24h'
  transactional: '{$transactional}'
output:
  directory: '{$dir}/out/'
  public_href: 'http://example.test/sitemaps/'
  index_file: '\$sitemap.xml'
  gzip: false
  date_format: 'iso8601'
limits:
  urls_per_file: 2
  bytes_per_file: 50m
sections:
  products:
    source: 'csv'
    radical: 'products'
    lastmod: '2024-01-01 10:00:00'
    csv:
      path: 'data.csv'
      data_id: 'slug'
      data_lastmod: 'date'
    url:
      location: 'products/%s/'
YAML;
        $path = $dir . '/config.yaml';
        file_put_contents($path, $config);
        return $path;
    }

    /**
     * @return array<int, string>
     */
    private function stagingEntries(string $dir): array
    {
        $entries = glob($dir . '/.sitemap-tmp-*');
        return $entries === false ? [] : $entries;
    }

    public function testTransactionalFullSuccessReplacesFilesIndexStateAndCleansStaging(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeRotationConfig($dir);
        $configText = str_replace(
            "  refresh_interval: '24h'\n",
            "  refresh_interval: '24h'\n  transactional: 'full'\n",
            (string)file_get_contents($configPath)
        );
        $configText = str_replace(
            "\nsections:",
            "\nlimits:\n  urls_per_file: 2\n  bytes_per_file: 50m\nsections:",
            $configText
        );
        file_put_contents($configPath, $configText);
        file_put_contents($dir . '/pages.txt', "alpha\nbeta\ngamma\n");
        $out = $dir . '/out';

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        self::assertFileExists($out . '/pages-1.xml');
        self::assertFileExists($out . '/pages-2.xml');
        self::assertSame([], $this->stagingEntries($out));
        self::assertSame([], $this->stagingEntries($dir));

        file_put_contents($dir . '/pages.txt', "delta\n");
        (new Generator(ConfigLoader::load($configPath), new Messenger(false), null, true))->generate();

        self::assertFileExists($out . '/pages-1.xml');
        self::assertFileDoesNotExist($out . '/pages-2.xml');
        self::assertStringContainsString('pages/delta/', (string)file_get_contents($out . '/pages-1.xml'));
        $dom = new DOMDocument();
        self::assertTrue($dom->load($out . '/sitemap.xml'));
        self::assertSame(1, $dom->getElementsByTagName('sitemap')->length);
        self::assertSame([], $this->stagingEntries($out));
        self::assertSame([], $this->stagingEntries($dir));

        $state = (new StateStore($configPath . '.state.json'))->load();
        self::assertSame(['pages-1.xml'], $state->sections['pages']->fileNames());
    }

    public function testTransactionalFullErrorMidSectionPreservesEverything(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeTransactionalCsvConfig($dir, 'full');
        $out = $dir . '/out';
        file_put_contents($dir . '/data.csv', "slug,date\na,2024-01-01\nb,2024-01-02\nc,2024-01-03\n");

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        $statePath = $configPath . '.state.json';
        $before = [
            'products-1.xml' => (string)file_get_contents($out . '/products-1.xml'),
            'products-2.xml' => (string)file_get_contents($out . '/products-2.xml'),
            'sitemap.xml' => (string)file_get_contents($out . '/sitemap.xml'),
            'state' => (string)file_get_contents($statePath),
        ];
        self::assertFileExists($out . '/products-2.xml');
        self::assertSame([], $this->stagingEntries($out));

        // Первые два файла успевают записаться в staging, ошибка — на 4-й строке CSV
        file_put_contents(
            $dir . '/data.csv',
            "slug,date\none,2024-02-01\ntwo,2024-02-02\nthree,2024-02-03\nfour,not-a-date\n"
        );

        try {
            (new Generator(ConfigLoader::load($configPath), new Messenger(false), null, true))->generate();
            self::fail('Expected SitemapGeneratorException');
        } catch (SitemapGeneratorException $e) {
            self::assertStringContainsString('[products]', $e->getMessage());
        }

        self::assertSame($before['products-1.xml'], (string)file_get_contents($out . '/products-1.xml'));
        self::assertSame($before['products-2.xml'], (string)file_get_contents($out . '/products-2.xml'));
        self::assertSame($before['sitemap.xml'], (string)file_get_contents($out . '/sitemap.xml'));
        self::assertSame($before['state'], (string)file_get_contents($statePath));
        self::assertSame([], $this->stagingEntries($out));
        self::assertSame([], $this->stagingEntries($dir));
    }

    public function testTransactionalPartialErrorIsolatesOnlyFailedSection(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeRotationConfig($dir);
        $configText = str_replace(
            "  refresh_interval: '24h'\n",
            "  refresh_interval: '24h'\n  transactional: 'partial'\n",
            (string)file_get_contents($configPath)
        );
        file_put_contents($dir . '/other.txt', "one\n");
        $configText .= "\n  other:\n    source: 'file'\n    radical: 'other'\n    lastmod: '2024-01-02 10:00:00'\n    file:\n      path: 'other.txt'\n    url:\n      location: 'other/%s/'\n";
        file_put_contents($configPath, $configText);
        $out = $dir . '/out';

        (new Generator(ConfigLoader::load($configPath), new Messenger(false)))->generate();
        $pagesBefore = (string)file_get_contents($out . '/pages-1.xml');
        self::assertFileExists($out . '/other-1.xml');
        $statePath = $configPath . '.state.json';

        unlink($dir . '/pages.txt');
        file_put_contents($dir . '/other.txt', "changed\n");

        try {
            (new Generator(ConfigLoader::load($configPath), $this->quietMessenger(), null, true))->generate();
            self::fail('Expected SitemapGeneratorException');
        } catch (SitemapGeneratorException $e) {
            self::assertStringContainsString('[pages]', $e->getMessage());
        }

        // Упавшая страница осталась нетронутой, other закоммичена
        self::assertSame($pagesBefore, (string)file_get_contents($out . '/pages-1.xml'));
        self::assertStringContainsString('other/changed/', (string)file_get_contents($out . '/other-1.xml'));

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

        $state = (new StateStore($statePath))->load();
        self::assertSame(SectionState::STATUS_ERROR, $state->sections['pages']->status);
        self::assertSame(['pages-1.xml'], $state->sections['pages']->fileNames());
        self::assertSame(SectionState::STATUS_OK, $state->sections['other']->status);
        self::assertSame(['other-1.xml'], $state->sections['other']->fileNames());
        self::assertSame([], $this->stagingEntries($out));
        self::assertSame([], $this->stagingEntries($dir));
    }
}
