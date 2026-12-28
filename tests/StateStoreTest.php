<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Exception\SitemapGeneratorException;
use Arris\SitemapGenerator\State\SectionState;
use Arris\SitemapGenerator\State\State;
use Arris\SitemapGenerator\State\StateStore;

final class StateStoreTest extends TestCase
{
    public function testMissingFileReturnsEmptyState(): void
    {
        $dir = $this->createTempDir();
        $store = new StateStore($dir . '/missing.json');

        $loaded = $store->load();
        self::assertSame([], $loaded->sections);
        self::assertNull($loaded->database);
    }

    public function testSaveAndLoadRoundTrip(): void
    {
        $dir = $this->createTempDir();
        $store = new StateStore($dir . '/state.json');
        $state = new State(
            [
                'pages' => new SectionState(
                    status: SectionState::STATUS_OK,
                    generatedAt: '2026-12-25T12:00:00+00:00',
                    nextRunAt: '2026-12-26T12:00:00+00:00',
                    configHash: 'abc',
                    queryFingerprint: 'qf',
                    source: ['type' => 'sql', 'data_request' => 'SELECT ...'],
                    files: [[
                        'name' => 'pages-1.xml.gz',
                        'urls' => 50000,
                        'id_first' => '1',
                        'id_last' => '50000',
                        'ids_md5' => md5('seed'),
                    ]],
                    urlsTotal: 50000,
                    offset: 10,
                    limit: 100,
                    startingSuffix: 0,
                ),
            ],
            [
                'driver' => 'mysql',
                'hostname' => 'localhost',
                'port' => '3306',
                'database' => 'example',
                'username' => 'user',
            ]
        );

        $store->save($state);
        $loaded = $store->load();

        self::assertArrayHasKey('pages', $loaded->sections);
        $pages = $loaded->sections['pages'];
        self::assertSame(SectionState::STATUS_OK, $pages->status);
        self::assertSame(['pages-1.xml.gz'], $pages->fileNames());
        self::assertSame(50000, $pages->files[0]['urls']);
        self::assertSame('1', $pages->files[0]['id_first']);
        self::assertSame('50000', $pages->files[0]['id_last']);
        self::assertSame(md5('seed'), $pages->files[0]['ids_md5']);
        self::assertSame(50000, $pages->urlsTotal);
        self::assertSame(10, $pages->offset);
        self::assertSame(100, $pages->limit);
        self::assertSame(0, $pages->startingSuffix);
        self::assertSame('mysql', $loaded->database['driver'] ?? null);
        self::assertSame('3306', $loaded->database['port'] ?? null);
    }

    public function testCorruptedJsonThrows(): void
    {
        $dir = $this->createTempDir();
        $path = $dir . '/state.json';
        file_put_contents($path, '{broken');
        $store = new StateStore($path);

        $this->expectException(SitemapGeneratorException::class);
        $this->expectExceptionMessage('is corrupted');
        $store->load();
    }

    public function testOldVersionIsTreatedAsEmptyState(): void
    {
        $dir = $this->createTempDir();
        $path = $dir . '/state.json';
        file_put_contents($path, json_encode([
            'version' => 1,
            'sections' => [
                'pages' => ['status' => 'ok', 'files' => ['pages-1.xml']],
            ],
        ]));
        $store = new StateStore($path);

        $loaded = $store->load();
        self::assertSame([], $loaded->sections);
        self::assertNull($loaded->database);
    }
}
