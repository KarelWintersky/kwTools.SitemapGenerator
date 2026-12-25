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

        self::assertCount(2, $config->sections);
        self::assertNotNull($config->database);
    }

    public function testMinimalConfigIsValid(): void
    {
        (new ConfigValidator())->validate($this->baseConfig());
        $this->addToAssertionCount(1);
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
        ];
    }
}
