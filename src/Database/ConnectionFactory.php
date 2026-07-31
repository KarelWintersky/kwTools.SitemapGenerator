<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Database;

use Arris\Database\Config as DbConfig;
use Arris\Database\Connector;
use Arris\SitemapGenerator\Config\DatabaseSettings;
use Arris\SitemapGenerator\Exception\SitemapGeneratorException;
use Throwable;

final class ConnectionFactory
{
    public static function connect(DatabaseSettings $settings): Connector
    {
        try {
            $config = new DbConfig([
                'driver' => $settings->driver,
                'hostname' => $settings->hostname,
                'port' => $settings->port,
                'username' => $settings->username,
                'password' => $settings->password,
                'database' => $settings->database,
                'charset' => $settings->charset,
                'charset_collate' => $settings->charsetCollate,
            ]);

            return $config->connect();
        } catch (Throwable $e) {
            throw new SitemapGeneratorException(
                "Database connection failed (driver={$settings->driver}, host={$settings->hostname}): {$e->getMessage()}",
                0,
                $e
            );
        }
    }
}
