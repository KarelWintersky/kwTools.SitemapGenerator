<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config;

use Arris\SitemapGenerator\Exception\ConfigException;

final class ConfigPreflight
{
    /**
     * Проверяет файловые пути и каталоги, не создавая и не изменяя ничего на диске.
     */
    public function validate(Config $config): void
    {
        $global = $config->global;

        $this->ensureWritableDirectory($global->sitemapsStorage, 'global_settings.sitemaps_storage');

        $mainIndexPath = $global->sitemapsMainindex;
        if (str_starts_with($mainIndexPath, '$')) {
            $mainIndexPath = str_replace('$', rtrim($global->sitemapsStorage, '/\\') . '/', $mainIndexPath);
        }
        if (is_dir($mainIndexPath)) {
            throw new ConfigException("Path for 'sitemaps_mainindex' is a directory: {$mainIndexPath}");
        }
        $this->ensureWritableDirectory(dirname($mainIndexPath), 'sitemaps_mainindex');

        if ($global->stateFile !== '') {
            if (is_dir($global->stateFile)) {
                throw new ConfigException("State file path is a directory: {$global->stateFile}");
            }
            $this->ensureWritableDirectory(dirname($global->stateFile), 'state_file');
        }

        foreach ($config->sections as $section) {
            if (!$section->enabled) {
                continue;
            }

            if ($section->sitemapsStorage !== null) {
                $this->ensureWritableDirectory(
                    $section->sitemapsStorage,
                    "Section '{$section->name}'.sitemaps_storage"
                );
            }

            if ($section->source === Section::SOURCE_FILE) {
                $filename = $this->resolveFilename(
                    (string)$section->raw['filename'],
                    $config->configDir
                );

                if (!is_file($filename) || !is_readable($filename)) {
                    throw new ConfigException(
                        "File `{$filename}` declared in section [{$section->name}], option 'filename': not found!"
                    );
                }
            }
        }
    }

    private function resolveFilename(string $filename, string $configDir): string
    {
        if (str_contains($filename, '$')) {
            return str_replace('$', $configDir, $filename);
        }

        if (!str_starts_with($filename, '/') && !preg_match('#^[A-Za-z]:[\\\\/]#', $filename)) {
            return rtrim($configDir, '/\\') . '/' . $filename;
        }

        return $filename;
    }

    private function ensureWritableDirectory(string $directory, string $option): void
    {
        $directory = rtrim($directory, '/\\');
        if ($directory === '') {
            $directory = '/';
        }

        if (is_dir($directory)) {
            if (!is_writable($directory)) {
                throw new ConfigException("Directory for '{$option}' is not writable: {$directory}");
            }
            return;
        }

        if (file_exists($directory)) {
            throw new ConfigException("Path for '{$option}' exists and is not a directory: {$directory}");
        }

        $parent = dirname($directory);
        while (!file_exists($parent) && dirname($parent) !== $parent) {
            $parent = dirname($parent);
        }

        if (!is_dir($parent) || !is_writable($parent)) {
            throw new ConfigException("Directory for '{$option}' cannot be created: {$directory}");
        }
    }
}
