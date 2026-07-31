<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Sitemap\Provider;

use Arris\Database\Connector;
use Arris\SitemapGenerator\Config\Section;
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
    ) {
    }

    public function yieldUrls(): Generator
    {
        $raw = $this->section->raw;

        $statement = $this->connector->query($raw['sql_count_request']);
        $row = $statement->fetch();
        $urlCount = (int)($row[$raw['sql_count_value']] ?? 0);

        $chunksCount = (int)ceil($urlCount / $this->limitUrls);

        if ($chunksCount === 0) {
            return;
        }

        $offset = 0;
        $chunkStart = microtime(true);

        for ($i = 0; $i < $chunksCount; $i++) {
            $query = $raw['sql_data_request'] . " LIMIT {$this->limitUrls} OFFSET {$offset}";
            $rows = $this->connector->query($query)->fetchAll();

            $count = 0;
            foreach ($rows as $rowData) {
                $id = $rowData[$raw['sql_data_id']] ?? null;
                if ($id === null) {
                    continue;
                }

                $lastmod = ($raw['sql_data_lastmod'] === 'NOW()')
                    ? null
                    : ($rowData[$raw['sql_data_lastmod']] ?? null);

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

            $offset += $this->limitUrls;

            if ($i < $chunksCount - 1 && $this->sleepBetweenChunks > 0) {
                $this->messenger?->info("  ...Sleeping for {$this->sleepBetweenChunks} ms.");
                usleep($this->sleepBetweenChunks * 1000);
            }

            $chunkStart = microtime(true);
        }
    }
}
