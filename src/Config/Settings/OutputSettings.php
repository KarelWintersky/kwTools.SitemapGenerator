<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config\Settings;

use Arris\SitemapGenerator\Config\GlobalSettings;

final class OutputSettings
{
    public function __construct(
        public readonly string $directory,
        public readonly string $publicHref,
        public readonly string $indexFile,
        public readonly string $filenameSeparator,
        public readonly bool $gzip,
        public readonly bool $singleFile,
        public readonly string $dateFormat,
    ) {
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        if (array_key_exists('gzip', $raw)) {
            $gzip = (bool)$raw['gzip'];
        } elseif (array_key_exists('use_gzip', $raw)) {
            $gzip = (bool)$raw['use_gzip'];
        } else {
            $gzip = GlobalSettings::DEFAULT_GZIP;
        }

        return new self(
            directory: (string)($raw['directory'] ?? ''),
            publicHref: (string)($raw['public_href'] ?? ''),
            indexFile: (string)($raw['index_file'] ?? ''),
            filenameSeparator: (string)($raw['filename_separator'] ?? GlobalSettings::DEFAULT_SEPARATOR),
            gzip: $gzip,
            singleFile: (bool)($raw['single_file'] ?? GlobalSettings::DEFAULT_SINGLE_FILE),
            dateFormat: (string)($raw['date_format'] ?? GlobalSettings::DEFAULT_DATE_FORMAT),
        );
    }
}
