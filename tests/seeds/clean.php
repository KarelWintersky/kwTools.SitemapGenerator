<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

const CLEAN_TABLE = 'articles';

function removeDirectory(string $directory): void
{
    if (!is_dir($directory)) {
        return;
    }
    $items = @scandir($directory);
    if ($items === false) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $directory . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path)) {
            removeDirectory($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($directory);
}

/**
 * @param array<string, mixed> $database
 */
function cleanDatabase(string $driver, array $database): void
{
    $extension = 'pdo_' . $driver;
    if (!extension_loaded($extension)) {
        throw new RuntimeException("PHP extension '{$extension}' is not loaded");
    }

    if ($driver === 'sqlite') {
        $path = (string)($database['hostname'] ?? '');
        if ($path === '' || !is_file($path)) {
            return;
        }
        $pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    } elseif ($driver === 'mysql') {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            (string)($database['hostname'] ?? ''),
            (string)($database['port'] ?? 3306),
            (string)($database['database'] ?? '')
        );
        $pdo = new PDO(
            $dsn,
            (string)($database['username'] ?? ''),
            (string)($database['password'] ?? ''),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
    } else {
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            (string)($database['hostname'] ?? ''),
            (string)($database['port'] ?? 5432),
            (string)($database['database'] ?? '')
        );
        $pdo = new PDO(
            $dsn,
            (string)($database['username'] ?? ''),
            (string)($database['password'] ?? ''),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
    }

    $pdo->exec('DROP TABLE IF EXISTS ' . CLEAN_TABLE);
}

$rootDir = dirname(__DIR__, 2);
$seedsDir = $rootDir . '/.seeds';
$manifestPath = $seedsDir . '/manifest.json';

if (!is_file($manifestPath)) {
    echo 'No .seeds/manifest.json found; nothing to clean.' . PHP_EOL;
    removeDirectory($seedsDir);
    exit(0);
}

$manifest = json_decode((string)file_get_contents($manifestPath), true);
$backends = is_array($manifest) && is_array($manifest['backends'] ?? null) ? $manifest['backends'] : [];

foreach ($backends as $driver => $backend) {
    if (!is_array($backend)) {
        continue;
    }
    $configPath = $backend['config_path'] ?? null;
    if (!is_string($configPath) || !is_file($configPath)) {
        echo "[{$driver}] config not found, skipping database cleanup" . PHP_EOL;
        continue;
    }

    try {
        $config = Yaml::parseFile($configPath);
        $database = is_array($config) && is_array($config['database'] ?? null) ? $config['database'] : [];
        cleanDatabase((string)$driver, $database);
        echo "[{$driver}] table articles dropped" . PHP_EOL;
    } catch (Throwable $e) {
        fwrite(STDERR, "[{$driver}] WARNING: cannot drop table: {$e->getMessage()}" . PHP_EOL);
    }
}

removeDirectory($seedsDir);
echo "Removed {$seedsDir}" . PHP_EOL;
