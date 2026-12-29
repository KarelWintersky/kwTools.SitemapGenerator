<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\State;

use Arris\SitemapGenerator\Exception\SitemapGeneratorException;
use Arris\SitemapGenerator\Io\AtomicFile;

final class StateStore
{
    public const VERSION = 2;

    public function __construct(
        private readonly string $path,
    ) {
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function load(): State
    {
        if (!is_file($this->path)) {
            return new State();
        }

        if (!is_readable($this->path)) {
            throw new SitemapGeneratorException("State file is not readable: {$this->path}");
        }

        $contents = file_get_contents($this->path);
        if ($contents === false) {
            throw new SitemapGeneratorException("Cannot read state file: {$this->path}");
        }

        try {
            $raw = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new SitemapGeneratorException(
                "State file `{$this->path}` is corrupted: {$e->getMessage()}",
                0,
                $e
            );
        }

        if (!is_array($raw)) {
            throw new SitemapGeneratorException("State file `{$this->path}` is corrupted: expected JSON object");
        }

        $version = $raw['version'] ?? null;
        if ($version !== self::VERSION) {
            // Старые/несовместимые форматы не ломают запуск: секции просто перегенерируются.
            return new State();
        }

        $sectionsRaw = $raw['sections'] ?? [];
        if (!is_array($sectionsRaw)) {
            throw new SitemapGeneratorException("State file `{$this->path}` is corrupted: 'sections' must be an object");
        }

        $sections = [];
        foreach ($sectionsRaw as $name => $sectionRaw) {
            if (!is_array($sectionRaw)) {
                throw new SitemapGeneratorException(
                    "State file `{$this->path}` is corrupted: section '{$name}' must be an object"
                );
            }
            $sections[(string)$name] = SectionState::fromArray($sectionRaw);
        }

        $database = null;
        if (isset($raw['database'])) {
            if (!is_array($raw['database'])) {
                throw new SitemapGeneratorException("State file `{$this->path}` is corrupted: 'database' must be an object");
            }
            $database = [];
            foreach ($raw['database'] as $key => $value) {
                if (is_scalar($value)) {
                    $database[(string)$key] = (string)$value;
                }
            }
        }

        return new State($sections, $database);
    }

    public function save(State $state): void
    {
        $this->saveTo($this->path, $state);
    }

    public function saveTo(string $path, State $state): void
    {
        $serialized = [];
        foreach ($state->sections as $name => $section) {
            $serialized[$name] = $section->toArray();
        }

        $payloadData = [
            'version' => self::VERSION,
            'sections' => $serialized,
        ];
        if ($state->database !== null) {
            $payloadData['database'] = $state->database;
        }

        $payload = json_encode(
            $payloadData,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );

        AtomicFile::write($path, $payload . "\n");
    }
}
