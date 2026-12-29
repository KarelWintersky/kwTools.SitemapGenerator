<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config;

final class ConfigRules
{
    public static function effectiveRefreshInterval(Config $config, Section $section): int
    {
        return $section->refreshInterval ?? $config->global->refreshInterval;
    }

    public static function isStateEnabled(Config $config): bool
    {
        if ($config->global->stateFileExplicit) {
            return true;
        }

        foreach ($config->sections as $section) {
            if ($section->enabled && self::effectiveRefreshInterval($config, $section) > 0) {
                return true;
            }
        }

        if ($config->global->rootPage->enabled && $config->global->refreshInterval > 0) {
            return true;
        }

        return false;
    }

    public static function effectiveSqlFetchMode(Config $config, Section $section): string
    {
        $mode = $section->sql !== null ? $section->sql->fetchMode : null;
        if ($mode === null) {
            $mode = $config->database !== null
                ? $config->database->sqlFetchMode
                : DatabaseSettings::DEFAULT_SQL_FETCH_MODE;
        }
        if ($mode !== 'auto') {
            return $mode;
        }

        $driver = $config->database !== null
            ? $config->database->driver
            : DatabaseSettings::DEFAULT_DRIVER;
        return $driver === 'pgsql' ? 'chunks' : 'stream';
    }

    /**
     * @return array<string, string>|null
     */
    public static function databaseIdentity(Config $config): ?array
    {
        if ($config->database === null) {
            return null;
        }

        return [
            'driver' => $config->database->driver,
            'hostname' => $config->database->hostname,
            'port' => (string)$config->database->port,
            'database' => $config->database->database,
            'username' => $config->database->username,
        ];
    }

    public static function resolveFileSourcePath(Section $section, string $configDir): string
    {
        $filename = '';
        if ($section->file !== null) {
            $filename = $section->file->path;
        } elseif ($section->csv !== null) {
            $filename = $section->csv->path;
        }

        if (str_contains($filename, '$')) {
            return str_replace('$', $configDir, $filename);
        }

        if (!str_starts_with($filename, '/') && !preg_match('#^[A-Za-z]:[\\\\/]#', $filename)) {
            return rtrim($configDir, '/\\') . '/' . $filename;
        }

        return $filename;
    }
}
