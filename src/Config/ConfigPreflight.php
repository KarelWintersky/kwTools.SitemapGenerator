<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config;

use Arris\SitemapGenerator\Exception\ConfigException;
use Arris\SitemapGenerator\Sitemap\Provider\SourceFile;

final class ConfigPreflight
{
    /**
     * Проверяет файловые пути и каталоги, не создавая и не изменяя ничего на диске.
     */
    public function validate(Config $config): void
    {
        $global = $config->global;

        $this->ensureWritableDirectory($global->output->directory, 'output.directory');

        $indexFilePath = $global->output->indexFile;
        if (str_starts_with($indexFilePath, '$')) {
            $indexFilePath = str_replace('$', rtrim($global->output->directory, '/\\') . '/', $indexFilePath);
        }
        if (is_dir($indexFilePath)) {
            throw new ConfigException("Path for 'output.index_file' is a directory: {$indexFilePath}");
        }
        $this->ensureWritableDirectory(dirname($indexFilePath), 'output.index_file');

        if (ConfigRules::isStateEnabled($config) && $global->stateFile !== '') {
            if (is_dir($global->stateFile)) {
                throw new ConfigException("State file path is a directory: {$global->stateFile}");
            }
            $this->ensureWritableDirectory(dirname($global->stateFile), 'global.state_file');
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

            if ($section->source === Section::SOURCE_FILE || $section->source === Section::SOURCE_CSV) {
                $filename = SourceFile::resolvePath($section, $config->configDir);

                if (!is_file($filename) || !is_readable($filename)) {
                    throw new ConfigException(
                        "File `{$filename}` declared in section [{$section->name}], option 'filename': not found!"
                    );
                }
            }
        }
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
