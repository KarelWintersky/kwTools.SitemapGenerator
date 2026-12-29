<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Cli;

use Arris\SitemapGenerator\Config\Config;
use Arris\SitemapGenerator\Config\ConfigLoader;
use Arris\SitemapGenerator\Config\ConfigPreflight;
use Arris\SitemapGenerator\Config\ConfigRules;
use Arris\SitemapGenerator\Config\DatabaseSettings;
use Arris\SitemapGenerator\Config\Section;
use Arris\SitemapGenerator\ExampleScheme;
use Arris\SitemapGenerator\Generator;
use Arris\SitemapGenerator\Output\Messenger;
use Arris\SitemapGenerator\Version;
use Arris\Toolkit\CLI\OptionType;
use Arris\Toolkit\CLIConsole;
use Arris\Toolkit\CLIRunner;
use Throwable;

final class Command
{
    /**
     * @param array<int, string> $argv
     */
    public static function run(array $argv): int
    {
        if (PHP_SAPI !== 'cli') {
            fwrite(STDERR, Version::NAME . " can't be launched in browser." . PHP_EOL);
            return 1;
        }

        $argv = self::normalizeArgv($argv);

        $description = "<strong>" . Version::NAME . "</strong> v" . Version::full() . "\n"
            . "Generates XML sitemaps from YAML configuration.\n";

        $hasHelp = self::hasHelpOption($argv);
        $hasExample = self::hasExampleOption($argv);

        if ($hasExample && !$hasHelp) {
            fwrite(STDOUT, ExampleScheme::render() . PHP_EOL . PHP_EOL);
            return 0;
        }

        if (!$hasHelp && !self::hasConfigOption($argv)) {
            CLIConsole::say($description);
            CLIConsole::say("<font color='red'>Error: Missing required option: --config</font>");
            CLIConsole::say('');
            self::renderAvailableOptions();
            return 2;
        }

        $exitCode = 0;
        $runner = self::createRunner($description, $exitCode);

        try {
            $runner->run($argv);
        } catch (Throwable $e) {
            fwrite(STDERR, '[ERROR] ' . $e->getMessage() . PHP_EOL);
            return 1;
        }

        return $exitCode;
    }

    /**
     * Приводит `--option value` к `--option=value` для опций со значением:
     * парсер arris.toolkit.cli-console понимает длинные значения только через `=`.
     *
     * @param array<int, string> $argv
     * @return array<int, string>
     */
    private static function normalizeArgv(array $argv): array
    {
        $valueOptions = ['config', 'sections', 'force-section'];
        $count = count($argv);
        $normalized = [];

        for ($i = 0; $i < $count; $i++) {
            $token = $argv[$i];
            if (is_string($token) && str_starts_with($token, '--')) {
                $name = substr($token, 2);
                if (in_array($name, $valueOptions, true) && $i + 1 < $count) {
                    $next = $argv[$i + 1];
                    if (is_string($next) && $next !== '' && !str_starts_with($next, '-')) {
                        $normalized[] = $token . '=' . $next;
                        $i++;
                        continue;
                    }
                }
            }
            $normalized[] = $token;
        }

        return $normalized;
    }

    /**
     * @param array<int, string> $argv
     */
    private static function hasConfigOption(array $argv): bool
    {
        foreach ($argv as $arg) {
            if ($arg === '--config' || str_starts_with($arg, '--config=')) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<int, string> $argv
     */
    private static function hasExampleOption(array $argv): bool
    {
        return in_array('--example', $argv, true);
    }

    /**
     * @param array<int, string> $argv
     */
    private static function hasHelpOption(array $argv): bool
    {
        foreach ($argv as $arg) {
            if ($arg === '--help' || preg_match('/^-[a-zA-Z]*h/', $arg) === 1) {
                return true;
            }
        }
        return false;
    }

    private static function createRunner(string $description, int &$exitCode): CLIRunner
    {
        $runner = new CLIRunner($description);

        $runner->register(
            'config',
            null,
            'Path to YAML config file',
            OptionType::WithValue,
            null,
            true,
            static function (string $configFile) use ($runner, &$exitCode): void {
                try {
                    $config = ConfigLoader::load($configFile);

                    if ((bool)$runner->get('validate')) {
                        (new ConfigPreflight())->validate($config);
                        self::sayValidationResult(
                            $config,
                            $runner->isVerbose() || $config->global->verbose
                        );
                        $exitCode = 0;
                        return;
                    }

                    $messenger = new Messenger(
                        $config->global->verbose || $runner->isVerbose(),
                        $config->global->logging,
                        $config->global->logFile
                    );

                    $sectionsArg = $runner->get('sections');
                    $sectionsFilter = null;
                    if ($sectionsArg !== null && $sectionsArg !== '') {
                        $sectionsFilter = array_values(array_filter(array_map('trim', explode(',', $sectionsArg))));
                    }

                    $force = (bool)$runner->get('force');

                    $forceSectionsArg = $runner->get('force-section');
                    $forceSections = null;
                    if ($forceSectionsArg !== null && $forceSectionsArg !== '') {
                        $forceSections = array_values(array_filter(array_map('trim', explode(',', $forceSectionsArg))));
                    }

                    $generator = new Generator($config, $messenger, $sectionsFilter, $force, $forceSections);
                    $generator->generate();

                    $exitCode = 0;
                } catch (Throwable $e) {
                    fwrite(STDERR, '[ERROR] ' . $e->getMessage() . PHP_EOL);
                    $exitCode = 1;
                }
            }
        );

        $runner->register(
            'sections',
            null,
            'Comma-separated list of section names to process (default: all)',
            OptionType::WithValue,
            null,
            false
        );

        $runner->register(
            'force',
            null,
            'Force regeneration of selected sections regardless of refresh_interval',
            OptionType::Flag,
            null,
            false
        );

        $runner->register(
            'force-section',
            null,
            'Comma-separated list of section names to force regenerate',
            OptionType::WithValue,
            null,
            false
        );

        $runner->register(
            'validate',
            null,
            'Validate config and exit without generating sitemaps',
            OptionType::Flag,
            null,
            false
        );

        $runner->register(
            'example',
            null,
            'Print full YAML config example with comments and defaults',
            OptionType::Flag,
            null,
            false
        );

        return $runner;
    }

    private static function sayValidationResult(Config $config, bool $verbose): void
    {
        foreach ($config->validationWarnings as $warning) {
            CLIConsole::say("<font color='yellow'>WARNING:</font> {$warning}");
        }

        $names = array_map(static fn(Section $section): string => $section->name, $config->sections);
        $count = count($names);
        $suffix = $count > 0 ? ' (' . implode(', ', $names) . ')' : '';

        CLIConsole::say("<font color='green'>Config OK:</font> {$count} sections{$suffix}");

        if (!$verbose) {
            return;
        }

        $global = $config->global;
        CLIConsole::say('');
        CLIConsole::say('Config file: ' . $config->configPath);
        CLIConsole::say(
            'State file: ' . $global->stateFile
            . (ConfigRules::isStateEnabled($config) ? ' (enabled)' : ' (disabled)')
        );
        CLIConsole::say('Output directory: ' . $global->output->directory);
        CLIConsole::say('Public href: ' . $global->output->publicHref);
        CLIConsole::say('Index file: ' . $global->output->indexFile);
        CLIConsole::say(sprintf('Transactional: %s', $global->transactional));
        CLIConsole::say(
            sprintf(
                'Output: filename_separator=%s gzip=%s date_format=%s single_file=%s',
                $global->output->filenameSeparator,
                $global->output->gzip ? 'true' : 'false',
                $global->output->dateFormat,
                $global->output->singleFile ? 'true' : 'false'
            )
        );
        CLIConsole::say(
            sprintf(
                'Limits: urls_per_file=%d bytes_per_file=%d',
                $global->limits->urlsPerFile,
                $global->limits->bytesPerFile
            )
        );
        CLIConsole::say(
            sprintf(
                'Sleep: between_sections=%d between_chunks=%d',
                $global->sleep->betweenSections,
                $global->sleep->betweenChunks
            )
        );
        CLIConsole::say(
            sprintf(
                'Logging: verbose=%s logging=%s log_file=%s',
                $global->verbose ? 'true' : 'false',
                $global->logging ? 'true' : 'false',
                $global->logFile
            )
        );
        CLIConsole::say(
            sprintf(
                'Root page: enabled=%s file_prefix=%s',
                $global->rootPage->enabled ? 'true' : 'false',
                $global->rootPage->filePrefix
            )
        );

        $databaseFetchMode = $config->database !== null
            ? $config->database->sqlFetchMode
            : DatabaseSettings::DEFAULT_SQL_FETCH_MODE;
        $databaseDriver = $config->database !== null
            ? $config->database->driver
            : DatabaseSettings::DEFAULT_DRIVER;
        CLIConsole::say(
            'Database sql_fetch_mode: ' . $databaseFetchMode
            . ($config->database !== null ? ' (database)' : ' (default)')
        );
        CLIConsole::say(
            sprintf(
                'Defaults: offset=%d, limit=%d, suffix_width=%d, starting_suffix=%d, refresh_interval=%d',
                $global->offset,
                $global->limit,
                $global->suffixWidth,
                $global->startingSuffix,
                $global->refreshInterval
            )
        );

        foreach ($config->sections as $section) {
            if ($section->sql?->fetchMode !== null) {
                $mode = $section->sql->fetchMode;
                $modeSource = 'section';
            } elseif ($config->database !== null) {
                $mode = $config->database->sqlFetchMode;
                $modeSource = 'database';
            } else {
                $mode = DatabaseSettings::DEFAULT_SQL_FETCH_MODE;
                $modeSource = 'default';
            }
            if ($mode === 'auto') {
                $resolved = $databaseDriver === 'pgsql' ? 'chunks' : 'stream';
                $mode = "auto->{$resolved}";
            }

            CLIConsole::say(
                sprintf(
                    "  [%s] source=%s enabled=%s offset=%d limit=%d suffix_width=%d starting_suffix=%d refresh_interval=%d sql_fetch_mode=%s (%s)",
                    $section->name,
                    $section->source,
                    $section->enabled ? '1' : '0',
                    $section->sql !== null && $section->sql->offset !== null ? $section->sql->offset : $global->offset,
                    $section->sql !== null && $section->sql->limit !== null ? $section->sql->limit : $global->limit,
                    $section->suffixWidth ?? $global->suffixWidth,
                    $section->startingSuffix ?? $global->startingSuffix,
                    ConfigRules::effectiveRefreshInterval($config, $section),
                    $mode,
                    $modeSource
                )
            );
        }
    }

    private static function renderAvailableOptions(): void
    {
        $options = [
            ['-h, --help', 'Show this help', false],
            ['-v, --verbose', 'Enable verbose output', false],
            ['    --config=<value>', 'Path to YAML or INI config file', true],
            ['    --sections=<value>', 'Comma-separated list of section names to process (default: all)', false],
            ['    --force', 'Force regeneration of selected sections regardless of refresh_interval', false],
            ['    --force-section=<value>', 'Comma-separated list of section names to force regenerate', false],
            ['    --validate', 'Validate config and exit without generating sitemaps', false],
            ['    --example', 'Print full YAML config example with comments and defaults', false],
        ];

        $maxLength = 0;
        foreach ($options as $option) {
            $maxLength = max($maxLength, strlen($option[0]));
        }
        $padding = $maxLength + 4;

        CLIConsole::say("<font color='green'>Available options:</font>");
        foreach ($options as [$label, $description, $required]) {
            $spaces = str_repeat(' ', $padding - strlen($label));
            $suffix = $required ? " <font color='red'>[required]</font>" : '';
            CLIConsole::say("  <font color='yellow'>{$label}</font>{$spaces}{$description}{$suffix}");
        }
    }
}
