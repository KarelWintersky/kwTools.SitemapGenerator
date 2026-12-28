<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config;

final class DatabaseSettings
{
    public const DEFAULT_DRIVER = 'mysql';
    public const DEFAULT_HOSTNAME = 'localhost';
    public const DEFAULT_PORT = 3306;
    public const DEFAULT_CHARSET = 'utf8mb4';
    public const DEFAULT_CHARSET_COLLATE = 'utf8mb4_unicode_ci';
    public const DEFAULT_SQL_FETCH_MODE = 'auto';

    public function __construct(
        public readonly string $driver,
        public readonly string $hostname,
        public readonly int|string $port,
        public readonly string $username,
        public readonly string $password,
        public readonly string $database,
        public readonly string $charset,
        public readonly string $charsetCollate,
        public readonly string $sqlFetchMode = self::DEFAULT_SQL_FETCH_MODE,
    ) {
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        return new self(
            driver: (string)($raw['driver'] ?? self::DEFAULT_DRIVER),
            hostname: (string)($raw['hostname'] ?? self::DEFAULT_HOSTNAME),
            port: $raw['port'] ?? self::DEFAULT_PORT,
            username: (string)($raw['username'] ?? ''),
            password: (string)($raw['password'] ?? ''),
            database: (string)($raw['database'] ?? ''),
            charset: (string)($raw['charset'] ?? self::DEFAULT_CHARSET),
            charsetCollate: (string)($raw['charset_collate'] ?? self::DEFAULT_CHARSET_COLLATE),
            sqlFetchMode: (string)($raw['sql_fetch_mode'] ?? self::DEFAULT_SQL_FETCH_MODE),
        );
    }
}
