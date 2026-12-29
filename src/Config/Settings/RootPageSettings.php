<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config\Settings;

use Arris\SitemapGenerator\Config\GlobalSettings;

final class RootPageSettings
{
    public function __construct(
        public readonly bool $enabled,
        public readonly string $filePrefix,
    ) {
    }

    /**
     * @param array<string, mixed>|null $raw
     */
    public static function fromArray(?array $raw): self
    {
        return new self(
            enabled: $raw !== null && (bool)($raw['enabled'] ?? true),
            filePrefix: $raw !== null
                ? (string)($raw['file_prefix'] ?? GlobalSettings::DEFAULT_ROOT_PAGE_PREFIX)
                : GlobalSettings::DEFAULT_ROOT_PAGE_PREFIX,
        );
    }
}
