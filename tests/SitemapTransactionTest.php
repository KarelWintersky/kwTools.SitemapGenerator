<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Tests;

use Arris\SitemapGenerator\Exception\SitemapGeneratorException;
use Arris\SitemapGenerator\Io\SitemapTransaction;

final class SitemapTransactionTest extends TestCase
{
    /**
     * @return array<int, string>
     */
    private function stagingEntries(string $dir): array
    {
        $entries = glob($dir . '/.sitemap-tmp-*');
        return $entries === false ? [] : $entries;
    }

    public function testCommitAndRollbackRestoreOriginalState(): void
    {
        $dir = $this->createTempDir();
        $targetA = $dir . '/a.xml';
        $targetB = $dir . '/b.xml';
        file_put_contents($targetA, 'old-a');

        $tx = new SitemapTransaction();
        $stagedA = $tx->stagedPathFor($targetA);
        $stagedB = $tx->stagedPathFor($targetB);
        file_put_contents($stagedA, 'new-a');
        file_put_contents($stagedB, 'new-b');
        $tx->registerWrite($targetA, $stagedA);
        $tx->registerWrite($targetB, $stagedB);
        $tx->commitPending();

        self::assertSame('new-a', (string)file_get_contents($targetA));
        self::assertSame('new-b', (string)file_get_contents($targetB));

        $tx->rollback();
        self::assertSame('old-a', (string)file_get_contents($targetA));
        self::assertFileDoesNotExist($targetB);

        $tx->finalize();
        self::assertSame([], $this->stagingEntries($dir));
    }

    public function testCommitFailureRollsBackAlreadyCommittedFiles(): void
    {
        $dir = $this->createTempDir();
        $targetA = $dir . '/a.xml';
        $targetB = $dir . '/b.xml';
        file_put_contents($targetA, 'old-a');
        file_put_contents($targetB, 'old-b');

        $tx = new SitemapTransaction();
        $stagedA = $tx->stagedPathFor($targetA);
        file_put_contents($stagedA, 'new-a');
        $tx->registerWrite($targetA, $stagedA);
        // staged-файл для b.xml не создаём — commit упадёт после переноса a.xml
        $tx->registerWrite($targetB, $tx->stagedPathFor($targetB));

        try {
            $tx->commitPending();
            self::fail('Expected SitemapGeneratorException');
        } catch (SitemapGeneratorException $e) {
            self::assertStringContainsString('Staged sitemap file is missing', $e->getMessage());
        }

        self::assertSame('old-a', (string)file_get_contents($targetA));
        self::assertSame('old-b', (string)file_get_contents($targetB));
        $tx->finalize();
        self::assertSame([], $this->stagingEntries($dir));
    }

    public function testDeletionIsRolledBackAfterCommit(): void
    {
        $dir = $this->createTempDir();
        $target = $dir . '/stale.xml';
        file_put_contents($target, 'stale');

        $tx = new SitemapTransaction();
        $tx->stagingDirectory($dir);
        $tx->registerDeletion($target);
        $tx->commitPending();
        self::assertFileDoesNotExist($target);

        $tx->rollback();
        self::assertSame('stale', (string)file_get_contents($target));
        $tx->finalize();
        self::assertSame([], $this->stagingEntries($dir));
    }

    public function testDiscardUncommittedKeepsCommittedFilesAndBackups(): void
    {
        $dir = $this->createTempDir();
        $target = $dir . '/a.xml';
        file_put_contents($target, 'old-a');

        $tx = new SitemapTransaction();
        $staged = $tx->stagedPathFor($target);
        file_put_contents($staged, 'new-a');
        $tx->registerWrite($target, $staged);
        $tx->commitPending();
        self::assertSame('new-a', (string)file_get_contents($target));

        $stagedSecond = $tx->stagedPathFor($target);
        file_put_contents($stagedSecond, 'discarded');
        $tx->registerWrite($target, $stagedSecond);
        $tx->discardUncommitted();

        self::assertSame('new-a', (string)file_get_contents($target));
        self::assertFileDoesNotExist($stagedSecond);

        $tx->rollback();
        self::assertSame('old-a', (string)file_get_contents($target));
        $tx->finalize();
        self::assertSame([], $this->stagingEntries($dir));
    }
}
