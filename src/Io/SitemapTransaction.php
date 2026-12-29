<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Io;

use Arris\SitemapGenerator\Exception\SitemapGeneratorException;
use Arris\SitemapGenerator\Io\TemporaryDirectory\TemporaryDirectory;

/**
 * Транзакционная запись файлов sitemap-набора.
 *
 * Файлы готовятся в staging-каталогах внутри целевых каталогов (чтобы rename
 * оставался в пределах одной filesystem), затем переносятся на место с backup
 * оригиналов. До finalize() все изменения можно откатить через rollback().
 */
final class SitemapTransaction
{
    /** @var array<string, TemporaryDirectory> */
    private array $staging = [];

    /** @var array<string, string> target path => staged path */
    private array $pendingWrites = [];

    /** @var array<string, true> target paths to delete */
    private array $pendingDeletes = [];

    /** @var array<string, string> target path => backup path (original file existed) */
    private array $backups = [];

    /** @var array<string, true> target paths that did not exist before the transaction */
    private array $originallyAbsent = [];

    /**
     * Возвращает staging-каталог, созданный внутри целевого каталога.
     */
    public function stagingDirectory(string $targetDirectory): string
    {
        $key = $this->normalizeDirectory($targetDirectory);

        if (!isset($this->staging[$key])) {
            AtomicFile::ensureDirectory($key);

            $temp = new TemporaryDirectory($key);
            $temp->name('.sitemap-tmp-' . bin2hex(random_bytes(6)))
                ->permission(0775)
                ->create();

            $this->staging[$key] = $temp;
        }

        return $this->staging[$key]->path();
    }

    /**
     * Путь staging-файла для целевого файла: то же имя, но в staging-каталоге
     * целевой директории.
     */
    public function stagedPathFor(string $targetPath): string
    {
        [$directory, $basename] = $this->splitPath($targetPath);

        return $this->stagingDirectory($directory) . DIRECTORY_SEPARATOR . $basename;
    }

    public function registerWrite(string $targetPath, string $stagedPath): void
    {
        $targetPath = $this->normalizePath($targetPath);
        $this->pendingWrites[$targetPath] = $stagedPath;
        unset($this->pendingDeletes[$targetPath]);
    }

    public function registerDeletion(string $targetPath): void
    {
        $targetPath = $this->normalizePath($targetPath);
        if (isset($this->pendingWrites[$targetPath])) {
            return;
        }
        $this->pendingDeletes[$targetPath] = true;
    }

    public function isStaged(string $targetPath): bool
    {
        return isset($this->pendingWrites[$this->normalizePath($targetPath)]);
    }

    /**
     * Применяет все накопленные записи и удаления. При ошибке откатывает
     * транзакцию целиком и пробрасывает исключение.
     */
    public function commitPending(): void
    {
        if ($this->pendingWrites === [] && $this->pendingDeletes === []) {
            return;
        }

        try {
            foreach ($this->pendingWrites as $target => $staged) {
                if (!is_file($staged)) {
                    throw new SitemapGeneratorException("Staged sitemap file is missing: {$staged}");
                }

                $this->prepareTarget($target);

                if (is_file($target) && !@unlink($target)) {
                    throw new SitemapGeneratorException("Cannot replace file: {$target}");
                }

                if (!@rename($staged, $target)) {
                    throw new SitemapGeneratorException("Cannot move staged file to: {$target}");
                }
            }

            foreach (array_keys($this->pendingDeletes) as $target) {
                if (!is_file($target)) {
                    continue;
                }

                $this->prepareTarget($target);

                if (is_file($target) && !@unlink($target)) {
                    throw new SitemapGeneratorException("Cannot remove stale sitemap file: {$target}");
                }
            }

            $this->pendingWrites = [];
            $this->pendingDeletes = [];
        } catch (\Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    /**
     * Удаляет незакоммиченные staged-файлы текущей секции, сохраняя backup
     * уже закоммиченных секций.
     */
    public function discardUncommitted(): void
    {
        foreach ($this->pendingWrites as $staged) {
            if (is_file($staged)) {
                @unlink($staged);
            }
        }
        $this->pendingWrites = [];
        $this->pendingDeletes = [];

        foreach ($this->staging as $temp) {
            $root = $temp->path();
            $entries = @scandir($root);
            if ($entries === false) {
                continue;
            }
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..' || $entry === '.backup') {
                    continue;
                }
                $path = $root . DIRECTORY_SEPARATOR . $entry;
                if (is_file($path) || is_link($path)) {
                    @unlink($path);
                }
            }
        }
    }

    /**
     * Откатывает все закоммиченные изменения: восстанавливает backup и удаляет
     * созданные транзакцией файлы.
     */
    public function rollback(): void
    {
        foreach ($this->backups as $target => $backup) {
            if (is_file($target) || is_link($target)) {
                @unlink($target);
            }
            if (is_file($backup)) {
                @rename($backup, $target);
            }
        }

        foreach (array_keys($this->originallyAbsent) as $target) {
            if (!isset($this->backups[$target]) && (is_file($target) || is_link($target))) {
                @unlink($target);
            }
        }

        $this->pendingWrites = [];
        $this->pendingDeletes = [];
        $this->backups = [];
        $this->originallyAbsent = [];
    }

    /**
     * Удаляет staging-каталоги (вместе с backup) после успешного коммита или
     * после отката. После вызова транзакция считается завершённой.
     */
    public function finalize(): void
    {
        foreach ($this->staging as $temp) {
            $temp->delete();
        }

        $this->staging = [];
        $this->pendingWrites = [];
        $this->pendingDeletes = [];
        $this->backups = [];
        $this->originallyAbsent = [];
    }

    private function prepareTarget(string $target): void
    {
        if (isset($this->backups[$target]) || isset($this->originallyAbsent[$target])) {
            return;
        }

        if (!is_file($target)) {
            $this->originallyAbsent[$target] = true;
            return;
        }

        [$directory, $basename] = $this->splitPath($target);
        $stagingRoot = $this->stagingDirectory($directory);
        $backupDir = $stagingRoot . DIRECTORY_SEPARATOR . '.backup';

        if (!is_dir($backupDir) && !@mkdir($backupDir, 0775, true) && !is_dir($backupDir)) {
            throw new SitemapGeneratorException("Cannot create backup directory: {$backupDir}");
        }

        $backupPath = $backupDir . DIRECTORY_SEPARATOR . $basename;
        if (is_file($backupPath)) {
            @unlink($backupPath);
        }

        if (!@rename($target, $backupPath)) {
            throw new SitemapGeneratorException("Cannot backup file: {$target}");
        }

        $this->backups[$target] = $backupPath;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitPath(string $path): array
    {
        $path = $this->normalizePath($path);
        $directory = dirname($path);
        if ($directory === '') {
            $directory = '.';
        }

        return [$directory, basename($path)];
    }

    private function normalizePath(string $path): string
    {
        return str_replace('\\', DIRECTORY_SEPARATOR, $path);
    }

    private function normalizeDirectory(string $directory): string
    {
        $directory = rtrim($this->normalizePath($directory), '/\\');
        if ($directory === '') {
            return DIRECTORY_SEPARATOR;
        }

        return $directory;
    }
}
