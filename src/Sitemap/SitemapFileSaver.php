<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Sitemap;

use XMLWriter;

final class SitemapFileSaver
{
    public const SCHEMA = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    private ?XMLWriter $xmlw = null;

    private string $storagePath;
    private string $domain;
    private string $name;
    private string $separator;

    private ?float $defaultPriority;
    private ?string $defaultChangefreq;

    private bool $useGzip;
    private int $maxBufferSize;
    private int $maxLinksCount;
    private string $dateFormat;

    private int $currentFileNumber = 0;
    private int $currentFileLinksCount = 0;

    private string $buffer = '';
    private int $bufferSize = 0;

    /** @var array<int, string> */
    private array $filesIndex = [];

    /**
     * @param string $storagePath путь к каталогу файлов sitemap
     * @param string $domain      домен с финальным слэшем
     * @param string $name        корень имени файлов карты (обычно имя секции)
     * @param string $separator   разделитель между корнем имени и номером файла
     * @param float  $priority    приоритет ссылок по умолчанию
     * @param string $changefreq  частота обновления по умолчанию
     * @param bool   $useGzip     использовать ли gzip-сжатие
     * @param int    $maxSize     максимальный размер файла в байтах
     * @param int    $maxLinks    максимальное количество ссылок в файле
     * @param string $dateFormatType 'iso8601' | иное => Y-m-d
     */
    public function __construct(
        string $storagePath,
        string $domain,
        string $name,
        string $separator = '-',
        float $priority = 0.5,
        string $changefreq = 'never',
        bool $useGzip = true,
        int $maxSize = 50000000,
        int $maxLinks = 50000,
        string $dateFormatType = 'iso8601',
    ) {
        $this->storagePath = rtrim($storagePath, '/\\') . '/';
        $this->domain = $domain;
        $this->name = $name;
        $this->separator = $separator;
        $this->defaultPriority = $priority ? $priority : null;
        $this->defaultChangefreq = $changefreq ? $changefreq : null;
        $this->useGzip = $useGzip;
        $this->maxBufferSize = $maxSize;
        $this->maxLinksCount = $maxLinks;
        $this->dateFormat = ($dateFormatType === 'iso8601') ? 'c' : 'Y-m-d';
    }

    /**
     * Добавляет ссылку в sitemap.
     *
     * @param string        $location локейшен от корня сайта (без домена)
     * @param int|string|null $lastmod  unix-таймштамп, строковая дата или null (=> текущее время)
     */
    public function push(string $location, int|string|null $lastmod = null): void
    {
        if (!$this->xmlw instanceof XMLWriter) {
            $this->start();
        }

        if ($this->bufferSize >= $this->maxBufferSize || $this->currentFileLinksCount >= $this->maxLinksCount) {
            $this->stop();
            $this->start();
        }

        $this->currentFileLinksCount++;

        $this->xmlw->startElement('url');
        $this->xmlw->writeElement('loc', $this->domain . $location);

        $this->xmlw->writeElement('lastmod', self::formatDate($lastmod ?? time(), $this->dateFormat));

        if ($this->defaultChangefreq !== null) {
            $this->xmlw->writeElement('changefreq', $this->defaultChangefreq);
        }

        if ($this->defaultPriority !== null) {
            $this->xmlw->writeElement('priority', (string)$this->defaultPriority);
        }

        $this->xmlw->endElement();

        $this->buffer .= $this->xmlw->flush(true);
        $this->bufferSize = strlen($this->buffer);
    }

    /**
     * Запускает генерацию нового файла карты.
     */
    public function start(): void
    {
        $this->xmlw = new XMLWriter();
        $this->xmlw->openMemory();
        $this->xmlw->startDocument('1.0', 'UTF-8');
        $this->xmlw->setIndent(true);
        $this->xmlw->startElement('urlset');
        $this->xmlw->writeAttribute('xmlns', self::SCHEMA);

        $this->buffer = $this->xmlw->flush(true);
        $this->bufferSize = strlen($this->buffer);

        $this->currentFileNumber++;
        $this->currentFileLinksCount = 0;
    }

    /**
     * Завершает текущий файл, пишет его на диск и добавляет в индекс.
     */
    public function stop(): void
    {
        if (!$this->xmlw instanceof XMLWriter) {
            $this->start();
        }

        $this->xmlw->fullEndElement();
        $this->xmlw->endDocument();
        $this->buffer .= $this->xmlw->flush(true);
        $this->bufferSize = strlen($this->buffer);

        $filename = $this->name . $this->separator . $this->currentFileNumber;

        if ($this->useGzip) {
            $filename .= '.xml.gz';
            $buffer = gzencode($this->buffer, 9);
        } else {
            $filename .= '.xml';
            $buffer = $this->buffer;
        }

        file_put_contents($this->storagePath . $filename, $buffer);

        $this->filesIndex[] = $filename;
        $this->currentFileLinksCount = 0;

        $this->xmlw = null;
    }

    /**
     * Список сгенерированных файлов sitemap данной секции.
     *
     * @return array<int, string>
     */
    public function getIndex(): array
    {
        return $this->filesIndex;
    }

    /**
     * Форматирует дату (unix-таймштамп или строковое описание даты) в нужный формат.
     */
    public static function formatDate(int|string $date, string $format = 'Y-m-d'): string
    {
        if (is_int($date) || ctype_digit((string)$date)) {
            return date($format, (int)$date);
        }

        return date($format, strtotime($date));
    }
}
