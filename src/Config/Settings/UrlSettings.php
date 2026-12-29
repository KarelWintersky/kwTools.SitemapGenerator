<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config\Settings;

use Arris\SitemapGenerator\Config\GlobalSettings;

final class UrlSettings
{
    public function __construct(
        public readonly string $location = '',
        public readonly ?float $priority = null,
        public readonly ?string $changefreq = null,
    ) {
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromArray(array $raw, bool $isCsv): self
    {
        $priority = $raw['priority'] ?? ($isCsv ? null : GlobalSettings::DEFAULT_PRIORITY);
        $changefreq = $raw['changefreq'] ?? ($isCsv ? null : GlobalSettings::DEFAULT_CHANGEFREQ);

        return new self(
            location: (string)($raw['location'] ?? ''),
            priority: $priority !== null ? (float)$priority : null,
            changefreq: $changefreq !== null ? (string)$changefreq : null,
        );
    }
}
