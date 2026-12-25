<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Exception\SitemapGeneratorException;
use Arris\SitemapGenerator\State\SectionState;
use Arris\SitemapGenerator\State\StateStore;

final class StateStoreTest extends TestCase
{
    public function testMissingFileReturnsEmptyState(): void
    {
        $dir = $this->createTempDir();
        $store = new StateStore($dir . '/missing.json');

        self::assertSame([], $store->load());
    }

    public function testSaveAndLoadRoundTrip(): void
    {
        $dir = $this->createTempDir();
        $store = new StateStore($dir . '/state.json');
        $state = [
            'pages' => new SectionState(
                status: SectionState::STATUS_OK,
                generatedAt: '2026-12-25T12:00:00+00:00',
                nextRunAt: '2026-12-26T12:00:00+00:00',
                configHash: 'abc',
                files: ['pages-1.xml.gz', 'pages-2.xml.gz'],
                offset: 10,
                limit: 100,
                startingSuffix: 0,
            ),
        ];

        $store->save($state);
        $loaded = $store->load();

        self::assertArrayHasKey('pages', $loaded);
        self::assertSame(SectionState::STATUS_OK, $loaded['pages']->status);
        self::assertSame(['pages-1.xml.gz', 'pages-2.xml.gz'], $loaded['pages']->files);
        self::assertSame(10, $loaded['pages']->offset);
        self::assertSame(100, $loaded['pages']->limit);
        self::assertSame(0, $loaded['pages']->startingSuffix);
        self::assertSame(1700000000, (new SectionState(
            status: 'ok',
            generatedAt: '2023-11-14T22:13:20+00:00',
            nextRunAt: null,
            configHash: '',
            files: []
        ))->generatedAtTimestamp());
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

    public function testUnsupportedVersionThrows(): void
    {
        $dir = $this->createTempDir();
        $path = $dir . '/state.json';
        file_put_contents($path, json_encode(['version' => 999, 'sections' => []]));
        $store = new StateStore($path);

        $this->expectException(SitemapGeneratorException::class);
        $this->expectExceptionMessage('Unsupported state file version');
        $store->load();
    }
}
