<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config;

use Arris\SitemapGenerator\Config\Settings\LimitsSettings;
use Arris\SitemapGenerator\Config\Settings\OutputSettings;
use Arris\SitemapGenerator\Config\Settings\RootPageSettings;
use Arris\SitemapGenerator\Config\Settings\SleepSettings;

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
    public const DEFAULT_TRANSACTIONAL = 'none';
    public const TRANSACTIONAL_VALUES = ['none', 'partial', 'full'];

    public function __construct(
        public readonly string $href,
        public readonly bool $verbose,
        public readonly bool $logging,
        public readonly string $logFile,
        public readonly string $stateFile,
        public readonly bool $stateFileExplicit,
        public readonly OutputSettings $output,
        public readonly LimitsSettings $limits,
        public readonly SleepSettings $sleep,
        public readonly RootPageSettings $rootPage,
        public readonly int $suffixWidth,
        public readonly int $offset,
        public readonly int $limit,
        public readonly int $startingSuffix,
        public readonly int $refreshInterval,
        public readonly string $transactional = self::DEFAULT_TRANSACTIONAL,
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

        $transactional = $global['transactional'] ?? self::DEFAULT_TRANSACTIONAL;
        if (is_bool($transactional)) {
            $transactional = $transactional ? 'full' : 'none';
        }

        return new self(
            href: (string)($global['href'] ?? ''),
            verbose: (bool)($global['verbose'] ?? self::DEFAULT_VERBOSE),
            logging: (bool)($global['logging'] ?? self::DEFAULT_LOGGING),
            logFile: (string)($global['log_file'] ?? ''),
            stateFile: $stateFile,
            stateFileExplicit: $stateFileExplicit,
            output: OutputSettings::fromArray($output),
            limits: LimitsSettings::fromArray($limits),
            sleep: SleepSettings::fromGlobalArray($sleep),
            rootPage: RootPageSettings::fromArray($rootPage),
            suffixWidth: (int)($global['suffix_width'] ?? self::DEFAULT_SUFFIX_WIDTH),
            offset: (int)($global['offset'] ?? self::DEFAULT_OFFSET),
            limit: (int)($global['limit'] ?? self::DEFAULT_LIMIT),
            startingSuffix: (int)($global['starting_suffix'] ?? self::DEFAULT_STARTING_SUFFIX),
            refreshInterval: $refreshInterval,
            transactional: (string)$transactional,
        );
    }

    public function isIso8601(): bool
    {
        return $this->output->dateFormat === self::DATE_FORMAT_ISO8601;
    }
}
