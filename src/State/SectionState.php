<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\State;

use Arris\SitemapGenerator\Exception\SitemapGeneratorException;

final class SectionState
{
    public const STATUS_OK = 'ok';
    public const STATUS_ERROR = 'error';

    /**
     * @param array<string, mixed> $source
     * @param array<int, array{name: string, urls: int, id_first: string|null, id_last: string|null, ids_md5: string|null}> $files
     */
    public function __construct(
        public readonly string $status,
        public readonly ?string $generatedAt,
        public readonly ?string $nextRunAt,
        public readonly string $configHash,
        public readonly ?string $queryFingerprint,
        public readonly array $source,
        public readonly array $files,
        public readonly int $urlsTotal,
        public readonly ?int $offset = null,
        public readonly ?int $limit = null,
        public readonly ?int $startingSuffix = null,
        public readonly ?string $error = null,
        public readonly ?string $lastErrorAt = null,
        public readonly ?string $lastAttemptAt = null,
    ) {
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        $filesRaw = $raw['files'] ?? [];
        if (!is_array($filesRaw)) {
            throw new SitemapGeneratorException("State entry 'files' must be an array");
        }

        $files = [];
        foreach ($filesRaw as $fileRaw) {
            if (is_string($fileRaw)) {
                // Совместимость с ранним форматом, если попадётся вручную
                $files[] = [
                    'name' => $fileRaw,
                    'urls' => 0,
                    'id_first' => null,
                    'id_last' => null,
                    'ids_md5' => null,
                ];
                continue;
            }
            if (!is_array($fileRaw) || !is_string($fileRaw['name'] ?? null)) {
                throw new SitemapGeneratorException("State entry 'files' must contain file metadata objects");
            }

            $files[] = [
                'name' => $fileRaw['name'],
                'urls' => isset($fileRaw['urls']) && is_numeric($fileRaw['urls']) ? (int)$fileRaw['urls'] : 0,
                'id_first' => self::nullableString($fileRaw['id_first'] ?? null),
                'id_last' => self::nullableString($fileRaw['id_last'] ?? null),
                'ids_md5' => self::nullableString($fileRaw['ids_md5'] ?? null),
            ];
        }

        $source = $raw['source'] ?? [];
        if (!is_array($source)) {
            $source = [];
        }

        return new self(
            status: is_string($raw['status'] ?? null) ? $raw['status'] : self::STATUS_ERROR,
            generatedAt: is_string($raw['generated_at'] ?? null) ? $raw['generated_at'] : null,
            nextRunAt: is_string($raw['next_run_at'] ?? null) ? $raw['next_run_at'] : null,
            configHash: is_string($raw['config_hash'] ?? null) ? $raw['config_hash'] : '',
            queryFingerprint: is_string($raw['query_fingerprint'] ?? null) ? $raw['query_fingerprint'] : null,
            source: $source,
            files: $files,
            urlsTotal: isset($raw['urls_total']) && is_numeric($raw['urls_total']) ? (int)$raw['urls_total'] : 0,
            offset: isset($raw['offset']) && is_numeric($raw['offset']) ? (int)$raw['offset'] : null,
            limit: isset($raw['limit']) && is_numeric($raw['limit']) ? (int)$raw['limit'] : null,
            startingSuffix: isset($raw['starting_suffix']) && is_numeric($raw['starting_suffix'])
                ? (int)$raw['starting_suffix']
                : null,
            error: is_string($raw['error'] ?? null) ? $raw['error'] : null,
            lastErrorAt: is_string($raw['last_error_at'] ?? null) ? $raw['last_error_at'] : null,
            lastAttemptAt: is_string($raw['last_attempt_at'] ?? null) ? $raw['last_attempt_at'] : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'generated_at' => $this->generatedAt,
            'next_run_at' => $this->nextRunAt,
            'config_hash' => $this->configHash,
            'query_fingerprint' => $this->queryFingerprint,
            'source' => $this->source,
            'files' => $this->files,
            'urls_total' => $this->urlsTotal,
            'offset' => $this->offset,
            'limit' => $this->limit,
            'starting_suffix' => $this->startingSuffix,
            'error' => $this->error,
            'last_error_at' => $this->lastErrorAt,
            'last_attempt_at' => $this->lastAttemptAt,
        ];
    }

    public function generatedAtTimestamp(): ?int
    {
        return self::timestamp($this->generatedAt);
    }

    public function nextRunAtTimestamp(): ?int
    {
        return self::timestamp($this->nextRunAt);
    }

    /**
     * @return array<int, string>
     */
    public function fileNames(): array
    {
        return array_map(static fn(array $file): string => $file['name'], $this->files);
    }

    private static function timestamp(?string $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $ts = strtotime($value);
        return $ts === false ? null : $ts;
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_scalar($value)) {
            return (string)$value;
        }
        return null;
    }
}
