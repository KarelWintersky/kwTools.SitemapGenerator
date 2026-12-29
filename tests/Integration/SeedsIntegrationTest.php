<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests\Integration;

use Arris\SitemapGenerator\Config\ConfigLoader;
use Arris\SitemapGenerator\Generator;
use Arris\SitemapGenerator\Output\Messenger;
use Arris\SitemapGenerator\State\SectionState;
use Arris\SitemapGenerator\State\StateStore;
use Arris\SitemapGenerator\Tests\TestCase;
use DOMDocument;
use PHPUnit\Framework\Attributes\Group;

#[Group('integration')]
final class SeedsIntegrationTest extends TestCase
{
    public function testGeneratedBackendsProduceExpectedSitemaps(): void
    {
        $manifestPath = getenv('SITEMAP_SEEDS_MANIFEST');
        if (!is_string($manifestPath) || $manifestPath === '') {
            $manifestPath = dirname(__DIR__, 2) . '/.seeds/manifest.json';
        }

        if (!is_file($manifestPath)) {
            self::markTestSkipped('No .seeds/manifest.json; run `make make_seeds` first.');
        }

        $manifest = json_decode((string)file_get_contents($manifestPath), true);
        self::assertIsArray($manifest, 'Invalid .seeds/manifest.json');
        $backends = is_array($manifest['backends'] ?? null) ? $manifest['backends'] : [];
        if ($backends === []) {
            self::markTestSkipped('No generated backends in .seeds/manifest.json; run `make make_seeds`.');
        }

        foreach ($backends as $driver => $meta) {
            self::assertIsArray($meta, "Manifest entry for {$driver} must be an object");
            $this->assertBackend((string)$driver, $meta);
        }
    }

    /**
     * @param array<string, mixed> $meta
     */
    private function assertBackend(string $driver, array $meta): void
    {
        $extension = 'pdo_' . $driver;
        if (!extension_loaded($extension)) {
            self::markTestSkipped("PHP extension '{$extension}' is not loaded; cannot run {$driver} integration test.");
        }

        $configPath = (string)($meta['config_path'] ?? '');
        $outputDir = rtrim((string)($meta['output_dir'] ?? ''), '/\\');
        $stateFile = (string)($meta['state_file'] ?? '');
        self::assertFileExists($configPath, "[{$driver}] generated config is missing");
        self::assertNotSame('', $outputDir, "[{$driver}] output_dir is missing");
        self::assertNotSame('', $stateFile, "[{$driver}] state_file is missing");

        $this->removeDirectory($outputDir);
        if (is_file($stateFile)) {
            unlink($stateFile);
        }

        $config = ConfigLoader::load($configPath);
        (new Generator($config, new Messenger(false)))->generate();

        $sections = [];
        foreach ($config->sections as $section) {
            $sections[$section->name] = $section;
        }

        $expectedSections = is_array($meta['sections'] ?? null) ? $meta['sections'] : [];
        $expectedIndexFiles = 0;
        $expectedTotalUrls = 0;

        foreach ($expectedSections as $sectionName => $expected) {
            self::assertIsArray($expected, "[{$driver}] invalid manifest section {$sectionName}");
            $expectedUrls = (int)($expected['expected_urls'] ?? 0);
            $expectedFiles = (int)($expected['expected_files'] ?? 0);
            $expectedFetchMode = (string)($expected['fetch_mode'] ?? '');
            $expectedIndexFiles += $expectedFiles;
            $expectedTotalUrls += $expectedUrls;

            self::assertArrayHasKey((string)$sectionName, $sections, "[{$driver}] config has no section {$sectionName}");
            $section = $sections[(string)$sectionName];

            $files = glob($outputDir . '/' . $sectionName . '-*.xml');
            $files = $files === false ? [] : $files;
            self::assertCount($expectedFiles, $files, "[{$driver}] section {$sectionName}: file count mismatch");

            $urlCount = 0;
            $firstLocation = null;
            $locationParts = explode('%s', $section->url->location, 2);
            $locationPrefix = $config->global->href . $locationParts[0];
            foreach ($files as $file) {
                $dom = new DOMDocument();
                self::assertTrue($dom->load($file), "[{$driver}] invalid XML: {$file}");
                $locations = $dom->getElementsByTagName('loc');
                $urlCount += $locations->length;
                if ($firstLocation === null && $locations->length > 0) {
                    $firstLocation = $locations->item(0)?->textContent;
                }
            }
            self::assertSame(
                $expectedUrls,
                $urlCount,
                "[{$driver}] section {$sectionName}: URL count mismatch"
            );
            if ($firstLocation !== null) {
                self::assertStringStartsWith(
                    $locationPrefix,
                    $firstLocation,
                    "[{$driver}] section {$sectionName}: unexpected URL"
                );
            }

            $state = (new StateStore($stateFile))->load();
            self::assertArrayHasKey(
                (string)$sectionName,
                $state->sections,
                "[{$driver}] state has no section {$sectionName}"
            );
            $sectionState = $state->sections[(string)$sectionName];
            self::assertSame(SectionState::STATUS_OK, $sectionState->status, "[{$driver}] {$sectionName} status");
            self::assertSame($expectedUrls, $sectionState->urlsTotal, "[{$driver}] {$sectionName} urls_total");
            self::assertCount($expectedFiles, $sectionState->files, "[{$driver}] {$sectionName} state files");
            self::assertSame(
                $expectedFetchMode,
                $sectionState->source['sql_fetch_mode'] ?? null,
                "[{$driver}] {$sectionName} effective fetch mode"
            );
            self::assertNotNull($sectionState->queryFingerprint, "[{$driver}] {$sectionName} query fingerprint");
        }

        $indexPath = $outputDir . '/sitemap.xml';
        self::assertFileExists($indexPath, "[{$driver}] sitemap index not created");
        $indexDom = new DOMDocument();
        self::assertTrue($indexDom->load($indexPath), "[{$driver}] invalid sitemap index XML");
        self::assertSame(
            $expectedIndexFiles,
            $indexDom->getElementsByTagName('sitemap')->length,
            "[{$driver}] sitemap index file count mismatch"
        );
        self::assertGreaterThan(0, $expectedTotalUrls, "[{$driver}] expected at least one generated URL");

        $state = (new StateStore($stateFile))->load();
        self::assertSame($driver, $state->database['driver'] ?? null, "[{$driver}] state database identity");

        self::assertSame([], $this->globHidden($outputDir), "[{$driver}] staging leftovers in output dir");
        self::assertSame(
            [],
            $this->globHidden(dirname($stateFile)),
            "[{$driver}] staging leftovers in state dir"
        );
    }

    /**
     * @return array<int, string>
     */
    private function globHidden(string $directory): array
    {
        $entries = glob($directory . '/.sitemap-tmp-*');
        return $entries === false ? [] : $entries;
    }

    private function removeDirectory(string $directory): void
    {
        if ($directory === '' || !is_dir($directory)) {
            return;
        }
        $items = @scandir($directory);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $directory . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($directory);
    }
}
