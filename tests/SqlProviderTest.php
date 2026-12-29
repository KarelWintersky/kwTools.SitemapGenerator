<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\Database\Connector;
use Arris\SitemapGenerator\Config\DatabaseSettings;
use Arris\SitemapGenerator\Config\Section;
use Arris\SitemapGenerator\Database\ConnectionFactory;
use Arris\SitemapGenerator\Exception\ConfigException;
use Arris\SitemapGenerator\Exception\SitemapGeneratorException;
use Arris\SitemapGenerator\Sitemap\Provider\SqlProvider;
use PDO;

final class SqlProviderTest extends TestCase
{
    private string $dbPath;

    protected function setUp(): void
    {
        parent::setUp();

        if (!extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('pdo_sqlite extension is not loaded');
        }

        $this->dbPath = $this->createTempDir() . '/test.sqlite';
        $pdo = new PDO('sqlite:' . $this->dbPath);
        $pdo->exec('CREATE TABLE articles (id INTEGER PRIMARY KEY, cdate TEXT)');
        $pdo->exec("INSERT INTO articles VALUES (1, '2024-01-01 12:00:00'), (2, '2024-02-03 15:30:00'), (3, '2024-03-04 00:00:00')");
    }

    private function connector(): Connector
    {
        return ConnectionFactory::connect(DatabaseSettings::fromArray([
            'driver' => 'sqlite',
            'hostname' => $this->dbPath,
        ]));
    }

    private function section(array $raw = []): Section
    {
        $config = [
            'source' => 'sql',
            'url' => ['location' => 'articles/%s/'],
            'sql' => [
                'count_request' => 'SELECT COUNT(id) AS cnt FROM articles',
                'count_value' => 'cnt',
                'data_request' => 'SELECT id, cdate FROM articles ORDER BY id',
                'data_id' => 'id',
                'data_lastmod' => 'cdate',
            ],
        ];
        foreach ($raw as $key => $value) {
            if (str_starts_with((string)$key, 'sql_')) {
                $config['sql'][substr((string)$key, 4)] = $value;
            } elseif ($key === 'url_location') {
                $config['url']['location'] = $value;
            } else {
                $config[$key] = $value;
            }
        }

        return Section::fromArray('articles', $config);
    }

    public function testYieldsUrlsInChunks(): void
    {
        $provider = new SqlProvider($this->connector(), $this->section(), 2, 0);

        $urls = iterator_to_array($provider->yieldUrls());

        self::assertSame([
            ['articles/1/', '2024-01-01 12:00:00', '1', null, null],
            ['articles/2/', '2024-02-03 15:30:00', '2', null, null],
            ['articles/3/', '2024-03-04 00:00:00', '3', null, null],
        ], $urls);
    }

    public function testTrailingSemicolonIsNormalized(): void
    {
        $provider = new SqlProvider(
            $this->connector(),
            $this->section([
                'sql_count_request' => 'SELECT COUNT(id) AS cnt FROM articles;',
                'sql_data_request' => 'SELECT id, cdate FROM articles ORDER BY id;',
            ]),
            10,
            0
        );

        self::assertCount(3, iterator_to_array($provider->yieldUrls()));
    }

    public function testNowLastmodYieldsNull(): void
    {
        $provider = new SqlProvider(
            $this->connector(),
            $this->section(['sql_data_lastmod' => 'NOW()']),
            10,
            0
        );

        $urls = iterator_to_array($provider->yieldUrls());

        self::assertSame([
            ['articles/1/', null, '1', null, null],
            ['articles/2/', null, '2', null, null],
            ['articles/3/', null, '3', null, null],
        ], $urls);
    }

    public function testMissingOrderByThrows(): void
    {
        $provider = new SqlProvider(
            $this->connector(),
            $this->section(['sql_data_request' => 'SELECT id, cdate FROM articles']),
            10,
            0
        );

        $this->expectException(ConfigException::class);
        iterator_to_array($provider->yieldUrls());
    }

    public function testLimitInRequestThrows(): void
    {
        $provider = new SqlProvider(
            $this->connector(),
            $this->section(['sql_data_request' => 'SELECT id, cdate FROM articles ORDER BY id LIMIT 5']),
            10,
            0
        );

        $this->expectException(ConfigException::class);
        iterator_to_array($provider->yieldUrls());
    }

    public function testMissingLastmodColumnThrows(): void
    {
        $provider = new SqlProvider(
            $this->connector(),
            $this->section(['sql_data_lastmod' => 'missing_column']),
            10,
            0
        );

        $this->expectException(SitemapGeneratorException::class);
        iterator_to_array($provider->yieldUrls());
    }

    public function testZeroLimitThrows(): void
    {
        $this->expectException(SitemapGeneratorException::class);
        new SqlProvider($this->connector(), $this->section(), 0, 0);
    }

    public function testEmptyTableYieldsNothing(): void
    {
        $pdo = new PDO('sqlite:' . $this->dbPath);
        $pdo->exec('DELETE FROM articles');

        $provider = new SqlProvider($this->connector(), $this->section(), 10, 0);

        self::assertSame([], iterator_to_array($provider->yieldUrls()));
    }

    public function testOffsetAndLimitSelectSlice(): void
    {
        $provider = new SqlProvider($this->connector(), $this->section(), 10, 0, null, 1, 1);

        $urls = iterator_to_array($provider->yieldUrls());

        self::assertSame([['articles/2/', '2024-02-03 15:30:00', '2', null, null]], $urls);
    }

    public function testOffsetWithoutLimit(): void
    {
        $provider = new SqlProvider($this->connector(), $this->section(), 10, 0, null, 1, 0);

        $urls = iterator_to_array($provider->yieldUrls());

        self::assertSame([
            ['articles/2/', '2024-02-03 15:30:00', '2', null, null],
            ['articles/3/', '2024-03-04 00:00:00', '3', null, null],
        ], $urls);
    }

    public function testOffsetBeyondCountYieldsNothing(): void
    {
        $provider = new SqlProvider($this->connector(), $this->section(), 10, 0, null, 100, 10);

        self::assertSame([], iterator_to_array($provider->yieldUrls()));
    }

    public function testLimitSmallerThanFileLimitIsRespected(): void
    {
        // limit=1, при этом limitUrls=10: SQL-выборка не должна вернуть лишние строки
        $provider = new SqlProvider($this->connector(), $this->section(), 10, 0, null, 0, 1);

        $urls = iterator_to_array($provider->yieldUrls());

        self::assertSame([['articles/1/', '2024-01-01 12:00:00', '1', null, null]], $urls);
    }

    public function testOffsetAndLimitAcrossChunks(): void
    {
        $provider = new SqlProvider($this->connector(), $this->section(), 1, 0, null, 1, 2);

        $urls = iterator_to_array($provider->yieldUrls());

        self::assertSame([
            ['articles/2/', '2024-02-03 15:30:00', '2', null, null],
            ['articles/3/', '2024-03-04 00:00:00', '3', null, null],
        ], $urls);
    }

    public function testStreamModeDoesNotRunCountQuery(): void
    {
        $section = Section::fromArray('articles', [
            'source' => 'sql',
            'url' => ['location' => 'articles/%s/'],
            'sql' => [
                'count_request' => 'SELECT * FROM nonexistent_table',
                'count_value' => 'cnt',
                'data_request' => 'SELECT id, cdate FROM articles ORDER BY id',
                'data_id' => 'id',
                'data_lastmod' => 'cdate',
            ],
        ]);

        $provider = new SqlProvider($this->connector(), $section, 10, 0, null, 0, 0, SqlProvider::FETCH_MODE_STREAM);
        $urls = iterator_to_array($provider->yieldUrls());

        self::assertCount(3, $urls);
    }

    public function testStreamModeWorksWithoutCountOptions(): void
    {
        $section = Section::fromArray('articles', [
            'source' => 'sql',
            'url' => ['location' => 'articles/%s/'],
            'sql' => [
                'data_request' => 'SELECT id, cdate FROM articles ORDER BY id',
                'data_id' => 'id',
                'data_lastmod' => 'cdate',
            ],
        ]);

        $provider = new SqlProvider($this->connector(), $section, 10, 0);
        $urls = iterator_to_array($provider->yieldUrls());

        self::assertCount(3, $urls);
    }

    public function testChunksModeStillWorks(): void
    {
        $provider = new SqlProvider(
            $this->connector(),
            $this->section(),
            2,
            0,
            null,
            0,
            0,
            SqlProvider::FETCH_MODE_CHUNKS
        );

        $urls = iterator_to_array($provider->yieldUrls());

        self::assertSame([
            ['articles/1/', '2024-01-01 12:00:00', '1', null, null],
            ['articles/2/', '2024-02-03 15:30:00', '2', null, null],
            ['articles/3/', '2024-03-04 00:00:00', '3', null, null],
        ], $urls);
    }

    public function testChunksModeOffsetAndLimit(): void
    {
        $provider = new SqlProvider(
            $this->connector(),
            $this->section(),
            2,
            0,
            null,
            1,
            1,
            SqlProvider::FETCH_MODE_CHUNKS
        );

        $urls = iterator_to_array($provider->yieldUrls());

        self::assertSame([['articles/2/', '2024-02-03 15:30:00', '2', null, null]], $urls);
    }

    public function testChunksModeMissingCountOptionsThrows(): void
    {
        $section = Section::fromArray('articles', [
            'source' => 'sql',
            'url' => ['location' => 'articles/%s/'],
            'sql' => [
                'data_request' => 'SELECT id, cdate FROM articles ORDER BY id',
                'data_id' => 'id',
                'data_lastmod' => 'cdate',
            ],
        ]);

        $provider = new SqlProvider(
            $this->connector(),
            $section,
            10,
            0,
            null,
            0,
            0,
            SqlProvider::FETCH_MODE_CHUNKS
        );

        $this->expectException(SitemapGeneratorException::class);
        $this->expectExceptionMessage("missing required option 'sql.count_request'");
        iterator_to_array($provider->yieldUrls());
    }
}
