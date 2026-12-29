<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests\Feature;

use Arris\SitemapGenerator\Config\ConfigLoader;
use Arris\SitemapGenerator\Config\ConfigValidator;
use Arris\SitemapGenerator\Exception\ConfigException;
use Arris\SitemapGenerator\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Yaml\Yaml;

final class SingleFileConfigValidatorTest extends TestCase
{
    private function baseConfig(): array
    {
        return [
            'global' => [
                'href' => 'http://example.test/',
            ],
            'output' => [
                'directory' => '/tmp/sitemaps/',
                'public_href' => 'http://example.test/sitemaps/',
                'index_file' => '$sitemap.xml',
                'gzip' => false,
                'single_file' => true,
            ],
            'sections' => [
                'pages' => [
                    'source' => 'file',
                    'file' => ['path' => 'pages.txt'],
                    'url' => ['location' => 'pages/%s/'],
                ],
            ],
        ];
    }

    public function testAllowedKeysAreValid(): void
    {
        $config = $this->baseConfig();
        $config['database'] = [
            'driver' => 'sqlite',
            'hostname' => '/tmp/test.sqlite',
        ];
        $config['sections'] = [
            'pages' => [
                'enabled' => true,
                'source' => 'file',
                'lastmod' => 'NOW()',
                'file' => ['path' => 'pages.txt'],
                'url' => [
                    'location' => 'pages/%s/',
                    'priority' => 0.5,
                    'changefreq' => 'weekly',
                ],
                'sleep' => [
                    'between_sections' => 0,
                    'between_chunks' => 0,
                ],
            ],
            'products' => [
                'source' => 'csv',
                'csv' => [
                    'path' => 'products.csv',
                    'data_id' => 'slug',
                    'data_lastmod' => 'updated',
                    'data_changefreq' => 'freq',
                    'data_priority' => 'weight',
                    'delimiter' => ',',
                    'enclosure' => '"',
                ],
                'url' => ['location' => 'products/%s/'],
            ],
            'articles' => [
                'source' => 'sql',
                'sql' => [
                    'fetch_mode' => 'stream',
                    'offset' => 0,
                    'limit' => 0,
                    'count_request' => 'SELECT COUNT(*) AS cnt FROM t',
                    'count_value' => 'cnt',
                    'data_request' => 'SELECT id FROM t ORDER BY id',
                    'data_id' => 'id',
                    'data_lastmod' => 'NOW()',
                ],
                'url' => ['location' => 'articles/%s/'],
            ],
        ];

        (new ConfigValidator())->validate($config);
        $this->addToAssertionCount(1);
    }

    public function testUseGzipLegacyFalseAllowsSingleFile(): void
    {
        $config = $this->baseConfig();
        unset($config['output']['gzip']);
        $config['output']['use_gzip'] = false;

        $validator = new ConfigValidator();
        $validator->validate($config);

        self::assertNotEmpty($validator->getWarnings());
        self::assertStringContainsString('output.use_gzip', $validator->getWarnings()[0]);
    }

    #[DataProvider('invalidSingleFileProvider')]
    public function testInvalidSingleFileConfigIsRejected(callable $mutator, string $expectedMessage): void
    {
        $config = $mutator($this->baseConfig());

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage($expectedMessage);
        (new ConfigValidator())->validate($config);
    }

    public static function invalidSingleFileProvider(): array
    {
        return [
            'gzip true' => [
                static function (array $c): array {
                    $c['output']['gzip'] = true;
                    return $c;
                },
                "'output.gzip' must be false when 'output.single_file' is true",
            ],
            'gzip omitted (defaults true)' => [
                static function (array $c): array {
                    unset($c['output']['gzip']);
                    return $c;
                },
                "'output.gzip' must be false when 'output.single_file' is true",
            ],
            'state_file set' => [
                static function (array $c): array {
                    $c['global']['state_file'] = '$/state.json';
                    return $c;
                },
                "'global.state_file' cannot be used with 'output.single_file'",
            ],
            'global refresh_interval' => [
                static function (array $c): array {
                    $c['global']['refresh_interval'] = '24h';
                    return $c;
                },
                "'global.refresh_interval' must be 0 when 'output.single_file' is true",
            ],
            'section refresh_interval' => [
                static function (array $c): array {
                    $c['sections']['pages']['refresh_interval'] = '24h';
                    return $c;
                },
                "Section 'pages': option 'refresh_interval' is not allowed",
            ],
            'section radical' => [
                static function (array $c): array {
                    $c['sections']['pages']['radical'] = 'pages';
                    return $c;
                },
                "option 'radical' is not allowed",
            ],
            'section filename_mask' => [
                static function (array $c): array {
                    $c['sections']['pages']['filename_mask'] = 'pages-%s';
                    return $c;
                },
                "option 'filename_mask' is not allowed",
            ],
            'section site_href' => [
                static function (array $c): array {
                    $c['sections']['pages']['site_href'] = 'http://other.test/';
                    return $c;
                },
                "option 'site_href' is not allowed",
            ],
            'section use_gzip' => [
                static function (array $c): array {
                    $c['sections']['pages']['use_gzip'] = false;
                    return $c;
                },
                "option 'use_gzip' is not allowed",
            ],
            'section sitemaps_storage' => [
                static function (array $c): array {
                    $c['sections']['pages']['sitemaps_storage'] = '/tmp/other/';
                    return $c;
                },
                "option 'sitemaps_storage' is not allowed",
            ],
            'old leading_zero' => [
                static function (array $c): array {
                    $c['sections']['pages']['leading_zero'] = 2;
                    return $c;
                },
                "Section 'pages': option 'leading_zero' was renamed to 'suffix_width'",
            ],
            'suffix_width not allowed' => [
                static function (array $c): array {
                    $c['sections']['pages']['suffix_width'] = 2;
                    return $c;
                },
                "option 'suffix_width' is not allowed",
            ],
            'unknown key' => [
                static function (array $c): array {
                    $c['sections']['pages']['foo'] = 'bar';
                    return $c;
                },
                "option 'foo' is not allowed",
            ],
        ];
    }

    public function testDefaultSingleFileIsFalse(): void
    {
        $dir = $this->createTempDir();
        $config = $this->baseConfig();
        unset($config['output']['single_file']);
        $config['sections']['pages']['radical'] = 'pages';
        $configPath = $dir . '/config.yaml';
        file_put_contents($configPath, Yaml::dump($config, 10));

        $loaded = ConfigLoader::load($configPath);

        self::assertFalse($loaded->global->output->singleFile);
    }
}
