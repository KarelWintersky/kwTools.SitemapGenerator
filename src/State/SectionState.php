<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\State;

use Arris\SitemapGenerator\Exception\SitemapGeneratorException;

final class SectionState
{
    public const STATUS_OK = 'ok';
    public const STATUS_ERROR = 'error';

    /**
     * @param array<int, string> $files
     */
    public function __construct(
        public readonly string $status,
        public readonly ?string $generatedAt,
        public readonly ?string $nextRunAt,
        public readonly string $configHash,
        public readonly array $files,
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
        $files = $raw['files'] ?? [];
        if (!is_array($files)) {
            throw new SitemapGeneratorException("State entry 'files' must be an array");
        }

        $normalizedFiles = [];
        foreach ($files as $file) {
            if (!is_string($file)) {
                throw new SitemapGeneratorException("State entry 'files' must contain strings");
            }
            $normalizedFiles[] = $file;
        }

        return new self(
            status: is_string($raw['status'] ?? null) ? $raw['status'] : self::STATUS_ERROR,
            generatedAt: is_string($raw['generated_at'] ?? null) ? $raw['generated_at'] : null,
            nextRunAt: is_string($raw['next_run_at'] ?? null) ? $raw['next_run_at'] : null,
            configHash: is_string($raw['config_hash'] ?? null) ? $raw['config_hash'] : '',
            files: $normalizedFiles,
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
            'files' => $this->files,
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

    private static function timestamp(?string $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $ts = strtotime($value);
        return $ts === false ? null : $ts;
    }
}
