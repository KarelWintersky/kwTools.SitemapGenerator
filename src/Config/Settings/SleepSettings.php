<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config\Settings;

final class SleepSettings
{
    public function __construct(
        public readonly ?int $betweenSections = null,
        public readonly ?int $betweenChunks = null,
    ) {
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        return new self(
            betweenSections: isset($raw['between_sections']) ? (int)$raw['between_sections'] : null,
            betweenChunks: isset($raw['between_chunks']) ? (int)$raw['between_chunks'] : null,
        );
    }

    /**
     * Глобальные паузы: отсутствующие значения равны 0.
     *
     * @param array<string, mixed> $raw
     */
    public static function fromGlobalArray(array $raw): self
    {
        return new self(
            betweenSections: (int)($raw['between_sections'] ?? 0),
            betweenChunks: (int)($raw['between_chunks'] ?? 0),
        );
    }
}
