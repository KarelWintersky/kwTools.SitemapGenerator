<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Version;
use Symfony\Component\Yaml\Yaml;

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

    /**
     * @param array<string, mixed> $globalExtra
     * @param array<string, mixed> $outputExtra
     */
    private function writeConfig(
        string $dir,
        array $globalExtra = [],
        array $outputExtra = [],
        string $pagesContent = "alpha\n",
        string $filename = 'pages.txt',
    ): string {
        file_put_contents($dir . '/' . $filename, $pagesContent);

        $config = [
            'global' => array_replace([
                'href' => 'http://example.test/',
            ], $globalExtra),
            'output' => array_replace([
                'directory' => $dir . '/out/',
                'public_href' => 'http://example.test/sitemaps/',
                'index_file' => '$sitemap.xml',
                'gzip' => false,
                'date_format' => 'iso8601',
            ], $outputExtra),
            'sections' => [
                'pages' => [
                    'source' => 'file',
                    'radical' => 'pages',
                    'lastmod' => '2024-01-02 10:00:00',
                    'file' => ['path' => $filename],
                    'url' => ['location' => 'pages/%s/'],
                ],
            ],
        ];

        $configPath = $dir . '/config.yaml';
        file_put_contents($configPath, Yaml::dump($config, 10));
        return $configPath;
    }

    public function testHelpListsOptions(): void
    {
        [$code, $output] = $this->runCli('--help');

        self::assertSame(0, $code);
        self::assertStringContainsString('--force', $output);
        self::assertStringContainsString('--force-section', $output);
        self::assertStringContainsString('--validate', $output);
        self::assertStringContainsString('--example', $output);
    }

    public function testForceSectionCliBypassesRefreshInterval(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeConfig($dir, ['refresh_interval' => '24h']);
        $configArg = '--config=' . escapeshellarg($configPath);

        [$code] = $this->runCli($configArg);
        self::assertSame(0, $code);
        file_put_contents($dir . '/out/pages-1.xml', 'sentinel');

        // Без force свежая секция пропускается
        [$code] = $this->runCli($configArg);
        self::assertSame(0, $code);
        self::assertSame('sentinel', (string)file_get_contents($dir . '/out/pages-1.xml'));

        // С force-section секция перегенерируется
        [$code] = $this->runCli($configArg . ' --force-section=pages');
        self::assertSame(0, $code);
        self::assertStringContainsString('pages/alpha/', (string)file_get_contents($dir . '/out/pages-1.xml'));
    }

    public function testNoArgsShowsErrorAndFullHelp(): void
    {
        [$code, $output] = $this->runCli('');

        self::assertSame(2, $code);
        self::assertStringContainsString('KW Sitemap Generator', $output);
        self::assertStringContainsString('v' . Version::full(), $output);
        self::assertStringContainsString('Error: Missing required option: --config', $output);
        self::assertStringContainsString('Available options:', $output);
        self::assertStringContainsString('--config=<value>', $output);
        self::assertStringContainsString('--force-section=<value>', $output);
        self::assertStringContainsString('--validate', $output);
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
        $configPath = $this->writeConfig($dir);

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
        $configPath = $this->writeConfig($dir, ['verbose' => true]);

        // global.verbose: true включает подробный вывод и без --verbose
        [$code, $output] = $this->runCli('--config=' . escapeshellarg($configPath) . ' --validate');

        self::assertSame(0, $code);
        self::assertStringContainsString('State file:', $output);
        self::assertStringContainsString('(disabled)', $output);
        self::assertStringContainsString('Output directory:', $output);
        self::assertStringContainsString('Limits: urls_per_file=50000 bytes_per_file=52428800', $output);
        self::assertStringContainsString('[pages] source=file', $output);
    }

    public function testValidateConfigFailsOnMissingFile(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeConfig($dir, [], [], "alpha\n", 'missing.txt');
        // createConfig создал missing.txt; удаляем его
        unlink($dir . '/missing.txt');

        [$code, $output] = $this->runCli('--config=' . escapeshellarg($configPath) . ' --validate');

        self::assertSame(1, $code);
        self::assertStringContainsString('not found!', $output);
    }

    public function testValidateRejectsLegacyUseGzip(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeConfig($dir, [], ['use_gzip' => false, 'gzip' => null]);
        // уберём канонический gzip, чтобы остался только legacy use_gzip
        $config = Yaml::parseFile($configPath);
        unset($config['output']['gzip']);
        $config['output']['use_gzip'] = false;
        file_put_contents($configPath, Yaml::dump($config, 10));

        [$code, $output] = $this->runCli('--config=' . escapeshellarg($configPath) . ' --validate');

        self::assertSame(1, $code);
        self::assertStringContainsString("Option 'output.use_gzip' is not allowed, use 'output.gzip'", $output);
    }

    public function testLoggingWritesFileIndependentlyOfVerbose(): void
    {
        $dir = $this->createTempDir();
        $logFile = $dir . '/run.log';
        $configPath = $this->writeConfig($dir, ['logging' => true, 'log_file' => $logFile, 'verbose' => false]);

        [$code, $output] = $this->runCli('--config=' . escapeshellarg($configPath));

        self::assertSame(0, $code);
        self::assertFileExists($logFile);
        self::assertStringContainsString('Generating sitemap', (string)file_get_contents($logFile));
        self::assertStringNotContainsString('Generating sitemap', $output);
    }

    public function testVerbosePrintsToScreenButDoesNotEnableLogging(): void
    {
        $dir = $this->createTempDir();
        $logFile = $dir . '/run.log';
        $configPath = $this->writeConfig($dir, ['logging' => false, 'log_file' => $logFile, 'verbose' => true]);

        [$code, $output] = $this->runCli('--config=' . escapeshellarg($configPath));

        self::assertSame(0, $code);
        self::assertStringContainsString('Generating sitemap', $output);
        self::assertFileDoesNotExist($logFile);
    }

    public function testCliVerboseDoesNotEnableFileLogging(): void
    {
        $dir = $this->createTempDir();
        $logFile = $dir . '/run.log';
        $configPath = $this->writeConfig($dir, ['logging' => false, 'log_file' => $logFile, 'verbose' => false]);

        [$code, $output] = $this->runCli('--config=' . escapeshellarg($configPath) . ' --verbose');

        self::assertSame(0, $code);
        self::assertStringContainsString('Generating sitemap', $output);
        self::assertFileDoesNotExist($logFile);
    }

    public function testValidateWithoutConfigShowsHelp(): void
    {
        [$code, $output] = $this->runCli('--validate');

        self::assertSame(2, $code);
        self::assertStringContainsString('Error: Missing required option: --config', $output);
        self::assertStringContainsString('Available options:', $output);
        self::assertStringContainsString('--validate', $output);
    }

    public function testExampleOptionPrintsValidYamlWithoutConfig(): void
    {
        [$code, $output] = $this->runCli('--example');

        self::assertSame(0, $code);
        self::assertStringNotContainsString("\033[", $output);
        $raw = \Symfony\Component\Yaml\Yaml::parse($output);
        self::assertIsArray($raw);
        self::assertArrayHasKey('global', $raw);
        self::assertArrayHasKey('output', $raw);
        self::assertArrayHasKey('limits', $raw);
        self::assertArrayHasKey('sleep', $raw);
        self::assertArrayHasKey('database', $raw);
        self::assertArrayHasKey('root_page', $raw);
        self::assertArrayHasKey('sections', $raw);
    }

    public function testConfigOptionAcceptsSpaceSeparatedValue(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeConfig($dir);

        [$code, $output] = $this->runCli('--config ' . escapeshellarg($configPath) . ' --validate');
        self::assertSame(0, $code);
        self::assertStringContainsString('Config OK:', $output);

        [$code, $output] = $this->runCli(
            '--config ' . escapeshellarg($configPath) . ' --sections pages --force-section pages --validate'
        );
        self::assertSame(0, $code);
        self::assertStringContainsString('Config OK:', $output);
    }

    public function testSectionFiltersWithoutStateAreRejected(): void
    {
        $dir = $this->createTempDir();
        $configPath = $this->writeConfig($dir);
        $configArg = '--config=' . escapeshellarg($configPath);

        foreach ([' --sections=pages', ' --force-section=pages'] as $option) {
            [$code, $output] = $this->runCli($configArg . $option);
            self::assertSame(1, $code);
            self::assertStringContainsString(
                '--sections and --force-section require state to be enabled',
                $output
            );
        }

        // С явным state_file фильтр секций работает
        $config = Yaml::parseFile($configPath);
        $config['global']['state_file'] = $dir . '/state.json';
        file_put_contents($configPath, Yaml::dump($config, 10));
        [$code] = $this->runCli($configArg . ' --sections=pages');
        self::assertSame(0, $code);
    }

    public function testVersionFullReflectsStableFlag(): void
    {
        self::assertSame(
            Version::VERSION . (Version::STABLE ? '' : ' UNSTABLE'),
            Version::full()
        );
    }
}
