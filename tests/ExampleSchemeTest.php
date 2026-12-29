<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Config\ConfigLoader;
use Arris\SitemapGenerator\Config\ConfigValidator;
use Arris\SitemapGenerator\ExampleScheme;
use Symfony\Component\Yaml\Yaml;

final class ExampleSchemeTest extends TestCase
{
    public function testRenderedExampleIsValidYamlAndValidConfig(): void
    {
        $yaml = ExampleScheme::render();
        $raw = Yaml::parse($yaml);

        self::assertIsArray($raw);

        $validator = new ConfigValidator();
        $validator->validate($raw);
        self::assertSame([], $validator->getWarnings());
    }

    public function testRenderedExampleContainsDefaultsAndAllSections(): void
    {
        $yaml = ExampleScheme::render();

        self::assertStringContainsString('urls_per_file: 50000', $yaml);
        self::assertStringContainsString('bytes_per_file: 50m', $yaml);
        self::assertStringContainsString("date_format: 'iso8601'", $yaml);
        self::assertStringContainsString('verbose: false', $yaml);
        self::assertStringContainsString('logging: false', $yaml);
        self::assertStringContainsString("sql_fetch_mode: 'auto'", $yaml);
        self::assertStringContainsString('starting_suffix: 1', $yaml);
        self::assertStringContainsString('suffix_width: 0', $yaml);
        self::assertStringContainsString('refresh_interval: 0', $yaml);
        foreach (['global:', 'output:', 'limits:', 'sleep:', 'database:', 'root_page:', 'sections:', 'filename_mask:', 'use_gzip', "articles_today:", "refresh_interval: '10m'", "source: 'csv'", 'csv:', 'data_id:', 'delimiter:', 'single_file: false', "transactional: 'none'"] as $needle) {
            self::assertStringContainsString($needle, $yaml);
        }
    }

    public function testRenderedExampleLoadsWithDefaultValues(): void
    {
        $dir = $this->createTempDir();
        $configPath = $dir . '/config.yaml';
        file_put_contents($configPath, ExampleScheme::render());

        $config = ConfigLoader::load($configPath);
        $global = $config->global;

        self::assertFalse($global->verbose);
        self::assertFalse($global->logging);
        self::assertTrue($global->output->gzip);
        self::assertSame('iso8601', $global->output->dateFormat);
        self::assertSame('-', $global->output->filenameSeparator);
        self::assertSame(50000, $global->limits->urlsPerFile);
        self::assertSame(52428800, $global->limits->bytesPerFile);
        self::assertSame(0, $global->suffixWidth);
        self::assertSame(0, $global->offset);
        self::assertSame(0, $global->limit);
        self::assertSame(1, $global->startingSuffix);
        self::assertSame(0, $global->refreshInterval);
        self::assertSame('none', $global->transactional);
        self::assertTrue($global->rootPage->enabled);
        self::assertSame('root', $global->rootPage->filePrefix);
        self::assertNotNull($config->database);
        self::assertSame('mysql', $config->database->driver);
        self::assertSame('auto', $config->database->sqlFetchMode);
    }
}
