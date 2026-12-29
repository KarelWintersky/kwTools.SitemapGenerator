<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Config\ConfigLoader;
use Arris\SitemapGenerator\Config\ConfigValidator;
use Arris\SitemapGenerator\Exception\ConfigException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Yaml\Yaml;

final class ConfigValidatorTest extends TestCase
{
    private function baseConfig(array $section = [], array $extra = []): array
    {
        return array_replace_recursive([
            'global' => [
                'href' => 'http://example.test/',
            ],
            'output' => [
                'directory' => '/tmp/sitemaps/',
                'public_href' => 'http://example.test/sitemaps/',
                'index_file' => '$sitemap.xml',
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

    private function sqlSectionConfig(string $driver = 'sqlite', array $databaseExtra = [], array $section = []): array
    {
        $database = array_replace([
            'driver' => $driver,
            'hostname' => $driver === 'sqlite' ? '/tmp/test.sqlite' : 'localhost',
            'database' => 'example',
            'username' => 'user',
        ], $databaseExtra);

        $sqlSection = array_replace([
            'source' => 'sql',
            'sql_data_request' => 'SELECT id, cdate FROM articles ORDER BY id',
            'sql_data_id' => 'id',
            'sql_data_lastmod' => 'cdate',
            'url_location' => 'articles/%s/',
        ], $section);

        return $this->baseConfig([], [
            'database' => $database,
            'sections' => ['articles' => $sqlSection],
        ]);
    }

    private function csvConfig(array $section = []): array
    {
        $config = $this->baseConfig();
        $config['sections'] = [
            'products' => array_replace([
                'source' => 'csv',
                'filename' => 'products.csv',
                'csv_data_id' => 'slug',
                'url_location' => 'products/%s/',
            ], $section),
        ];

        return $config;
    }

    public function testExampleConfigIsValid(): void
    {
        $config = ConfigLoader::load(dirname(__DIR__) . '/docs/example/config.sitemap+db.yaml.example');

        self::assertCount(4, $config->sections);
        self::assertNotNull($config->database);
    }

    public function testSingleFileExampleConfigIsValid(): void
    {
        $config = ConfigLoader::load(dirname(__DIR__) . '/docs/example/config.single-file.yaml.example');

        self::assertTrue($config->global->outputSingleFile);
        self::assertFalse($config->global->outputGzip);
        self::assertCount(3, $config->sections);
        self::assertSame([], $config->validationWarnings);
    }

    public function testMinimalConfigIsValid(): void
    {
        (new ConfigValidator())->validate($this->baseConfig());
        $this->addToAssertionCount(1);
    }

    public function testDefaultsPreserveOldBehaviour(): void
    {
        $dir = $this->createTempDir();
        $configPath = $dir . '/my.yaml';
        file_put_contents($configPath, Yaml::dump($this->baseConfig(), 10));

        $loaded = ConfigLoader::load($configPath);
        $global = $loaded->global;

        self::assertSame('http://example.test/', $global->href);
        self::assertFalse($global->verbose);
        self::assertFalse($global->logging);
        self::assertSame('', $global->logFile);
        self::assertSame($configPath . '.state.json', $global->stateFile);
        self::assertFalse($global->stateFileExplicit);
        self::assertSame('-', $global->outputFilenameSeparator);
        self::assertTrue($global->outputGzip);
        self::assertSame('iso8601', $global->outputDateFormat);
        self::assertSame(50000, $global->urlsPerFile);
        self::assertSame(52428800, $global->bytesPerFile);
        self::assertSame(0, $global->sleepBetweenSections);
        self::assertSame(0, $global->sleepBetweenChunks);
        self::assertSame(0, $global->suffixWidth);
        self::assertSame(0, $global->offset);
        self::assertSame(0, $global->limit);
        self::assertSame(1, $global->startingSuffix);
        self::assertSame(0, $global->refreshInterval);
        self::assertFalse($global->rootPageEnabled);
        self::assertSame('root', $global->rootPageFilePrefix);
    }

    public function testNewOptionsAreParsed(): void
    {
        $dir = $this->createTempDir();
        $config = $this->baseConfig(
            ['offset' => '10', 'limit' => '100', 'suffix_width' => '3', 'starting_suffix' => '0', 'filename_mask' => 'p-%s', 'refresh_interval' => '24h'],
            [
                'global' => [
                    'state_file' => '$/state.json',
                    'verbose' => true,
                    'logging' => true,
                    'log_file' => '/tmp/sitemap.log',
                    'offset' => 5,
                    'limit' => 500,
                    'suffix_width' => 2,
                    'starting_suffix' => 1,
                    'refresh_interval' => '10m',
                ],
                'output' => [
                    'filename_separator' => '_',
                    'gzip' => false,
                    'date_format' => 'Y-m-d H:i',
                ],
                'limits' => [
                    'urls_per_file' => 1000,
                    'bytes_per_file' => '2m',
                ],
                'sleep' => [
                    'between_sections' => 100,
                    'between_chunks' => 200,
                ],
                'root_page' => [
                    'enabled' => true,
                    'file_prefix' => 'main',
                ],
            ]
        );
        $configPath = $dir . '/config.yaml';
        file_put_contents($configPath, Yaml::dump($config, 10));

        $loaded = ConfigLoader::load($configPath);
        $global = $loaded->global;
        $section = $loaded->sections[0];

        self::assertSame($dir . '/state.json', $global->stateFile);
        self::assertTrue($global->stateFileExplicit);
        self::assertTrue($global->verbose);
        self::assertTrue($global->logging);
        self::assertSame('/tmp/sitemap.log', $global->logFile);
        self::assertSame('_', $global->outputFilenameSeparator);
        self::assertFalse($global->outputGzip);
        self::assertSame('Y-m-d H:i', $global->outputDateFormat);
        self::assertSame(1000, $global->urlsPerFile);
        self::assertSame(2 * 1024 * 1024, $global->bytesPerFile);
        self::assertSame(100, $global->sleepBetweenSections);
        self::assertSame(200, $global->sleepBetweenChunks);
        self::assertSame(5, $global->offset);
        self::assertSame(500, $global->limit);
        self::assertSame(2, $global->suffixWidth);
        self::assertSame(600, $global->refreshInterval);
        self::assertTrue($global->rootPageEnabled);
        self::assertSame('main', $global->rootPageFilePrefix);

        self::assertSame(10, $section->offset);
        self::assertSame(100, $section->limit);
        self::assertSame(3, $section->suffixWidth);
        self::assertSame(0, $section->startingSuffix);
        self::assertSame('p-%s', $section->filenameMask);
        self::assertSame(86400, $section->refreshInterval);
    }

    public function testOutputUseGzipLegacyFallbackAndWarning(): void
    {
        $dir = $this->createTempDir();
        $config = $this->baseConfig([], [
            'output' => ['use_gzip' => false],
        ]);
        $configPath = $dir . '/config.yaml';
        file_put_contents($configPath, Yaml::dump($config, 10));

        $loaded = ConfigLoader::load($configPath);
        self::assertFalse($loaded->global->outputGzip);
        self::assertNotEmpty($loaded->validationWarnings);
        self::assertStringContainsString('output.use_gzip', $loaded->validationWarnings[0]);

        $config['output']['gzip'] = true;
        file_put_contents($configPath, Yaml::dump($config, 10));
        $loaded = ConfigLoader::load($configPath);
        self::assertTrue($loaded->global->outputGzip);
        self::assertNotEmpty($loaded->validationWarnings);
    }

    public function testLoggingRequiresLogFile(): void
    {
        $config = $this->baseConfig([], [
            'global' => ['logging' => true],
        ]);

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage("Option 'global.logging' requires a non-empty 'global.log_file'");
        (new ConfigValidator())->validate($config);
    }

    public function testOldGlobalSettingsSectionIsRejected(): void
    {
        $config = $this->baseConfig();
        $config['global_settings'] = ['sitehref' => 'http://example.test/'];
        unset($config['global']);

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage("Missing required section 'global'");
        (new ConfigValidator())->validate($config);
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
                static fn(array $c): array => array_diff_key($c, ['global' => true]),
                "Missing required section 'global'",
            ],
            'missing href' => [
                static function (array $c): array {
                    unset($c['global']['href']);
                    return $c;
                },
                "Missing required option 'href' in 'global'",
            ],
            'missing output' => [
                static fn(array $c): array => array_diff_key($c, ['output' => true]),
                "Missing required section 'output'",
            ],
            'missing output directory' => [
                static function (array $c): array {
                    unset($c['output']['directory']);
                    return $c;
                },
                "Missing required option 'directory' in 'output'",
            ],
            'invalid verbose bool' => [
                static function (array $c): array {
                    $c['global']['verbose'] = 'yes';
                    return $c;
                },
                "Option 'global.verbose' must be a boolean",
            ],
            'invalid output gzip bool' => [
                static function (array $c): array {
                    $c['output']['gzip'] = 'yes';
                    return $c;
                },
                "Option 'output.gzip' must be a boolean",
            ],
            'negative global offset' => [
                static function (array $c): array {
                    $c['global']['offset'] = -1;
                    return $c;
                },
                "Option 'global.offset' must be >= 0",
            ],
            'invalid global refresh interval' => [
                static function (array $c): array {
                    $c['global']['refresh_interval'] = '24x';
                    return $c;
                },
                'must be a non-negative duration',
            ],
            'limit too big for leading zero' => [
                static function (array $c): array {
                    $c['sections']['pages']['suffix_width'] = 11;
                    return $c;
                },
                "Option 'Section 'pages'.suffix_width' must be in range 0..10",
            ],
            'urls_per_file zero' => [
                static function (array $c): array {
                    $c['limits'] = ['urls_per_file' => 0];
                    return $c;
                },
                "Option 'limits.urls_per_file' must be in range",
            ],
            'urls_per_file too big' => [
                static function (array $c): array {
                    $c['limits'] = ['urls_per_file' => 50001];
                    return $c;
                },
                "Option 'limits.urls_per_file' must be in range",
            ],
            'bytes_per_file zero' => [
                static function (array $c): array {
                    $c['limits'] = ['bytes_per_file' => 0];
                    return $c;
                },
                "Option 'limits.bytes_per_file' must be in range",
            ],
            'bytes_per_file too big' => [
                static function (array $c): array {
                    $c['limits'] = ['bytes_per_file' => '100m'];
                    return $c;
                },
                "Option 'limits.bytes_per_file' must be in range",
            ],
            'bytes_per_file invalid' => [
                static function (array $c): array {
                    $c['limits'] = ['bytes_per_file' => 'abc'];
                    return $c;
                },
                "Option 'limits.bytes_per_file' must be a byte size",
            ],
            'negative sleep' => [
                static function (array $c): array {
                    $c['sleep']['between_chunks'] = -1;
                    return $c;
                },
                "Option 'sleep.between_chunks' must be >= 0",
            ],
            'invalid root_page enabled' => [
                static function (array $c): array {
                    $c['root_page'] = ['enabled' => 'yes'];
                    return $c;
                },
                "Option 'root_page.enabled' must be a boolean",
            ],
            'root_page prefix with separator' => [
                static function (array $c): array {
                    $c['root_page'] = ['file_prefix' => 'sub/root'];
                    return $c;
                },
                "Option 'root_page.file_prefix' must not contain path separators",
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
            'sql without order by' => [
                static function (array $c): array {
                    $c['database'] = ['driver' => 'sqlite', 'hostname' => '/tmp/test.sqlite'];
                    $c['sections']['pages'] = [
                        'source' => 'sql',
                        'sql_fetch_mode' => 'chunks',
                        'sql_count_request' => 'SELECT COUNT(*) AS cnt FROM t',
                        'sql_count_value' => 'cnt',
                        'sql_data_request' => 'SELECT id FROM t',
                        'sql_data_id' => 'id',
                        'sql_data_lastmod' => 'NOW()',
                        'url_location' => 'pages/%s/',
                    ];
                    return $c;
                },
                'must contain an ORDER BY clause',
            ],
            'sql with limit' => [
                static function (array $c): array {
                    $c['database'] = ['driver' => 'sqlite', 'hostname' => '/tmp/test.sqlite'];
                    $c['sections']['pages'] = [
                        'source' => 'sql',
                        'sql_data_request' => 'SELECT id FROM t ORDER BY id LIMIT 10',
                        'sql_data_id' => 'id',
                        'sql_data_lastmod' => 'NOW()',
                        'url_location' => 'pages/%s/',
                    ];
                    return $c;
                },
                'must not contain LIMIT',
            ],
            'sql without database' => [
                static function (array $c): array {
                    $c['sections']['pages'] = [
                        'source' => 'sql',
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
            'invalid database sql_fetch_mode' => [
                static function (array $c): array {
                    $c['database'] = [
                        'driver' => 'sqlite',
                        'hostname' => '/tmp/test.sqlite',
                        'sql_fetch_mode' => 'magic',
                    ];
                    return $c;
                },
                "Option 'database.sql_fetch_mode' must be one of: auto, stream, chunks",
            ],
        ];
    }

    public function testSqlStreamModeAllowsMissingCountOptions(): void
    {
        (new ConfigValidator())->validate($this->sqlSectionConfig());
        $this->addToAssertionCount(1);
    }

    public function testSqlStreamWithoutOrderByIsAllowedWithWarning(): void
    {
        $config = $this->sqlSectionConfig('sqlite', [], [
            'sql_data_request' => 'SELECT id, cdate FROM articles',
        ]);

        $validator = new ConfigValidator();
        $validator->validate($config);

        $warnings = $validator->getWarnings();
        self::assertNotEmpty($warnings);
        self::assertStringContainsString('ORDER BY', $warnings[0]);
    }

    public function testSqlChunksModeRequiresCountOptions(): void
    {
        $config = $this->sqlSectionConfig('sqlite', [], ['sql_fetch_mode' => 'chunks']);

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage("missing 'sql_count_request'");
        (new ConfigValidator())->validate($config);
    }

    public function testSqlChunksModeWithCountOptionsIsValid(): void
    {
        $config = $this->sqlSectionConfig('sqlite', [], [
            'sql_fetch_mode' => 'chunks',
            'sql_count_request' => 'SELECT COUNT(*) AS cnt FROM articles',
            'sql_count_value' => 'cnt',
        ]);

        (new ConfigValidator())->validate($config);
        $this->addToAssertionCount(1);
    }

    public function testPgSqlAutoResolvesToChunksAndRequiresCountOptions(): void
    {
        $config = $this->sqlSectionConfig('pgsql');

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage("missing 'sql_count_request'");
        (new ConfigValidator())->validate($config);
    }

    public function testGlobalSqlFetchModeIsIgnored(): void
    {
        $config = $this->sqlSectionConfig();
        $config['global']['sql_fetch_mode'] = 'chunks';

        // database.sql_fetch_mode = auto -> stream для sqlite, count не нужен
        (new ConfigValidator())->validate($config);
        $this->addToAssertionCount(1);
    }

    public function testDatabaseChunksModeRequiresCountAndSectionCanOverride(): void
    {
        $base = $this->sqlSectionConfig('sqlite', ['sql_fetch_mode' => 'chunks']);

        try {
            (new ConfigValidator())->validate($base);
            self::fail('Expected ConfigException for chunks without count');
        } catch (ConfigException $e) {
            self::assertStringContainsString("missing 'sql_count_request'", $e->getMessage());
        }

        $overrideStream = $this->sqlSectionConfig('sqlite', ['sql_fetch_mode' => 'chunks'], ['sql_fetch_mode' => 'stream']);
        (new ConfigValidator())->validate($overrideStream);

        $overrideChunks = $this->sqlSectionConfig('sqlite', ['sql_fetch_mode' => 'stream'], ['sql_fetch_mode' => 'chunks']);
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage("missing 'sql_count_request'");
        (new ConfigValidator())->validate($overrideChunks);
    }

    public function testDatabaseSqlFetchModeIsParsed(): void
    {
        $dir = $this->createTempDir();
        $config = $this->sqlSectionConfig('sqlite', ['sql_fetch_mode' => 'stream']);
        $configPath = $dir . '/config.yaml';
        file_put_contents($configPath, Yaml::dump($config, 10));

        $loaded = ConfigLoader::load($configPath);

        self::assertSame('stream', $loaded->database?->sqlFetchMode);
    }

    public function testCsvSectionIsValidWithOptionalColumnsAndDialect(): void
    {
        $config = $this->csvConfig([
            'csv_data_lastmod' => 'updated',
            'csv_data_changefreq' => 'freq',
            'csv_data_priority' => 'weight',
            'csv_delimiter' => ';',
            'csv_enclosure' => "'",
        ]);

        (new ConfigValidator())->validate($config);
        $this->addToAssertionCount(1);
    }

    #[DataProvider('invalidCsvConfigProvider')]
    public function testInvalidCsvConfigIsRejected(callable $mutator, string $expectedMessage): void
    {
        $config = $mutator($this->csvConfig());

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage($expectedMessage);
        (new ConfigValidator())->validate($config);
    }

    public static function invalidCsvConfigProvider(): array
    {
        return [
            'missing filename' => [
                static function (array $c): array {
                    unset($c['sections']['products']['filename']);
                    return $c;
                },
                "missing 'filename'",
            ],
            'missing id column' => [
                static function (array $c): array {
                    unset($c['sections']['products']['csv_data_id']);
                    return $c;
                },
                "missing 'csv_data_id'",
            ],
            'non-string column' => [
                static function (array $c): array {
                    $c['sections']['products']['csv_data_priority'] = 0.5;
                    return $c;
                },
                "must be a column name",
            ],
            'delimeter typo' => [
                static function (array $c): array {
                    $c['sections']['products']['csv_delimeter'] = ';';
                    return $c;
                },
                "unknown option 'csv_delimeter' (did you mean 'csv_delimiter'?)",
            ],
            'multi-byte delimiter' => [
                static function (array $c): array {
                    $c['sections']['products']['csv_delimiter'] = '||';
                    return $c;
                },
                "'csv_delimiter' must be a single byte",
            ],
            'empty enclosure' => [
                static function (array $c): array {
                    $c['sections']['products']['csv_enclosure'] = '';
                    return $c;
                },
                "'csv_enclosure' must be a single byte",
            ],
            'same delimiter and enclosure' => [
                static function (array $c): array {
                    $c['sections']['products']['csv_delimiter'] = '"';
                    return $c;
                },
                'CSV delimiter and enclosure must differ',
            ],
        ];
    }

    public function testCsvSectionAllowsOmittedPriorityAndChangefreq(): void
    {
        $dir = $this->createTempDir();
        $configPath = $dir . '/config.yaml';
        file_put_contents($configPath, Yaml::dump($this->csvConfig(), 10));

        $loaded = ConfigLoader::load($configPath);
        $section = $loaded->sections[0];

        self::assertNull($section->urlPriority);
        self::assertNull($section->urlChangefreq);

        $yaml = Yaml::dump($this->baseConfig(), 10);
        file_put_contents($configPath, $yaml);
        $fileLoaded = ConfigLoader::load($configPath);
        self::assertSame(0.5, $fileLoaded->sections[0]->urlPriority);
        self::assertSame('never', $fileLoaded->sections[0]->urlChangefreq);
    }

    public function testOldLeadingZeroIsRejectedWithRenameHint(): void
    {
        $config = $this->baseConfig([], ['global' => ['leading_zero' => 2]]);
        try {
            (new ConfigValidator())->validate($config);
            self::fail('Expected ConfigException for global.leading_zero');
        } catch (ConfigException $e) {
            self::assertStringContainsString("Option 'leading_zero' was renamed to 'suffix_width'", $e->getMessage());
        }

        $config = $this->baseConfig(['leading_zero' => 2]);
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage("Section 'pages': option 'leading_zero' was renamed to 'suffix_width'");
        (new ConfigValidator())->validate($config);
    }
}
