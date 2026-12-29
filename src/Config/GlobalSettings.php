<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config;

final class GlobalSettings
{
    public const DEFAULT_URLS_PER_FILE = 50000;
    public const DEFAULT_BYTES_PER_FILE = 52428800;
    public const DEFAULT_CHANGEFREQ = 'never';
    public const DEFAULT_PRIORITY = 0.5;
    public const DEFAULT_SEPARATOR = '-';
    public const DEFAULT_DATE_FORMAT = 'iso8601';
    public const DATE_FORMAT_ISO8601 = 'iso8601';
    public const DEFAULT_SUFFIX_WIDTH = 0;
    public const DEFAULT_OFFSET = 0;
    public const DEFAULT_LIMIT = 0;
    public const DEFAULT_STARTING_SUFFIX = 1;
    public const DEFAULT_REFRESH_INTERVAL = 0;
    public const DEFAULT_ROOT_PAGE_PREFIX = 'root';
    public const DEFAULT_VERBOSE = false;
    public const DEFAULT_LOGGING = false;
    public const DEFAULT_GZIP = true;
    public const DEFAULT_SLEEP = 0;
    public const DEFAULT_SINGLE_FILE = false;

    public function __construct(
        public readonly string $href,
        public readonly bool $verbose,
        public readonly bool $logging,
        public readonly string $logFile,
        public readonly string $stateFile,
        public readonly bool $stateFileExplicit,
        public readonly string $outputDirectory,
        public readonly string $outputPublicHref,
        public readonly string $outputIndexFile,
        public readonly string $outputFilenameSeparator,
        public readonly bool $outputGzip,
        public readonly bool $outputSingleFile,
        public readonly string $outputDateFormat,
        public readonly int $urlsPerFile,
        public readonly int $bytesPerFile,
        public readonly int $sleepBetweenSections,
        public readonly int $sleepBetweenChunks,
        public readonly int $suffixWidth,
        public readonly int $offset,
        public readonly int $limit,
        public readonly int $startingSuffix,
        public readonly int $refreshInterval,
        public readonly bool $rootPageEnabled,
        public readonly string $rootPageFilePrefix,
    ) {
    }

    /**
     * @param array<string, mixed> $raw полный сырой конфиг (top-level секции global, output, limits, sleep, root_page)
     */
    public static function fromArray(array $raw, string $configFile = ''): self
    {
        /** @var array<string, mixed> $global */
        $global = is_array($raw['global'] ?? null) ? $raw['global'] : [];
        /** @var array<string, mixed> $output */
        $output = is_array($raw['output'] ?? null) ? $raw['output'] : [];
        /** @var array<string, mixed> $limits */
        $limits = is_array($raw['limits'] ?? null) ? $raw['limits'] : [];
        /** @var array<string, mixed> $sleep */
        $sleep = is_array($raw['sleep'] ?? null) ? $raw['sleep'] : [];
        /** @var array<string, mixed>|null $rootPage */
        $rootPage = isset($raw['root_page']) && is_array($raw['root_page']) ? $raw['root_page'] : null;

        $stateFile = (string)($global['state_file'] ?? '');
        $stateFileExplicit = $stateFile !== '';
        if ($stateFile === '' && $configFile !== '') {
            $stateFile = $configFile . '.state.json';
        } elseif ($stateFile !== '' && str_contains($stateFile, '$') && $configFile !== '') {
            $stateFile = str_replace('$', dirname($configFile), $stateFile);
        }

        $refreshInterval = isset($global['refresh_interval'])
            ? Duration::parse($global['refresh_interval'], 'global.refresh_interval')
            : self::DEFAULT_REFRESH_INTERVAL;

        if (array_key_exists('gzip', $output)) {
            $gzip = (bool)$output['gzip'];
        } elseif (array_key_exists('use_gzip', $output)) {
            $gzip = (bool)$output['use_gzip'];
        } else {
            $gzip = self::DEFAULT_GZIP;
        }

        $bytesPerFile = array_key_exists('bytes_per_file', $limits)
            ? ByteSize::parse($limits['bytes_per_file'], 'limits.bytes_per_file')
            : self::DEFAULT_BYTES_PER_FILE;

        return new self(
            href: (string)($global['href'] ?? ''),
            verbose: (bool)($global['verbose'] ?? self::DEFAULT_VERBOSE),
            logging: (bool)($global['logging'] ?? self::DEFAULT_LOGGING),
            logFile: (string)($global['log_file'] ?? ''),
            stateFile: $stateFile,
            stateFileExplicit: $stateFileExplicit,
            outputDirectory: (string)($output['directory'] ?? ''),
            outputPublicHref: (string)($output['public_href'] ?? ''),
            outputIndexFile: (string)($output['index_file'] ?? ''),
            outputFilenameSeparator: (string)($output['filename_separator'] ?? self::DEFAULT_SEPARATOR),
            outputGzip: $gzip,
            outputSingleFile: (bool)($output['single_file'] ?? self::DEFAULT_SINGLE_FILE),
            outputDateFormat: (string)($output['date_format'] ?? self::DEFAULT_DATE_FORMAT),
            urlsPerFile: (int)($limits['urls_per_file'] ?? self::DEFAULT_URLS_PER_FILE),
            bytesPerFile: $bytesPerFile,
            sleepBetweenSections: (int)($sleep['between_sections'] ?? self::DEFAULT_SLEEP),
            sleepBetweenChunks: (int)($sleep['between_chunks'] ?? self::DEFAULT_SLEEP),
            suffixWidth: (int)($global['suffix_width'] ?? self::DEFAULT_SUFFIX_WIDTH),
            offset: (int)($global['offset'] ?? self::DEFAULT_OFFSET),
            limit: (int)($global['limit'] ?? self::DEFAULT_LIMIT),
            startingSuffix: (int)($global['starting_suffix'] ?? self::DEFAULT_STARTING_SUFFIX),
            refreshInterval: $refreshInterval,
            rootPageEnabled: $rootPage !== null && (bool)($rootPage['enabled'] ?? true),
            rootPageFilePrefix: $rootPage !== null
                ? (string)($rootPage['file_prefix'] ?? self::DEFAULT_ROOT_PAGE_PREFIX)
                : self::DEFAULT_ROOT_PAGE_PREFIX,
        );
    }

    public function isIso8601(): bool
    {
        return $this->outputDateFormat === self::DATE_FORMAT_ISO8601;
    }
}
