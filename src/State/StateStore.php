<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\State;

use Arris\SitemapGenerator\Exception\SitemapGeneratorException;
use Arris\SitemapGenerator\Io\AtomicFile;

final class StateStore
{
    public const VERSION = 1;

    public function __construct(
        private readonly string $path,
    ) {
    }

    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * @return array<string, SectionState>
     */
    public function load(): array
    {
        if (!is_file($this->path)) {
            return [];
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

        $version = $raw['version'] ?? self::VERSION;
        if ($version !== self::VERSION) {
            throw new SitemapGeneratorException(
                "Unsupported state file version in `{$this->path}`: " . (string)$version
            );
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

        return $sections;
    }

    /**
     * @param array<string, SectionState> $sections
     */
    public function save(array $sections): void
    {
        $serialized = [];
        foreach ($sections as $name => $section) {
            $serialized[$name] = $section->toArray();
        }

        $payload = json_encode(
            [
                'version' => self::VERSION,
                'sections' => $serialized,
            ],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );

        AtomicFile::write($this->path, $payload . "\n");
    }
}
