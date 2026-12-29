<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Sitemap\Provider;

use Arris\Database\Connector;
use Arris\SitemapGenerator\Config\Section;
use Arris\SitemapGenerator\Config\Settings\SqlSettings;
use Arris\SitemapGenerator\Exception\ConfigException;
use Arris\SitemapGenerator\Exception\SitemapGeneratorException;
use Arris\SitemapGenerator\Output\Messenger;
use Generator;
use PDO;

final class SqlProvider implements DataProviderInterface
{
    public const FETCH_MODE_AUTO = 'auto';
    public const FETCH_MODE_STREAM = 'stream';
    public const FETCH_MODE_CHUNKS = 'chunks';
    public const FETCH_MODES = [self::FETCH_MODE_AUTO, self::FETCH_MODE_STREAM, self::FETCH_MODE_CHUNKS];

    private ?string $driverName = null;

    public function __construct(
        private readonly Connector $connector,
        private readonly Section $section,
        private readonly int $limitUrls,
        private readonly int $sleepBetweenChunks,
        private readonly ?Messenger $messenger = null,
        private readonly int $offset = 0,
        private readonly int $limit = 0,
        private readonly string $fetchMode = self::FETCH_MODE_STREAM,
    ) {
        if ($this->limitUrls <= 0) {
            throw new SitemapGeneratorException("limit_urls must be positive, got {$this->limitUrls}");
        }
        if ($this->offset < 0) {
            throw new SitemapGeneratorException("offset must be >= 0, got {$this->offset}");
        }
        if ($this->limit < 0) {
            throw new SitemapGeneratorException("limit must be >= 0, got {$this->limit}");
        }
        if (!in_array($this->fetchMode, self::FETCH_MODES, true)) {
            throw new SitemapGeneratorException(
                "Unknown sql_fetch_mode '{$this->fetchMode}' (allowed: " . implode(', ', self::FETCH_MODES) . ')'
            );
        }
    }

    public function yieldUrls(): Generator
    {
        $sql = $this->section->sql ?? throw new ConfigException(
            "Section [{$this->section->name}]: missing 'sql' settings"
        );

        $dataRequest = $this->normalizeQuery($sql->dataRequest);

        if (!preg_match('/\border\s+by\b/i', $dataRequest)) {
            throw new ConfigException(
                "Section [{$this->section->name}]: 'sql.data_request' must contain an ORDER BY clause"
            );
        }

        if (preg_match('/\blimit\b/i', $dataRequest)) {
            throw new ConfigException(
                "Section [{$this->section->name}]: 'sql.data_request' must not contain LIMIT"
            );
        }

        $mode = $this->fetchMode;
        if ($mode === self::FETCH_MODE_AUTO) {
            $mode = $this->databaseDriver() === 'pgsql' ? self::FETCH_MODE_CHUNKS : self::FETCH_MODE_STREAM;
        }

        if ($mode === self::FETCH_MODE_CHUNKS) {
            yield from $this->yieldChunked($sql, $dataRequest);
            return;
        }

        yield from $this->yieldStreamed($sql, $dataRequest);
    }

    private function yieldChunked(SqlSettings $sql, string $dataRequest): Generator
    {
        $countRequest = $sql->countRequest;
        $countValue = $sql->countValue;
        if ($countRequest === null || trim($countRequest) === '' || $countValue === null || trim($countValue) === '') {
            throw new SitemapGeneratorException(
                "Section [{$this->section->name}]: missing required option 'sql.count_request'/'sql.count_value'"
            );
        }
        $countRequest = $this->normalizeQuery($countRequest);

        $statement = $this->connector->query($countRequest);
        if ($statement === false) {
            throw new SitemapGeneratorException("Section [{$this->section->name}]: count query failed");
        }

        $row = $statement->fetch();
        if (!is_array($row) || !array_key_exists($countValue, $row)) {
            throw new SitemapGeneratorException(
                "Section [{$this->section->name}]: count query result has no column '{$countValue}'"
            );
        }
        $urlCount = (int)$row[$countValue];

        if ($urlCount <= $this->offset) {
            return;
        }

        $availableCount = $urlCount - $this->offset;
        $sliceCount = $this->limit > 0 ? min($availableCount, $this->limit) : $availableCount;

        if ($sliceCount <= 0) {
            return;
        }

        $chunksCount = (int)ceil($sliceCount / $this->limitUrls);
        $offset = $this->offset;
        $processed = 0;
        $chunkStart = microtime(true);

        for ($i = 0; $i < $chunksCount; $i++) {
            $queryLimit = min($this->limitUrls, $sliceCount - $processed);
            $query = $dataRequest . " LIMIT {$queryLimit} OFFSET {$offset}";
            $dataStatement = $this->connector->query($query);
            if ($dataStatement === false) {
                throw new SitemapGeneratorException("Section [{$this->section->name}]: data query failed");
            }

            $count = 0;
            while (($rowData = $dataStatement->fetch()) !== false) {
                if (!is_array($rowData)) {
                    throw new SitemapGeneratorException(
                        "Section [{$this->section->name}]: unexpected row format from data query"
                    );
                }

                $url = $this->extractRow($sql, $rowData);
                if ($url === null) {
                    continue;
                }

                yield $url;
                $count++;
            }

            $this->logChunk($offset, $count, $chunkStart);

            $offset += $queryLimit;
            $processed += $queryLimit;

            if ($i < $chunksCount - 1 && $this->sleepBetweenChunks > 0) {
                $this->messenger?->info("  ...Sleeping for {$this->sleepBetweenChunks} ms.");
                usleep($this->sleepBetweenChunks * 1000);
            }

            $chunkStart = microtime(true);
        }
    }

    /**
     * Один потоковый запрос без COUNT и OFFSET-чанков: строки читаются по одной.
     */
    private function yieldStreamed(SqlSettings $sql, string $dataRequest): Generator
    {
        $query = $this->buildStreamQuery($dataRequest);
        $unbuffered = $this->enableUnbuffered();

        try {
            $statement = $this->connector->query($query);
            if ($statement === false) {
                throw new SitemapGeneratorException("Section [{$this->section->name}]: data query failed");
            }

            $batchOffset = $this->offset;
            $batchCount = 0;
            $chunkStart = microtime(true);

            try {
                $rowData = $statement->fetch();
                while ($rowData !== false) {
                    if (!is_array($rowData)) {
                        throw new SitemapGeneratorException(
                            "Section [{$this->section->name}]: unexpected row format from data query"
                        );
                    }

                    $url = $this->extractRow($sql, $rowData);
                    if ($url !== null) {
                        yield $url;
                        $batchCount++;
                    }

                    if ($batchCount >= $this->limitUrls) {
                        $this->logChunk($batchOffset, $batchCount, $chunkStart);
                        $batchOffset += $batchCount;
                        $batchCount = 0;
                        $chunkStart = microtime(true);

                        $rowData = $statement->fetch();
                        if ($rowData === false) {
                            break;
                        }

                        if ($this->sleepBetweenChunks > 0) {
                            $this->messenger?->info("  ...Sleeping for {$this->sleepBetweenChunks} ms.");
                            usleep($this->sleepBetweenChunks * 1000);
                        }
                        continue;
                    }

                    $rowData = $statement->fetch();
                }

                if ($batchCount > 0) {
                    $this->logChunk($batchOffset, $batchCount, $chunkStart);
                }
            } finally {
                $statement->closeCursor();
            }
        } finally {
            $this->restoreBuffered($unbuffered);
        }
    }

    /**
     * @param array<mixed> $rowData
     * @return array{0: string, 1: int|string|null, 2: string, 3: null, 4: null}|null
     */
    private function extractRow(SqlSettings $sql, array $rowData): ?array
    {
        if ($sql->dataId === '' || !array_key_exists($sql->dataId, $rowData)) {
            throw new SitemapGeneratorException(
                "Section [{$this->section->name}]: data query result has no column '{$sql->dataId}'"
            );
        }
        $id = $rowData[$sql->dataId];
        if ($id === null) {
            return null;
        }

        if ($sql->dataLastmod === 'NOW()') {
            $lastmod = null;
        } else {
            if ($sql->dataLastmod === '' || !array_key_exists($sql->dataLastmod, $rowData)) {
                throw new SitemapGeneratorException(
                    "Section [{$this->section->name}]: data query result has no column '{$sql->dataLastmod}'"
                );
            }
            $lastmod = $rowData[$sql->dataLastmod];
            if ($lastmod !== null && !is_int($lastmod) && !is_string($lastmod)) {
                $lastmod = (string)$lastmod;
            }
        }

        return [sprintf($this->section->url->location, $id), $lastmod, (string)$id, null, null];
    }

    private function buildStreamQuery(string $dataRequest): string
    {
        if ($this->limit > 0) {
            $query = $dataRequest . " LIMIT {$this->limit}";
            if ($this->offset > 0) {
                $query .= " OFFSET {$this->offset}";
            }
            return $query;
        }

        if ($this->offset > 0) {
            return $dataRequest . match ($this->databaseDriver()) {
                'mysql' => " LIMIT 18446744073709551615 OFFSET {$this->offset}",
                'sqlite' => " LIMIT -1 OFFSET {$this->offset}",
                default => " OFFSET {$this->offset}",
            };
        }

        return $dataRequest;
    }

    private function logChunk(int $offset, int $count, float $chunkStart): void
    {
        $this->messenger?->info(
            '+ Generated sitemap URLs from offset '
            . str_pad((string)$offset, 7, ' ', STR_PAD_LEFT)
            . ' and count '
            . str_pad((string)$count, 7, ' ', STR_PAD_LEFT)
            . '. Consumed time: '
            . round(microtime(true) - $chunkStart, 2)
            . ' sec.'
        );
    }

    private function databaseDriver(): string
    {
        if ($this->driverName === null) {
            try {
                $this->driverName = (string)$this->connector->getAttribute(PDO::ATTR_DRIVER_NAME);
            } catch (\Throwable) {
                $this->driverName = 'unknown';
            }
        }

        return $this->driverName;
    }

    private function enableUnbuffered(): bool
    {
        if ($this->databaseDriver() !== 'mysql' || !defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
            return false;
        }

        try {
            $this->connector->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function restoreBuffered(bool $changed): void
    {
        if (!$changed) {
            return;
        }

        try {
            $this->connector->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        } catch (\Throwable) {
            // соединение всё равно закрывается после генерации
        }
    }

    private function normalizeQuery(string $sql): string
    {
        $sql = trim($sql);
        return rtrim(rtrim($sql, ';'));
    }
}
