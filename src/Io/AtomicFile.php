<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Io;

use Arris\SitemapGenerator\Exception\SitemapGeneratorException;

final class AtomicFile
{
    /**
     * Проверяет, что каталог существует и доступен для записи; создаёт его при необходимости.
     */
    public static function ensureDirectory(string $directory): void
    {
        $directory = rtrim($directory, '/\\');
        if ($directory === '') {
            $directory = '/';
        }

        if (!is_dir($directory)) {
            if (!@mkdir($directory, 0775, true) && !is_dir($directory)) {
                throw new SitemapGeneratorException("Cannot create directory: {$directory}");
            }
        }

        if (!is_writable($directory)) {
            throw new SitemapGeneratorException("Directory is not writable: {$directory}");
        }
    }

    /**
     * Атомарно пишет файл: содержимое пишется во временный файл рядом с целевым,
     * затем результат переименовывается. Читатель никогда не увидит частично записанный файл.
     */
    public static function write(string $path, string $contents): void
    {
        $directory = dirname($path);
        self::ensureDirectory($directory);

        $tmp = @tempnam($directory, '.sitemap-');
        if ($tmp === false) {
            throw new SitemapGeneratorException("Cannot create temporary file in directory: {$directory}");
        }

        try {
            $written = @file_put_contents($tmp, $contents, LOCK_EX);
            if ($written === false || $written !== strlen($contents)) {
                throw new SitemapGeneratorException("Cannot write file: {$path}");
            }

            @chmod($tmp, 0644);

            if (!@rename($tmp, $path)) {
                throw new SitemapGeneratorException("Cannot replace file: {$path}");
            }
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }
}
