<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

final class CliCommandTest extends TestCase
{
    private function binPath(): string
    {
        return dirname(__DIR__) . '/bin/sitemapgenerator';
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function runCli(string $args): array
    {
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($this->binPath()) . ' ' . $args . ' 2>&1';
        $output = [];
        $code = 0;
        exec($cmd, $output, $code);

        return [$code, implode("\n", $output)];
    }

    public function testHelpListsNewOptions(): void
    {
        [$code, $output] = $this->runCli('--help');

        self::assertSame(0, $code);
        self::assertStringContainsString('--force', $output);
        self::assertStringContainsString('--force-section', $output);
    }

    public function testForceSectionCliBypassesRefreshInterval(): void
    {
        $dir = $this->createTempDir();
        file_put_contents($dir . '/pages.txt', "alpha\n");
        $configPath = $dir . '/config.yaml';
        file_put_contents($configPath, <<<YAML
global_settings:
  sitehref: 'http://example.test/'
  sitemaps_href: 'http://example.test/sitemaps/'
  sitemaps_storage: '{$dir}/out/'
  sitemaps_mainindex: '\$sitemap.xml'
  use_gzip: false
  logging: false
  include_root_page: 0
  refresh_interval: '24h'
sections:
  pages:
    source: 'file'
    radical: 'pages'
    filename: 'pages.txt'
    url_location: 'pages/%s/'
YAML);

        $configArg = '--config=' . escapeshellarg($configPath);
        [$code] = $this->runCli($configArg);
        self::assertSame(0, $code);

        file_put_contents($dir . '/pages.txt', "beta\n");

        // Без force свежая секция пропускается
        [$code] = $this->runCli($configArg);
        self::assertSame(0, $code);
        self::assertStringContainsString('pages/alpha/', (string)file_get_contents($dir . '/out/pages-1.xml'));

        // С force-section секция перегенерируется
        [$code] = $this->runCli($configArg . ' --force-section=pages');
        self::assertSame(0, $code);
        self::assertStringContainsString('pages/beta/', (string)file_get_contents($dir . '/out/pages-1.xml'));
    }

    public function testNoArgsShowsErrorAndFullHelp(): void
    {
        [$code, $output] = $this->runCli('');

        self::assertSame(2, $code);
        self::assertStringContainsString('KW Sitemap Generator', $output);
        self::assertStringContainsString('v2.', $output);
        self::assertStringContainsString('Error: Missing required option: --config', $output);
        self::assertStringContainsString('Available options:', $output);
        self::assertStringContainsString('--config=<value>', $output);
        self::assertStringContainsString('--force-section=<value>', $output);
        self::assertLessThan(
            strpos($output, 'Available options:'),
            strpos($output, 'Error: Missing required option: --config')
        );
    }

    public function testMissingConfigWithOtherOptionsShowsErrorAndHelp(): void
    {
        [$code, $output] = $this->runCli('--sections=pages');

        self::assertSame(2, $code);
        self::assertStringContainsString('Error: Missing required option: --config', $output);
        self::assertStringContainsString('Available options:', $output);
        self::assertStringContainsString('--sections=<value>', $output);
    }

    public function testValidateConfigOkWithoutSideEffects(): void
    {
        $dir = $this->createTempDir();
        file_put_contents($dir . '/pages.txt', "alpha\n");
        $configPath = $dir . '/config.yaml';
        file_put_contents($configPath, <<<YAML
global_settings:
  sitehref: 'http://example.test/'
  sitemaps_href: 'http://example.test/sitemaps/'
  sitemaps_storage: '{$dir}/out/'
  sitemaps_mainindex: '\$sitemap.xml'
  use_gzip: false
  logging: false
  include_root_page: 0
sections:
  pages:
    source: 'file'
    filename: 'pages.txt'
    url_location: 'pages/%s/'
YAML);

        [$code, $output] = $this->runCli('--config=' . escapeshellarg($configPath) . ' --validate');

        self::assertSame(0, $code);
        self::assertStringContainsString('Config OK:', $output);
        self::assertStringContainsString('1 sections (pages)', $output);
        self::assertDirectoryDoesNotExist($dir . '/out');
        self::assertFileDoesNotExist($configPath . '.state.json');
    }

    public function testValidateConfigVerboseShowsDetails(): void
    {
        $dir = $this->createTempDir();
        file_put_contents($dir . '/pages.txt', "alpha\n");
        $configPath = $dir . '/config.yaml';
        file_put_contents($configPath, <<<YAML
global_settings:
  sitehref: 'http://example.test/'
  sitemaps_href: 'http://example.test/sitemaps/'
  sitemaps_storage: '{$dir}/out/'
  sitemaps_mainindex: '\$sitemap.xml'
  use_gzip: false
  logging: false
  include_root_page: 0
sections:
  pages:
    source: 'file'
    filename: 'pages.txt'
    url_location: 'pages/%s/'
YAML);

        [$code, $output] = $this->runCli('--config=' . escapeshellarg($configPath) . ' --validate --verbose');

        self::assertSame(0, $code);
        self::assertStringContainsString('State file:', $output);
        self::assertStringContainsString('[pages] source=file', $output);
    }

    public function testValidateConfigFailsOnMissingFile(): void
    {
        $dir = $this->createTempDir();
        $configPath = $dir . '/config.yaml';
        file_put_contents($configPath, <<<YAML
global_settings:
  sitehref: 'http://example.test/'
  sitemaps_href: 'http://example.test/sitemaps/'
  sitemaps_storage: '{$dir}/out/'
  sitemaps_mainindex: '\$sitemap.xml'
  use_gzip: false
  logging: false
  include_root_page: 0
sections:
  pages:
    source: 'file'
    filename: 'missing.txt'
    url_location: 'pages/%s/'
YAML);

        [$code, $output] = $this->runCli('--config=' . escapeshellarg($configPath) . ' --validate');

        self::assertSame(1, $code);
        self::assertStringContainsString('not found!', $output);
    }

    public function testValidateWithoutConfigShowsHelp(): void
    {
        [$code, $output] = $this->runCli('--validate');

        self::assertSame(2, $code);
        self::assertStringContainsString('Error: Missing required option: --config', $output);
        self::assertStringContainsString('Available options:', $output);
        self::assertStringContainsString('--validate', $output);
    }
}
