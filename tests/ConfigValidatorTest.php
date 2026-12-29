<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Config\ConfigLoader;
use Arris\SitemapGenerator\Config\ConfigValidator;
use Arris\SitemapGenerator\Config\GlobalSettings;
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
                    'file' => ['path' => 'pages.txt'],
                    'url' => ['location' => 'pages/%s/'],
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

        $sql = [
            'data_request' => 'SELECT id, cdate FROM articles ORDER BY id',
            'data_id' => 'id',
            'data_lastmod' => 'cdate',
        ];
        $url = ['location' => 'articles/%s/'];
        $top = ['source' => 'sql'];
        foreach ($section as $key => $value) {
            $key = (string)$key;
            if (str_starts_with($key, 'sql_')) {
                $sql[substr($key, 4)] = $value;
            } elseif (str_starts_with($key, 'url_')) {
                $url[substr($key, 4)] = $value;
            } else {
                $top[$key] = $value;
            }
        }

        return $this->baseConfig([], [
            'database' => $database,
            'sections' => ['articles' => array_replace($top, ['sql' => $sql, 'url' => $url])],
        ]);
    }

    private function csvConfig(array $section = []): array
    {
        $config = $this->baseConfig();
        $csv = [
            'path' => 'products.csv',
            'data_id' => 'slug',
        ];
        $url = ['location' => 'products/%s/'];
        $top = ['source' => 'csv'];
        foreach ($section as $key => $value) {
            $key = (string)$key;
            if (str_starts_with($key, 'csv_data_')) {
                $csv['data_' . substr($key, 9)] = $value;
            } elseif ($key === 'csv_delimiter') {
                $csv['delimiter'] = $value;
            } elseif ($key === 'csv_enclosure') {
                $csv['enclosure'] = $value;
            } elseif (str_starts_with($key, 'url_')) {
                $url[substr($key, 4)] = $value;
            } else {
                $top[$key] = $value;
            }
        }
        $config['sections'] = [
            'products' => array_replace($top, ['csv' => $csv, 'url' => $url]),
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

        self::assertTrue($config->global->output->singleFile);
        self::assertFalse($config->global->output->gzip);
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
        self::assertSame('-', $global->output->filenameSeparator);
        self::assertTrue($global->output->gzip);
        self::assertSame('iso8601', $global->output->dateFormat);
        self::assertSame(50000, $global->limits->urlsPerFile);
        self::assertSame(52428800, $global->limits->bytesPerFile);
        self::assertSame(0, $global->sleep->betweenSections);
        self::assertSame(0, $global->sleep->betweenChunks);
        self::assertSame(0, $global->suffixWidth);
        self::assertSame(0, $global->offset);
        self::assertSame(0, $global->limit);
        self::assertSame(1, $global->startingSuffix);
        self::assertSame(0, $global->refreshInterval);
        self::assertFalse($global->rootPage->enabled);
        self::assertSame('root', $global->rootPage->filePrefix);
    }

    public function testNewOptionsAreParsed(): void
    {
        $dir = $this->createTempDir();
        $config = $this->baseConfig(
            ['suffix_width' => '3', 'starting_suffix' => '0', 'filename_mask' => 'p-%s', 'refresh_interval' => '24h'],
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
        self::assertSame('_', $global->output->filenameSeparator);
        self::assertFalse($global->output->gzip);
        self::assertSame('Y-m-d H:i', $global->output->dateFormat);
        self::assertSame(1000, $global->limits->urlsPerFile);
        self::assertSame(2 * 1024 * 1024, $global->limits->bytesPerFile);
        self::assertSame(100, $global->sleep->betweenSections);
        self::assertSame(200, $global->sleep->betweenChunks);
        self::assertSame(5, $global->offset);
        self::assertSame(500, $global->limit);
        self::assertSame(2, $global->suffixWidth);
        self::assertSame(600, $global->refreshInterval);
        self::assertTrue($global->rootPage->enabled);
        self::assertSame('main', $global->rootPage->filePrefix);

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
        self::assertFalse($loaded->global->output->gzip);
        self::assertNotEmpty($loaded->validationWarnings);
        self::assertStringContainsString('output.use_gzip', $loaded->validationWarnings[0]);

        $config['output']['gzip'] = true;
        file_put_contents($configPath, Yaml::dump($config, 10));
        $loaded = ConfigLoader::load($configPath);
        self::assertTrue($loaded->global->output->gzip);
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
            'url' => ['location' => 'broken/%s/'],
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
                    unset($c['sections']['pages']['url']['location']);
                    return $c;
                },
                "missing 'url.location'",
            ],
            'url_location without placeholder' => [
                static function (array $c): array {
                    $c['sections']['pages']['url']['location'] = 'pages/';
                    return $c;
                },
                "must contain '%s' placeholder",
            ],
            'bad priority' => [
                static function (array $c): array {
                    $c['sections']['pages']['url']['priority'] = '1.5';
                    return $c;
                },
                "'url.priority' must be in range 0..1",
            ],
            'bad changefreq' => [
                static function (array $c): array {
                    $c['sections']['pages']['url']['changefreq'] = 'sometimes';
                    return $c;
                },
                "invalid 'url.changefreq'",
            ],
            'file without filename' => [
                static function (array $c): array {
                    unset($c['sections']['pages']['file']['path']);
                    return $c;
                },
                "missing 'file.path'",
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
                        'url' => ['location' => 'pages/%s/'],
                        'sql' => [
                            'fetch_mode' => 'chunks',
                            'count_request' => 'SELECT COUNT(*) AS cnt FROM t',
                            'count_value' => 'cnt',
                            'data_request' => 'SELECT id FROM t',
                            'data_id' => 'id',
                            'data_lastmod' => 'NOW()',
                        ],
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
                        'url' => ['location' => 'pages/%s/'],
                        'sql' => [
                            'data_request' => 'SELECT id FROM t ORDER BY id LIMIT 10',
                            'data_id' => 'id',
                            'data_lastmod' => 'NOW()',
                        ],
                    ];
                    return $c;
                },
                'must not contain LIMIT',
            ],
            'sql without database' => [
                static function (array $c): array {
                    $c['sections']['pages'] = [
                        'source' => 'sql',
                        'url' => ['location' => 'pages/%s/'],
                        'sql' => [
                            'data_request' => 'SELECT id FROM t ORDER BY id',
                            'data_id' => 'id',
                            'data_lastmod' => 'NOW()',
                        ],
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
        $this->expectExceptionMessage("missing 'sql.count_request'");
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
        $this->expectExceptionMessage("missing 'sql.count_request'");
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
            self::assertStringContainsString("missing 'sql.count_request'", $e->getMessage());
        }

        $overrideStream = $this->sqlSectionConfig('sqlite', ['sql_fetch_mode' => 'chunks'], ['sql_fetch_mode' => 'stream']);
        (new ConfigValidator())->validate($overrideStream);

        $overrideChunks = $this->sqlSectionConfig('sqlite', ['sql_fetch_mode' => 'stream'], ['sql_fetch_mode' => 'chunks']);
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage("missing 'sql.count_request'");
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
            'missing path' => [
                static function (array $c): array {
                    unset($c['sections']['products']['csv']['path']);
                    return $c;
                },
                "missing 'csv.path'",
            ],
            'missing id column' => [
                static function (array $c): array {
                    unset($c['sections']['products']['csv']['data_id']);
                    return $c;
                },
                "missing 'csv.data_id'",
            ],
            'non-string column' => [
                static function (array $c): array {
                    $c['sections']['products']['csv']['data_priority'] = 0.5;
                    return $c;
                },
                "must be a column name",
            ],
            'delimeter nested typo' => [
                static function (array $c): array {
                    $c['sections']['products']['csv']['delimeter'] = ';';
                    return $c;
                },
                "did you mean 'csv.delimiter'?",
            ],
            'delimeter flat legacy' => [
                static function (array $c): array {
                    $c['sections']['products']['csv_delimeter'] = ';';
                    return $c;
                },
                "option 'csv_delimeter' is not allowed",
            ],
            'multi-byte delimiter' => [
                static function (array $c): array {
                    $c['sections']['products']['csv']['delimiter'] = '||';
                    return $c;
                },
                "'csv.delimiter' must be a single byte",
            ],
            'empty enclosure' => [
                static function (array $c): array {
                    $c['sections']['products']['csv']['enclosure'] = '';
                    return $c;
                },
                "'csv.enclosure' must be a single byte",
            ],
            'same delimiter and enclosure' => [
                static function (array $c): array {
                    $c['sections']['products']['csv']['delimiter'] = '"';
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

        self::assertNull($section->url->priority);
        self::assertNull($section->url->changefreq);

        $yaml = Yaml::dump($this->baseConfig(), 10);
        file_put_contents($configPath, $yaml);
        $fileLoaded = ConfigLoader::load($configPath);
        self::assertSame(0.5, $fileLoaded->sections[0]->url->priority);
        self::assertSame('never', $fileLoaded->sections[0]->url->changefreq);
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

    public function testLegacyFlatSectionKeysAreRejectedWithHints(): void
    {
        $cases = [
            [$this->baseConfig(['url_location' => 'pages/%s/']), "use 'url.location'"],
            [$this->baseConfig(['sql_data_request' => 'SELECT 1']), "use 'sql.data_request'"],
            [$this->baseConfig(['filename' => 'pages.txt']), "use 'file.path'"],
            [$this->csvConfig(['filename' => 'products.csv']), "use 'csv.path'"],
            [$this->baseConfig(['sleep_between_chunks' => 10]), "use 'sleep.between_chunks'"],
            [$this->baseConfig(['offset' => 5]), "use 'sql.offset'"],
        ];

        foreach ($cases as [$config, $expected]) {
            try {
                (new ConfigValidator())->validate($config);
                self::fail("Expected ConfigException containing {$expected}");
            } catch (ConfigException $e) {
                self::assertStringContainsString($expected, $e->getMessage());
            }
        }
    }

    public function testUnknownKeysProduceWarningsAndAreIgnored(): void
    {
        $config = $this->baseConfig();
        $config['sections']['pages']['foo'] = 'bar';
        $config['sections']['pages']['url']['baz'] = 1;

        $validator = new ConfigValidator();
        $validator->validate($config);
        $warnings = $validator->getWarnings();

        self::assertTrue(array_filter($warnings, static fn(string $w): bool => str_contains($w, "unknown option 'foo'")) !== []);
        self::assertTrue(array_filter($warnings, static fn(string $w): bool => str_contains($w, "unknown option 'url.baz'")) !== []);
    }

    public function testLegacySitehrefAliasIsRejected(): void
    {
        $config = $this->baseConfig(['sitehref' => 'http://other.test/']);

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage("Section 'pages': option 'sitehref' is not allowed, use 'site_href'");
        (new ConfigValidator())->validate($config);
    }

    public function testUnknownKeysInGlobalBlocksProduceWarnings(): void
    {
        $config = $this->baseConfig([], [
            'global' => ['unknown_global' => 1],
            'output' => ['unknown_output' => 1],
            'limits' => ['urls_per_file' => 50000, 'unknown_limits' => 1],
            'sleep' => ['between_sections' => 0, 'unknown_sleep' => 1],
            'database' => ['driver' => 'sqlite', 'hostname' => '/tmp/test.sqlite', 'unknown_db' => 1],
            'root_page' => ['enabled' => false, 'unknown_root' => 1],
        ]);

        $validator = new ConfigValidator();
        $validator->validate($config);
        $warnings = implode("\n", $validator->getWarnings());

        foreach ([
            "Option 'global.unknown_global' is unknown",
            "Option 'output.unknown_output' is unknown",
            "Option 'limits.unknown_limits' is unknown",
            "Option 'sleep.unknown_sleep' is unknown",
            "Option 'database.unknown_db' is unknown",
            "Option 'root_page.unknown_root' is unknown",
        ] as $expected) {
            self::assertStringContainsString($expected, $warnings);
        }
    }

    public function testLegacyGlobalKeysAreRejectedWithHints(): void
    {
        $cases = [
            ['sitehref', 'href'],
            ['sitemaps_storage', 'output.directory'],
            ['limit_urls', 'limits.urls_per_file'],
            ['use_gzip', 'output.gzip'],
            ['include_root_page', 'root_page.enabled / root_page.file_prefix'],
            ['sleep_between_chunks', 'sleep.between_chunks'],
        ];

        foreach ($cases as [$key, $hint]) {
            $config = $this->baseConfig([], ['global' => [$key => 'x']]);
            try {
                (new ConfigValidator())->validate($config);
                self::fail("Expected ConfigException for global.{$key}");
            } catch (ConfigException $e) {
                self::assertStringContainsString("Option '{$key}' is not allowed, use '{$hint}'", $e->getMessage());
            }
        }

        foreach (['db_section_suffix', 'locale'] as $key) {
            $config = $this->baseConfig([], ['global' => [$key => 'x']]);
            try {
                (new ConfigValidator())->validate($config);
                self::fail("Expected ConfigException for global.{$key}");
            } catch (ConfigException $e) {
                self::assertStringContainsString("Option '{$key}' is no longer supported (removed)", $e->getMessage());
            }
        }
    }

    public function testTransactionalAcceptsBoolAndStringFormsAndRejectsOthers(): void
    {
        $cases = [
            [false, 'none'],
            [true, 'full'],
            ['none', 'none'],
            ['partial', 'partial'],
            ['full', 'full'],
        ];

        foreach ($cases as [$input, $expected]) {
            $raw = $this->baseConfig([], ['global' => ['transactional' => $input]]);
            (new ConfigValidator())->validate($raw);
            $global = GlobalSettings::fromArray($raw, '/tmp/config.yaml');
            self::assertSame($expected, $global->transactional);
        }

        foreach (['strict', 'partial ', 1, null, ['full']] as $invalid) {
            $raw = $this->baseConfig([], ['global' => ['transactional' => $invalid]]);
            try {
                (new ConfigValidator())->validate($raw);
                self::fail('Expected ConfigException for invalid transactional value');
            } catch (ConfigException $e) {
                self::assertStringContainsString('global.transactional', $e->getMessage());
            }
        }
    }

    public function testTransactionalWarnsWhenSingleFileIsEnabled(): void
    {
        $raw = $this->baseConfig([], [
            'global' => ['transactional' => true],
            'output' => ['gzip' => false, 'single_file' => true],
        ]);

        $validator = new ConfigValidator();
        $validator->validate($raw);
        self::assertStringContainsString(
            "Option 'global.transactional' is ignored when 'output.single_file' is true",
            implode("\n", $validator->getWarnings())
        );
    }
}
