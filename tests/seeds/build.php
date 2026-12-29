<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

const SEED_BATCH_SIZE = 1000;
const SEED_DEFAULT_COUNT = 100000;
const SEED_TABLE = 'articles';
const SEED_DRIVERS = ['mysql', 'pgsql', 'sqlite'];

/**
 * @return never
 */
function fail(string $message): void
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

/**
 * @param array<string, mixed> $config
 */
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

function isAbsolutePath(string $path): bool
{
    return str_starts_with($path, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $path) === 1;
}

/**
 * @param array<string, mixed> $block
 */
function requireString(array $block, string $key, string $driver): string
{
    $value = $block[$key] ?? null;
    if (!is_string($value) || trim($value) === '') {
        throw new RuntimeException("{$driver}: missing or empty '{$key}'");
    }
    return $value;
}

/**
 * @param array<string, mixed> $block
 */
function requirePort(array $block, string $key, int $default, string $driver): int
{
    $value = $block[$key] ?? $default;
    if (!is_numeric($value)) {
        throw new RuntimeException("{$driver}: '{$key}' must be numeric");
    }
    return (int)$value;
}

/**
 * @param array<string, mixed> $block
 */
function requireCount(array $block, string $driver): int
{
    $value = $block['count'] ?? SEED_DEFAULT_COUNT;
    if (!is_numeric($value) || (int)$value <= 0) {
        throw new RuntimeException("{$driver}: 'count' must be a positive integer");
    }
    return (int)$value;
}

/**
 * @return array<string, string>
 */
function pdoDsn(string $driver, array $block, string $baseDir): array
{
    if ($driver === 'sqlite') {
        $path = isset($block['path']) && is_string($block['path']) && trim($block['path']) !== ''
            ? $block['path']
            : '.seeds/sqlite.sqlite';
        if (!isAbsolutePath($path)) {
            $path = rtrim($baseDir, '/\\') . '/' . $path;
        }
        $directory = dirname($path);
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException("Cannot create SQLite directory: {$directory}");
        }
        return ['dsn' => 'sqlite:' . $path, 'username' => '', 'password' => '', 'path' => $path];
    }

    $host = requireString($block, 'host', $driver);
    $database = requireString($block, 'database', $driver);
    $username = requireString($block, 'username', $driver);
    $password = (string)($block['password'] ?? '');

    if ($driver === 'mysql') {
        $port = requirePort($block, 'port', 3306, $driver);
        return [
            'dsn' => "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
            'username' => $username,
            'password' => $password,
        ];
    }

    $port = requirePort($block, 'port', 5432, $driver);
    return [
        'dsn' => "pgsql:host={$host};port={$port};dbname={$database}",
        'username' => $username,
        'password' => $password,
    ];
}

function createArticlesTable(PDO $pdo): void
{
    $pdo->exec('DROP TABLE IF EXISTS ' . SEED_TABLE);
    $pdo->exec(
        'CREATE TABLE ' . SEED_TABLE . ' ('
        . 'id BIGINT PRIMARY KEY, '
        . 'cdate TIMESTAMP NOT NULL, '
        . 'lastmod TIMESTAMP NOT NULL, '
        . 'date_add DATE NOT NULL, '
        . 'actual SMALLINT NOT NULL, '
        . 's_hidden SMALLINT NOT NULL, '
        . 's_draft SMALLINT NOT NULL, '
        . 'url VARCHAR(255) NOT NULL'
        . ')'
    );
}

/**
 * @return array{0: string, 1: string, 2: string, 3: int, 4: int, 5: int, 6: string}
 */
function seedRow(int $i): array
{
    $timestamp = 1704067200 + $i * 60; // 2024-01-01 00:00:00 UTC + i минут
    $cdate = gmdate('Y-m-d H:i:s', $timestamp);
    $lastmod = gmdate('Y-m-d H:i:s', $timestamp + 3600);

    return [
        $i,
        $cdate,
        $lastmod,
        gmdate('Y-m-d', $timestamp),
        $i % 5 === 0 ? 0 : 1,
        $i % 10 === 0 ? 1 : 0,
        $i % 15 === 0 ? 1 : 0,
        'article-' . $i,
    ];
}

function insertSeedRows(PDO $pdo, string $driver, int $count): void
{
    $batchSize = min(SEED_BATCH_SIZE, $count);
    $columns = 8;
    $rowPlaceholder = '(' . implode(',', array_fill(0, $columns, '?')) . ')';
    $step = max($batchSize, (int)ceil($count / 20));

    echo "[{$driver}] articles: inserting {$count} rows (batch {$batchSize})..." . PHP_EOL;

    $pdo->beginTransaction();
    try {
        $inserted = 0;
        $nextProgress = min($count, $step);

        for ($batchStart = 1; $batchStart <= $count; $batchStart += $batchSize) {
            $batchEnd = min($count, $batchStart + $batchSize - 1);
            $batchCount = $batchEnd - $batchStart + 1;
            $sql = 'INSERT INTO ' . SEED_TABLE
                . ' (id, cdate, lastmod, date_add, actual, s_hidden, s_draft, url) VALUES '
                . implode(',', array_fill(0, $batchCount, $rowPlaceholder));
            $statement = $pdo->prepare($sql);

            $params = [];
            for ($i = $batchStart; $i <= $batchEnd; $i++) {
                foreach (seedRow($i) as $value) {
                    $params[] = $value;
                }
            }
            $statement->execute($params);

            $inserted = $batchEnd;
            if ($inserted >= $nextProgress || $inserted === $count) {
                $percent = (int)floor($inserted * 100 / $count);
                echo "[{$driver}] articles: {$inserted}/{$count} ({$percent}%)" . PHP_EOL;
                $nextProgress = min($count, $nextProgress + $step);
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * @return array<string, mixed>
 */
function buildSitemapConfig(
    string $driver,
    array $block,
    string $baseDir,
    string $driverDir,
    int $count,
): array {
    $sitemapDir = $driverDir . '/sitemaps';
    $stateFile = $driverDir . '/.state.json';
    $outputDirectory = $sitemapDir . '/';

    if ($driver === 'sqlite') {
        $dsn = pdoDsn($driver, $block, $baseDir);
        $database = [
            'driver' => 'sqlite',
            'hostname' => $dsn['path'],
        ];
    } elseif ($driver === 'mysql') {
        $database = [
            'driver' => 'mysql',
            'hostname' => requireString($block, 'host', $driver),
            'port' => requirePort($block, 'port', 3306, $driver),
            'database' => requireString($block, 'database', $driver),
            'username' => requireString($block, 'username', $driver),
            'password' => (string)($block['password'] ?? ''),
        ];
    } else {
        $database = [
            'driver' => 'pgsql',
            'hostname' => requireString($block, 'host', $driver),
            'port' => requirePort($block, 'port', 5432, $driver),
            'database' => requireString($block, 'database', $driver),
            'username' => requireString($block, 'username', $driver),
            'password' => (string)($block['password'] ?? ''),
        ];
    }
    $database['sql_fetch_mode'] = 'auto';

    $config = [
        'global' => [
            'href' => 'http://example.test/',
            'verbose' => false,
            'logging' => false,
            'state_file' => $stateFile,
            'refresh_interval' => '24h',
            'transactional' => 'full',
        ],
        'output' => [
            'directory' => $outputDirectory,
            'public_href' => 'http://example.test/sitemaps/',
            'index_file' => '$sitemap.xml',
            'filename_separator' => '-',
            'gzip' => false,
            'date_format' => 'iso8601',
        ],
        'limits' => [
            'urls_per_file' => min(1000, $count),
            'bytes_per_file' => '50m',
        ],
        'database' => $database,
        'sections' => [
            'articles_all' => [
                'source' => 'sql',
                'radical' => 'articles_all',
                'url' => ['location' => 'articles/all/%s/'],
                'sql' => [
                    'limit' => min(3000, $count),
                    'count_request' => 'SELECT COUNT(id) AS cnt FROM articles WHERE actual = 1',
                    'count_value' => 'cnt',
                    'data_request' => 'SELECT id, lastmod FROM articles WHERE actual = 1 ORDER BY id',
                    'data_id' => 'id',
                    'data_lastmod' => 'lastmod',
                ],
            ],
            'articles_visible' => [
                'source' => 'sql',
                'radical' => 'articles_visible',
                'url' => ['location' => 'articles/visible/%s/'],
                'sql' => [
                    'fetch_mode' => 'chunks',
                    'offset' => min(100, max(0, $count - 1)),
                    'limit' => min(250, $count),
                    'count_request' => 'SELECT COUNT(id) AS cnt FROM articles WHERE s_hidden = 0 AND s_draft = 0',
                    'count_value' => 'cnt',
                    'data_request' => 'SELECT id, lastmod FROM articles WHERE s_hidden = 0 AND s_draft = 0 ORDER BY id',
                    'data_id' => 'id',
                    'data_lastmod' => 'lastmod',
                ],
            ],
            'articles_recent' => [
                'source' => 'sql',
                'radical' => 'articles_recent',
                'url' => ['location' => 'articles/recent/%s/'],
                'sql' => [
                    'fetch_mode' => 'stream',
                    'limit' => min(2000, $count),
                    'data_request' => "SELECT id, lastmod FROM articles WHERE date_add >= '2024-02-01' ORDER BY id",
                    'data_id' => 'id',
                    'data_lastmod' => 'lastmod',
                ],
            ],
        ],
    ];

    return $config;
}

/**
 * @return array<string, array{expected_urls: int, expected_files: int, fetch_mode: string}>
 */
function expectedSections(string $driver, int $count, int $urlsPerFile): array
{
    $actualCount = $count - intdiv($count, 5);
    $visibleCount = $count - intdiv($count, 10) - intdiv($count, 15) + intdiv($count, 30);
    $recentCount = max(0, $count - 743);

    $allLimit = min(3000, $count);
    $visibleOffset = min(100, max(0, $count - 1));
    $visibleLimit = min(250, $count);
    $recentLimit = min(2000, $count);

    $allExpected = min($allLimit, $actualCount);
    $visibleExpected = min($visibleLimit, max(0, $visibleCount - $visibleOffset));
    $recentExpected = min($recentLimit, $recentCount);

    return [
        'articles_all' => [
            'expected_urls' => $allExpected,
            'expected_files' => (int)ceil($allExpected / $urlsPerFile),
            'fetch_mode' => $driver === 'pgsql' ? 'chunks' : 'stream',
        ],
        'articles_visible' => [
            'expected_urls' => $visibleExpected,
            'expected_files' => (int)ceil($visibleExpected / $urlsPerFile),
            'fetch_mode' => 'chunks',
        ],
        'articles_recent' => [
            'expected_urls' => $recentExpected,
            'expected_files' => (int)ceil($recentExpected / $urlsPerFile),
            'fetch_mode' => 'stream',
        ],
    ];
}

$options = getopt('', ['config:']);
$configArg = $options['config'] ?? 'make_seed.yaml';
$configPath = is_string($configArg) ? $configArg : 'make_seed.yaml';

if (!is_file($configPath)) {
    fail(
        "Config file not found: {$configPath}\n"
        . 'Copy make_seed.yaml.example to make_seed.yaml, fill database credentials and run `make make_seeds`.'
    );
}

$realConfigPath = realpath($configPath);
$configDir = dirname($realConfigPath !== false ? $realConfigPath : $configPath);
$seedsDir = $configDir . '/.seeds';

try {
    $raw = Yaml::parseFile($configPath);
} catch (Throwable $e) {
    fail("Cannot parse {$configPath}: {$e->getMessage()}");
}
if (!is_array($raw)) {
    fail("Config file {$configPath} must be a YAML mapping");
}

if (!is_dir($seedsDir) && !@mkdir($seedsDir, 0775, true) && !is_dir($seedsDir)) {
    fail("Cannot create directory: {$seedsDir}");
}

$manifestPath = $seedsDir . '/manifest.json';
@unlink($manifestPath);
$manifest = [
    'generated_at' => date('c'),
    'backends' => [],
];
$successCount = 0;
$failed = [];

foreach (SEED_DRIVERS as $driver) {
    $block = $raw[$driver] ?? null;
    if (!is_array($block)) {
        continue;
    }
    if (!(bool)($block['enabled'] ?? false)) {
        echo "[{$driver}] skipped (disabled)" . PHP_EOL;
        continue;
    }

    try {
        $extension = 'pdo_' . $driver;
        if (!extension_loaded($extension)) {
            throw new RuntimeException("PHP extension '{$extension}' is not loaded");
        }

        $count = requireCount($block, $driver);

        $driverDir = $seedsDir . '/' . $driver;
        removeDirectory($driverDir);
        if (!@mkdir($driverDir, 0775, true) && !is_dir($driverDir)) {
            throw new RuntimeException("Cannot create directory: {$driverDir}");
        }

        $dsn = pdoDsn($driver, $block, $configDir);
        $pdo = new PDO($dsn['dsn'], $dsn['username'], $dsn['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        createArticlesTable($pdo);
        insertSeedRows($pdo, $driver, $count);
        echo "[{$driver}] articles: {$count} rows inserted" . PHP_EOL;

        $urlsPerFile = min(1000, $count);
        $config = buildSitemapConfig($driver, $block, $configDir, $driverDir, $count);
        $sitemapConfigPath = $driverDir . '/config.yaml';
        file_put_contents(
            $sitemapConfigPath,
            "# Generated by tests/seeds/build.php — do not edit\n"
            . Yaml::dump($config, 10, 2)
        );

        $manifest['backends'][$driver] = [
            'driver' => $driver,
            'config_path' => $sitemapConfigPath,
            'output_dir' => $driverDir . '/sitemaps',
            'state_file' => $driverDir . '/.state.json',
            'count' => $count,
            'table' => SEED_TABLE,
            'urls_per_file' => $urlsPerFile,
            'sections' => expectedSections($driver, $count, $urlsPerFile),
        ];

        echo "[{$driver}] config written: {$sitemapConfigPath}" . PHP_EOL;
        $successCount++;
    } catch (Throwable $e) {
        $failed[] = $driver;
        fwrite(STDERR, "[{$driver}] ERROR: {$e->getMessage()}" . PHP_EOL);
    }
}

file_put_contents(
    $manifestPath,
    json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL
);

if ($successCount > 0) {
    echo PHP_EOL . "Seeds ready ({$successCount} backend(s)), manifest: {$manifestPath}" . PHP_EOL;
    echo 'Для запуска интеграционных тестов выполните: make test_seeds' . PHP_EOL;
    echo 'Для очистки временных данных: make clean_seeds' . PHP_EOL;
}

if ($failed !== []) {
    fwrite(STDERR, 'Failed backends: ' . implode(', ', $failed) . PHP_EOL);
    exit(1);
}

if ($successCount === 0) {
    echo 'No enabled backends found. Enable at least one in make_seed.yaml.' . PHP_EOL;
}
