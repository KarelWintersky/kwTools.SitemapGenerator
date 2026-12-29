<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config\Settings;

use Arris\SitemapGenerator\Config\ByteSize;
use Arris\SitemapGenerator\Config\GlobalSettings;

final class LimitsSettings
{
    public function __construct(
        public readonly int $urlsPerFile,
        public readonly int $bytesPerFile,
    ) {
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        $bytesPerFile = array_key_exists('bytes_per_file', $raw)
            ? ByteSize::parse($raw['bytes_per_file'], 'limits.bytes_per_file')
            : GlobalSettings::DEFAULT_BYTES_PER_FILE;

        return new self(
            urlsPerFile: (int)($raw['urls_per_file'] ?? GlobalSettings::DEFAULT_URLS_PER_FILE),
            bytesPerFile: $bytesPerFile,
        );
    }
}
