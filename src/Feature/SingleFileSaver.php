<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Feature;

use Arris\SitemapGenerator\Exception\SitemapGeneratorException;
use Arris\SitemapGenerator\Io\AtomicFile;
use Arris\SitemapGenerator\Sitemap\SitemapFileSaver;
use XMLWriter;

final class SingleFileSaver
{
    private const XML_HEADER = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
        . '<urlset xmlns="' . SitemapFileSaver::SCHEMA . "\">\n";
    private const XML_FOOTER = "</urlset>\n";

    private string $dateFormat;
    private string $buffer = '';
    private int $bufferSize = 0;
    private int $count = 0;
    private bool $isOpen = false;

    public function __construct(
        private readonly string $outputPath,
        private readonly string $domain,
        string $dateFormat = 'iso8601',
        private readonly int $maxLinks = 50000,
        private readonly int $maxSize = 52428800,
    ) {
        if ($this->maxLinks <= 0) {
            throw new SitemapGeneratorException("limit_urls must be positive, got {$this->maxLinks}");
        }
        if ($this->maxSize <= 0) {
            throw new SitemapGeneratorException("limit_bytes must be positive, got {$this->maxSize}");
        }
        $this->dateFormat = SitemapFileSaver::normalizeDateFormat($dateFormat);
    }

    public function push(
        string $location,
        int|string|null $lastmod = null,
        ?string $changefreq = null,
        ?float $priority = null,
    ): void {
        if (!$this->isOpen) {
            $this->start();
        }

        $fragment = $this->buildUrlElement($location, $lastmod, $changefreq, $priority);

        if ($this->count >= $this->maxLinks
            || $this->bufferSize + strlen($fragment) + strlen(self::XML_FOOTER) > $this->maxSize
        ) {
            throw new SitemapGeneratorException(
                "Single-file sitemap exceeds configured limits (urls_per_file={$this->maxLinks}, "
                . "bytes_per_file={$this->maxSize}); disable output.single_file or increase limits"
            );
        }

        $this->count++;
        $this->buffer .= $fragment;
        $this->bufferSize = strlen($this->buffer);
    }

    public function start(): void
    {
        $this->buffer = self::XML_HEADER;
        $this->bufferSize = strlen($this->buffer);
        $this->count = 0;
        $this->isOpen = true;
    }

    public function stop(): void
    {
        if (!$this->isOpen) {
            return;
        }

        $this->buffer .= self::XML_FOOTER;
        AtomicFile::write($this->outputPath, $this->buffer);

        $this->buffer = '';
        $this->bufferSize = 0;
        $this->isOpen = false;
    }

    public function getCount(): int
    {
        return $this->count;
    }

    private function buildUrlElement(
        string $location,
        int|string|null $lastmod,
        ?string $changefreq,
        ?float $priority,
    ): string {
        $w = new XMLWriter();
        $w->openMemory();
        $w->setIndent(false);
        $w->startElement('url');
        SitemapFileSaver::writeLocation(
            $w,
            $this->domain . SitemapFileSaver::encodeLocation($location)
        );
        $w->writeElement('lastmod', SitemapFileSaver::formatDate($lastmod ?? time(), $this->dateFormat));

        if ($changefreq !== null) {
            $w->writeElement('changefreq', $changefreq);
        }
        if ($priority !== null) {
            $w->writeElement('priority', SitemapFileSaver::formatPriority($priority));
        }

        $w->endElement();

        return '  ' . $w->flush(true) . "\n";
    }
}
