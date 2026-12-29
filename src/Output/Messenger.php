<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Output;

use Arris\Toolkit\CLIConsole;

final class Messenger
{
    private bool $logWriteErrorReported = false;

    /** @var resource|null */
    private $errorStream;

    /**
     * @param resource|null $errorStream поток для warning/error (по умолчанию STDERR)
     */
    public function __construct(
        private readonly bool $verbose,
        private readonly bool $logging = false,
        private readonly string $logFile = '',
        $errorStream = null,
    ) {
        $this->errorStream = is_resource($errorStream) ? $errorStream : null;
    }

    public function isVerbose(): bool
    {
        return $this->verbose;
    }

    /**
     * Выводит сообщение. В обычном режиме печатает только `always`-сообщения.
     * Запись в лог-файл управляется отдельным флагом logging и не зависит от verbose.
     */
    public function say(string $message, bool $always = false): void
    {
        if ($always || $this->verbose) {
            CLIConsole::say($message);
        }

        if ($this->logging) {
            $this->log('INFO', $message);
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
        $this->writeStderr('WARNING', $message);
        if ($this->logging) {
            $this->log('WARNING', $message);
        }
    }

    public function error(string $message): void
    {
        $this->writeStderr('ERROR', $message);
        if ($this->logging) {
            $this->log('ERROR', $message);
        }
    }

    private function writeStderr(string $level, string $message): void
    {
        $text = trim(strip_tags($message));
        fwrite($this->errorStream ?? STDERR, "[{$level}] {$text}" . PHP_EOL);
    }

    private function log(string $level, string $message): void
    {
        if (!$this->logging || $this->logFile === '') {
            return;
        }

        $directory = dirname($this->logFile);
        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        $text = trim(strip_tags($message));
        if ($text === '') {
            return;
        }

        $line = '[' . date('Y-m-d H:i:s') . "] [{$level}] {$text}" . PHP_EOL;

        if (@file_put_contents($this->logFile, $line, FILE_APPEND | LOCK_EX) === false) {
            if (!$this->logWriteErrorReported) {
                $this->logWriteErrorReported = true;
                fwrite(STDERR, "[WARNING] Cannot write log file: {$this->logFile}" . PHP_EOL);
            }
        }
    }
}
