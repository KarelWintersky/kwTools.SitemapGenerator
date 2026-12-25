<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Sitemap\Provider;

use Arris\Database\Connector;
use Arris\SitemapGenerator\Config\Section;
use Arris\SitemapGenerator\Exception\ConfigException;
use Arris\SitemapGenerator\Exception\SitemapGeneratorException;
use Arris\SitemapGenerator\Output\Messenger;
use Generator;

final class SqlProvider implements DataProviderInterface
{
    public function __construct(
        private readonly Connector $connector,
        private readonly Section $section,
        private readonly int $limitUrls,
        private readonly int $sleepBetweenChunks,
        private readonly ?Messenger $messenger = null,
        private readonly int $offset = 0,
        private readonly int $limit = 0,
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
    }

    public function yieldUrls(): Generator
    {
        $raw = $this->section->raw;

        $countRequest = $this->normalizeQuery($raw['sql_count_request']);
        $dataRequest = $this->normalizeQuery($raw['sql_data_request']);

        if (!preg_match('/\border\s+by\b/i', $dataRequest)) {
            throw new ConfigException(
                "Section [{$this->section->name}]: 'sql_data_request' must contain an ORDER BY clause"
            );
        }

        if (preg_match('/\blimit\b/i', $dataRequest)) {
            throw new ConfigException(
                "Section [{$this->section->name}]: 'sql_data_request' must not contain LIMIT"
            );
        }

        $statement = $this->connector->query($countRequest);
        if ($statement === false) {
            throw new SitemapGeneratorException("Section [{$this->section->name}]: count query failed");
        }

        $row = $statement->fetch();
        if (!is_array($row) || !array_key_exists($raw['sql_count_value'], $row)) {
            throw new SitemapGeneratorException(
                "Section [{$this->section->name}]: count query result has no column '{$raw['sql_count_value']}'"
            );
        }
        $urlCount = (int)$row[$raw['sql_count_value']];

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

                if (!array_key_exists($raw['sql_data_id'], $rowData)) {
                    throw new SitemapGeneratorException(
                        "Section [{$this->section->name}]: data query result has no column '{$raw['sql_data_id']}'"
                    );
                }
                $id = $rowData[$raw['sql_data_id']];
                if ($id === null) {
                    continue;
                }

                if ($raw['sql_data_lastmod'] === 'NOW()') {
                    $lastmod = null;
                } else {
                    if (!array_key_exists($raw['sql_data_lastmod'], $rowData)) {
                        throw new SitemapGeneratorException(
                            "Section [{$this->section->name}]: data query result has no column '{$raw['sql_data_lastmod']}'"
                        );
                    }
                    $lastmod = $rowData[$raw['sql_data_lastmod']];
                }

                yield [sprintf($raw['url_location'], $id), $lastmod];
                $count++;
            }

            $this->messenger?->info(
                '+ Generated sitemap URLs from offset '
                . str_pad((string)$offset, 7, ' ', STR_PAD_LEFT)
                . ' and count '
                . str_pad((string)$count, 7, ' ', STR_PAD_LEFT)
                . '. Consumed time: '
                . round(microtime(true) - $chunkStart, 2)
                . ' sec.'
            );

            $offset += $queryLimit;
            $processed += $queryLimit;

            if ($i < $chunksCount - 1 && $this->sleepBetweenChunks > 0) {
                $this->messenger?->info("  ...Sleeping for {$this->sleepBetweenChunks} ms.");
                usleep($this->sleepBetweenChunks * 1000);
            }

            $chunkStart = microtime(true);
        }
    }

    private function normalizeQuery(string $sql): string
    {
        $sql = trim($sql);
        return rtrim(rtrim($sql, ';'));
    }
}
