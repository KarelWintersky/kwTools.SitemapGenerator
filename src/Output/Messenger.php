<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Output;

use Arris\Toolkit\CLIConsole;

final class Messenger
{
    public function __construct(
        private readonly bool $verbose,
    ) {
    }

    public function isVerbose(): bool
    {
        return $this->verbose;
    }

    /**
     * Выводит сообщение. В обычном режиме печатает только `always`-сообщения.
     */
    public function say(string $message, bool $always = false): void
    {
        if ($always || $this->verbose) {
            CLIConsole::say($message);
        }
    }

    public function info(string $message): void
    {
        $this->say($message);
    }

    public function ok(string $message): void
    {
        $this->say("<font color='green'>[OK]</font> {$message}");
    }

    public function warning(string $message): void
    {
        $this->say("<font color='yellow'>[WARNING]</font> {$message}", true);
    }

    public function error(string $message): void
    {
        $this->say("<font color='red'>[ERROR]</font> {$message}", true);
    }
}
