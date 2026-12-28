<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Config\ConfigLoader;
use Arris\SitemapGenerator\Config\ConfigValidator;
use Arris\SitemapGenerator\Exception\ConfigException;
use PHPUnit\Framework\Attributes\DataProvider;

final class ConfigValidatorTest extends TestCase
{
    private function baseConfig(array $section = [], array $extra = []): array
    {
        return array_replace_recursive([
            'global_settings' => [
                'sitehref' => 'http://example.test/',
                'sitemaps_href' => 'http://example.test/sitemaps/',
                'sitemaps_storage' => '/tmp/sitemaps/',
                'sitemaps_mainindex' => '$sitemap.xml',
            ],
            'sections' => [
                'pages' => array_replace([
                    'source' => 'file',
                    'filename' => 'pages.txt',
                    'url_location' => 'pages/%s/',
                ], $section),
            ],
        ], $extra);
    }

    public function testExampleConfigIsValid(): void
    {
        $config = ConfigLoader::load(dirname(__DIR__) . '/docs/example/config.sitemap+db.yaml.example');

        self::assertCount(3, $config->sections);
        self::assertNotNull($config->database);
    }

    public function testMinimalConfigIsValid(): void
    {
        (new ConfigValidator())->validate($this->baseConfig());
        $this->addToAssertionCount(1);
    }

    public function testNewOptionsAreOptionalAndParsed(): void
    {
        $dir = $this->createTempDir();
        $config = $this->baseConfig(['offset' => '10', 'limit' => '100', 'leading_zero' => '3', 'starting_suffix' => '0', 'filename_mask' => 'p-%s', 'refresh_interval' => '24h'], [
            'global_settings' => [
                'state_file' => '$/state.json',
                'offset' => 5,
                'limit' => 500,
                'leading_zero' => 2,
                'starting_suffix' => 1,
                'refresh_interval' => '10m',
            ],
        ]);
        $configPath = $dir . '/config.yaml';
        file_put_contents($configPath, \Symfony\Component\Yaml\Yaml::dump($config, 10));
        $loaded = ConfigLoader::load($configPath);
        $section = $loaded->sections[0];

        self::assertSame($dir . '/state.json', $loaded->global->stateFile);
        self::assertSame(5, $loaded->global->offset);
        self::assertSame(500, $loaded->global->limit);
        self::assertSame(2, $loaded->global->leadingZero);
        self::assertSame(600, $loaded->global->refreshInterval);
        self::assertSame(10, $section->offset);
        self::assertSame(100, $section->limit);
        self::assertSame(3, $section->leadingZero);
        self::assertSame(0, $section->startingSuffix);
        self::assertSame('p-%s', $section->filenameMask);
        self::assertSame(86400, $section->refreshInterval);
    }

    public function testDefaultStateFileIsConfigNamePlusStateJson(): void
    {
        $dir = $this->createTempDir();
        $configPath = $dir . '/my.yaml';
        file_put_contents($configPath, \Symfony\Component\Yaml\Yaml::dump($this->baseConfig(), 10));

        $loaded = ConfigLoader::load($configPath);

        self::assertSame($configPath . '.state.json', $loaded->global->stateFile);
        self::assertSame(0, $loaded->global->limit);
        self::assertSame(0, $loaded->global->offset);
        self::assertSame(0, $loaded->global->leadingZero);
        self::assertSame(1, $loaded->global->startingSuffix);
        self::assertSame(0, $loaded->global->refreshInterval);
    }

    public function testDisabledBrokenSectionIsIgnored(): void
    {
        $config = $this->baseConfig();
        $config['sections']['broken'] = [
            'enabled' => 0,
            'source' => 'sql',
            'url_location' => 'broken/',
        ];

        (new ConfigValidator())->validate($config);
        $this->addToAssertionCount(1);
    }

    #[DataProvider('invalidConfigProvider')]
    public function testInvalidConfigIsRejected(callable $mutator, string $expectedMessage): void
    {
        $config = $mutator($this->baseConfig());

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage($expectedMessage);
        (new ConfigValidator())->validate($config);
    }

    public static function invalidConfigProvider(): array
    {
        return [
            'missing global' => [
                static fn(array $c): array => array_diff_key($c, ['global_settings' => true]),
                "Missing required section 'global_settings'",
            ],
            'missing sitehref' => [
                static function (array $c): array {
                    unset($c['global_settings']['sitehref']);
                    return $c;
                },
                "Missing required option 'sitehref'",
            ],
            'limit_urls zero' => [
                static function (array $c): array {
                    $c['global_settings']['limit_urls'] = 0;
                    return $c;
                },
                "'limit_urls' must be in range",
            ],
            'limit_urls too big' => [
                static function (array $c): array {
                    $c['global_settings']['limit_urls'] = 50001;
                    return $c;
                },
                "'limit_urls' must be in range",
            ],
            'limit_bytes too big' => [
                static function (array $c): array {
                    $c['global_settings']['limit_bytes'] = 100000000;
                    return $c;
                },
                "'limit_bytes' must be in range",
            ],
            'negative sleep' => [
                static function (array $c): array {
                    $c['global_settings']['sleep_between_chunks'] = -1;
                    return $c;
                },
                "'sleep_between_chunks' must be >= 0",
            ],
            'invalid source' => [
                static function (array $c): array {
                    $c['sections']['pages']['source'] = 'api';
                    return $c;
                },
                "invalid or missing 'source'",
            ],
            'missing url_location' => [
                static function (array $c): array {
                    unset($c['sections']['pages']['url_location']);
                    return $c;
                },
                "missing 'url_location'",
            ],
            'url_location without placeholder' => [
                static function (array $c): array {
                    $c['sections']['pages']['url_location'] = 'pages/';
                    return $c;
                },
                "must contain '%s' placeholder",
            ],
            'bad priority' => [
                static function (array $c): array {
                    $c['sections']['pages']['url_priority'] = '1.5';
                    return $c;
                },
                "'url_priority' must be in range 0..1",
            ],
            'bad changefreq' => [
                static function (array $c): array {
                    $c['sections']['pages']['url_changefreq'] = 'sometimes';
                    return $c;
                },
                "invalid 'url_changefreq'",
            ],
            'file without filename' => [
                static function (array $c): array {
                    unset($c['sections']['pages']['filename']);
                    return $c;
                },
                "missing 'filename'",
            ],
            'sql without order by' => [
                static function (array $c): array {
                    $c['sections']['pages'] = [
                        'source' => 'sql',
                        'sql_count_request' => 'SELECT COUNT(*) AS cnt FROM t',
                        'sql_count_value' => 'cnt',
                        'sql_data_request' => 'SELECT id FROM t',
                        'sql_data_id' => 'id',
                        'sql_data_lastmod' => 'NOW()',
                        'url_location' => 'pages/%s/',
                    ];
                    $c['database'] = [
                        'driver' => 'sqlite',
                        'hostname' => '/tmp/test.sqlite',
                    ];
                    return $c;
                },
                'must contain an ORDER BY clause',
            ],
            'sql with limit' => [
                static function (array $c): array {
                    $c['sections']['pages'] = [
                        'source' => 'sql',
                        'sql_count_request' => 'SELECT COUNT(*) AS cnt FROM t',
                        'sql_count_value' => 'cnt',
                        'sql_data_request' => 'SELECT id FROM t ORDER BY id LIMIT 10',
                        'sql_data_id' => 'id',
                        'sql_data_lastmod' => 'NOW()',
                        'url_location' => 'pages/%s/',
                    ];
                    $c['database'] = [
                        'driver' => 'sqlite',
                        'hostname' => '/tmp/test.sqlite',
                    ];
                    return $c;
                },
                'must not contain LIMIT',
            ],
            'sql without database' => [
                static function (array $c): array {
                    $c['sections']['pages'] = [
                        'source' => 'sql',
                        'sql_count_request' => 'SELECT COUNT(*) AS cnt FROM t',
                        'sql_count_value' => 'cnt',
                        'sql_data_request' => 'SELECT id FROM t ORDER BY id',
                        'sql_data_id' => 'id',
                        'sql_data_lastmod' => 'NOW()',
                        'url_location' => 'pages/%s/',
                    ];
                    return $c;
                },
                "has enabled SQL sections but 'database' section is missing",
            ],
            'unknown database driver' => [
                static function (array $c): array {
                    $c['database'] = [
                        'driver' => 'oracle',
                        'hostname' => 'localhost',
                        'database' => 'db',
                        'username' => 'user',
                    ];
                    return $c;
                },
                "Unsupported database driver 'oracle'",
            ],
            'invalid refresh interval' => [
                static function (array $c): array {
                    $c['sections']['pages']['refresh_interval'] = '24x';
                    return $c;
                },
                'must be a non-negative duration',
            ],
            'negative global offset' => [
                static function (array $c): array {
                    $c['global_settings']['offset'] = -1;
                    return $c;
                },
                "Option 'global_settings.offset' must be >= 0",
            ],
            'limit too big for leading zero' => [
                static function (array $c): array {
                    $c['sections']['pages']['leading_zero'] = 11;
                    return $c;
                },
                "Option 'Section 'pages'.leading_zero' must be in range 0..10",
            ],
            'mask without placeholder' => [
                static function (array $c): array {
                    $c['sections']['pages']['filename_mask'] = 'pages';
                    return $c;
                },
                "must contain exactly one '%s' placeholder",
            ],
            'mask with extension' => [
                static function (array $c): array {
                    $c['sections']['pages']['filename_mask'] = 'pages-%s.xml';
                    return $c;
                },
                'must not include an extension',
            ],
            'mask with path separator' => [
                static function (array $c): array {
                    $c['sections']['pages']['filename_mask'] = 'sub/pages-%s';
                    return $c;
                },
                'must not contain path separators',
            ],
        ];
    }

    public function testSqlStreamModeAllowsMissingCountOptions(): void
    {
        $config = $this->baseConfig([], [
            'database' => [
                'driver' => 'sqlite',
                'hostname' => '/tmp/test.sqlite',
            ],
        ]);
        $config['sections'] = [
            'articles' => [
                'source' => 'sql',
                'sql_data_request' => 'SELECT id, cdate FROM articles ORDER BY id',
                'sql_data_id' => 'id',
                'sql_data_lastmod' => 'cdate',
                'url_location' => 'articles/%s/',
            ],
        ];

        (new ConfigValidator())->validate($config);
        $this->addToAssertionCount(1);
    }

    public function testSqlChunksModeRequiresCountOptions(): void
    {
        $config = $this->baseConfig([], [
            'database' => [
                'driver' => 'sqlite',
                'hostname' => '/tmp/test.sqlite',
            ],
        ]);
        $config['sections'] = [
            'articles' => [
                'source' => 'sql',
                'sql_fetch_mode' => 'chunks',
                'sql_data_request' => 'SELECT id, cdate FROM articles ORDER BY id',
                'sql_data_id' => 'id',
                'sql_data_lastmod' => 'cdate',
                'url_location' => 'articles/%s/',
            ],
        ];

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage("missing 'sql_count_request'");
        (new ConfigValidator())->validate($config);
    }

    public function testSqlChunksModeWithCountOptionsIsValid(): void
    {
        $config = $this->baseConfig([], [
            'database' => [
                'driver' => 'sqlite',
                'hostname' => '/tmp/test.sqlite',
            ],
        ]);
        $config['sections'] = [
            'articles' => [
                'source' => 'sql',
                'sql_fetch_mode' => 'chunks',
                'sql_count_request' => 'SELECT COUNT(*) AS cnt FROM articles',
                'sql_count_value' => 'cnt',
                'sql_data_request' => 'SELECT id, cdate FROM articles ORDER BY id',
                'sql_data_id' => 'id',
                'sql_data_lastmod' => 'cdate',
                'url_location' => 'articles/%s/',
            ],
        ];

        (new ConfigValidator())->validate($config);
        $this->addToAssertionCount(1);
    }

    public function testPgSqlAutoResolvesToChunksAndRequiresCountOptions(): void
    {
        $config = $this->baseConfig([], [
            'database' => [
                'driver' => 'pgsql',
                'hostname' => 'localhost',
                'database' => 'example',
                'username' => 'user',
            ],
        ]);
        $config['sections'] = [
            'articles' => [
                'source' => 'sql',
                'sql_data_request' => 'SELECT id, cdate FROM articles ORDER BY id',
                'sql_data_id' => 'id',
                'sql_data_lastmod' => 'cdate',
                'url_location' => 'articles/%s/',
            ],
        ];

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage("missing 'sql_count_request'");
        (new ConfigValidator())->validate($config);
    }

    public function testInvalidSqlFetchModeIsRejected(): void
    {
        $config = $this->baseConfig([], [
            'database' => [
                'driver' => 'sqlite',
                'hostname' => '/tmp/test.sqlite',
                'sql_fetch_mode' => 'magic',
            ],
        ]);

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage("Option 'database.sql_fetch_mode' must be one of: auto, stream, chunks");
        (new ConfigValidator())->validate($config);
    }

    public function testGlobalSqlFetchModeIsIgnored(): void
    {
        $config = $this->baseConfig([], [
            'global_settings' => ['sql_fetch_mode' => 'chunks'],
            'database' => [
                'driver' => 'sqlite',
                'hostname' => '/tmp/test.sqlite',
            ],
        ]);
        $config['sections'] = [
            'articles' => [
                'source' => 'sql',
                'sql_data_request' => 'SELECT id, cdate FROM articles ORDER BY id',
                'sql_data_id' => 'id',
                'sql_data_lastmod' => 'cdate',
                'url_location' => 'articles/%s/',
            ],
        ];

        // Глобальный sql_fetch_mode игнорируется: database.sql_fetch_mode = auto -> stream,
        // поэтому count-поля не обязательны (если бы применился global chunks, была бы ошибка)
        (new ConfigValidator())->validate($config);
        $this->addToAssertionCount(1);
    }

    public function testDatabaseChunksModeRequiresCountAndSectionCanOverride(): void
    {
        $config = $this->baseConfig([], [
            'database' => [
                'driver' => 'sqlite',
                'hostname' => '/tmp/test.sqlite',
                'sql_fetch_mode' => 'chunks',
            ],
        ]);
        $baseSection = [
            'source' => 'sql',
            'sql_data_request' => 'SELECT id, cdate FROM articles ORDER BY id',
            'sql_data_id' => 'id',
            'sql_data_lastmod' => 'cdate',
            'url_location' => 'articles/%s/',
        ];

        // database chunks + секция без override → count обязателен
        $config['sections'] = ['articles' => $baseSection];
        try {
            (new ConfigValidator())->validate($config);
            self::fail('Expected ConfigException for chunks without count');
        } catch (ConfigException $e) {
            self::assertStringContainsString("missing 'sql_count_request'", $e->getMessage());
        }

        // database chunks, но секция перекрыла на stream → count не нужен
        $config['sections'] = ['articles' => $baseSection + ['sql_fetch_mode' => 'stream']];
        (new ConfigValidator())->validate($config);

        // database stream, но секция перекрыла на chunks → count обязателен
        $config['database']['sql_fetch_mode'] = 'stream';
        $config['sections'] = ['articles' => $baseSection + ['sql_fetch_mode' => 'chunks']];
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage("missing 'sql_count_request'");
        (new ConfigValidator())->validate($config);
    }

    public function testDatabaseSqlFetchModeIsParsed(): void
    {
        $dir = $this->createTempDir();
        $config = $this->baseConfig([], [
            'database' => [
                'driver' => 'sqlite',
                'hostname' => '/tmp/test.sqlite',
                'sql_fetch_mode' => 'stream',
            ],
        ]);
        $configPath = $dir . '/config.yaml';
        file_put_contents($configPath, \Symfony\Component\Yaml\Yaml::dump($config, 10));

        $loaded = ConfigLoader::load($configPath);

        self::assertSame('stream', $loaded->database?->sqlFetchMode);
    }
}
