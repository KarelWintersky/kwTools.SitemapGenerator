<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Cli;

use Arris\SitemapGenerator\Config\ConfigLoader;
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

        $description = "<strong>" . Version::NAME . "</strong> v" . Version::VERSION . "\n"
            . "Generates XML sitemaps from YAML configuration.\n";

        if (!self::hasHelpOption($argv) && !self::hasConfigOption($argv)) {
            CLIConsole::say($description);
            CLIConsole::say("<font color='red'>Error: Missing required option: --config</font>");
            CLIConsole::say('');
            self::renderAvailableOptions();
            return 2;
        }

        $exitCode = 0;
        $runner = self::createRunner($description, $exitCode);

        try {
            $runner->run();
        } catch (Throwable $e) {
            fwrite(STDERR, '[ERROR] ' . $e->getMessage() . PHP_EOL);
            return 1;
        }

        return $exitCode;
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

                    $messenger = new Messenger($config->global->logging || $runner->isVerbose(), $config->global->logFile);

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

        return $runner;
    }

    private static function renderAvailableOptions(): void
    {
        $options = [
            ['-h, --help', 'Show this help', false],
            ['-v, --verbose', 'Enable verbose output', false],
            ['    --config=<value>', 'Path to YAML config file', true],
            ['    --sections=<value>', 'Comma-separated list of section names to process (default: all)', false],
            ['    --force', 'Force regeneration of selected sections regardless of refresh_interval', false],
            ['    --force-section=<value>', 'Comma-separated list of section names to force regenerate', false],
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
