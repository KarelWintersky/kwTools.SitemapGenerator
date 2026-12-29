<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config\Settings;

final class FileSettings
{
    public function __construct(
        public readonly string $path = '',
    ) {
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        return new self(
            path: (string)($raw['path'] ?? ''),
        );
    }
}
