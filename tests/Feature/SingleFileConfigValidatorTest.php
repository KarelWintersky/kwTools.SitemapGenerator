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
                    'filename' => 'pages.txt',
                    'url_location' => 'pages/%s/',
                ],
            ],
        ];
    }

    public function testAllowedKeysAreValid(): void
    {
        $config = $this->baseConfig();
        $config['sections'] = [
            'pages' => [
                'enabled' => true,
                'source' => 'file',
                'filename' => 'pages.txt',
                'url_location' => 'pages/%s/',
                'url_priority' => 0.5,
                'url_changefreq' => 'weekly',
                'lastmod' => 'NOW()',
                'sleep_between_sections' => 0,
                'sleep_between_chunks' => 0,
            ],
            'products' => [
                'source' => 'csv',
                'filename' => 'products.csv',
                'csv_data_id' => 'slug',
                'csv_data_lastmod' => 'updated',
                'csv_data_changefreq' => 'freq',
                'csv_data_priority' => 'weight',
                'csv_delimiter' => ',',
                'csv_enclosure' => '"',
                'offset' => 0,
                'limit' => 0,
                'url_location' => 'products/%s/',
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

        self::assertFalse($loaded->global->outputSingleFile);
    }
}
