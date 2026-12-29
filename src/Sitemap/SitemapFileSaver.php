<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Sitemap;

use Arris\SitemapGenerator\Exception\SitemapGeneratorException;
use Arris\SitemapGenerator\Io\AtomicFile;
use XMLWriter;

final class SitemapFileSaver
{
    public const SCHEMA = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    private const XML_HEADER = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
        . '<urlset xmlns="' . self::SCHEMA . "\">\n";
    private const XML_FOOTER = "</urlset>\n";

    private string $storagePath;
    private string $domain;
    private string $name;
    private string $separator;
    private ?string $filenameMask;
    private int $suffixWidth;

    private ?float $defaultPriority;
    private ?string $defaultChangefreq;

    private bool $useGzip;
    private int $maxBufferSize;
    private int $maxLinksCount;
    private string $dateFormat;

    private int $currentFileNumber = 0;
    private int $currentFileLinksCount = 0;

    private bool $isOpen = false;
    private string $buffer = '';
    private int $bufferSize = 0;

    /** @var array<int, string> */
    private array $filesIndex = [];

    /** @var array<int, array{name: string, urls: int, id_first: string|null, id_last: string|null, ids_md5: string|null}> */
    private array $filesMetadata = [];

    /** @var array<int, string> */
    private array $currentIds = [];
    private ?string $currentIdFirst = null;
    private ?string $currentIdLast = null;

    /**
     * @param string $storagePath путь к каталогу файлов sitemap
     * @param string $domain      домен с финальным слэшем
     * @param string $name        корень имени файлов карты (обычно имя секции)
     * @param string $separator   разделитель между корнем имени и номером файла
     * @param float|null $priority приоритет ссылок по умолчанию (null — не выводить)
     * @param string|null $changefreq частота обновления по умолчанию (null — не выводить)
     * @param bool   $useGzip     использовать ли gzip-сжатие
     * @param int    $maxSize     максимальный размер файла в байтах
     * @param int    $maxLinks    максимальное количество ссылок в файле
     * @param string $dateFormat 'iso8601' | любой формат date()
     * @param string|null $filenameMask маска имени файла с %s (без расширения)
     * @param int $suffixWidth ширина номера файла: общее число цифр (0 = без паддинга)
     * @param int $startingSuffix первый номер файла секции
     */
    public function __construct(
        string $storagePath,
        string $domain,
        string $name,
        string $separator = '-',
        ?float $priority = 0.5,
        ?string $changefreq = 'never',
        bool $useGzip = true,
        int $maxSize = 50000000,
        int $maxLinks = 50000,
        string $dateFormat = 'iso8601',
        ?string $filenameMask = null,
        int $suffixWidth = 0,
        int $startingSuffix = 1,
    ) {
        if ($maxSize <= 0) {
            throw new SitemapGeneratorException("limit_bytes must be positive, got {$maxSize}");
        }
        if ($maxLinks <= 0) {
            throw new SitemapGeneratorException("limit_urls must be positive, got {$maxLinks}");
        }
        if ($suffixWidth < 0) {
            throw new SitemapGeneratorException("suffix_width must be >= 0, got {$suffixWidth}");
        }
        if ($startingSuffix < 0) {
            throw new SitemapGeneratorException("starting_suffix must be >= 0, got {$startingSuffix}");
        }
        if ($filenameMask !== null && substr_count($filenameMask, '%s') !== 1) {
            throw new SitemapGeneratorException("filename_mask must contain exactly one '%s' placeholder");
        }

        $this->storagePath = rtrim($storagePath, '/\\') . '/';
        $this->domain = $domain;
        $this->name = $name;
        $this->separator = $separator;
        $this->filenameMask = $filenameMask;
        $this->suffixWidth = $suffixWidth;
        $this->currentFileNumber = $startingSuffix - 1;
        $this->defaultPriority = $priority;
        $this->defaultChangefreq = ($changefreq !== null && $changefreq !== '') ? $changefreq : null;
        $this->useGzip = $useGzip;
        $this->maxBufferSize = $maxSize;
        $this->maxLinksCount = $maxLinks;
        $this->dateFormat = self::normalizeDateFormat($dateFormat);
    }

    /**
     * Добавляет ссылку в sitemap.
     *
     * @param string          $location путь от корня сайта (без домена)
     * @param int|string|null $lastmod  unix-таймштамп, строковая дата или null (=> текущее время)
     * @param int|string|null $id       идентификатор записи источника (для метаданных state)
     * @param string|null     $changefreq частота обновления, null берёт значение секции
     * @param float|null      $priority приоритет, null берёт значение секции
     */
    public function push(
        string $location,
        int|string|null $lastmod = null,
        int|string|null $id = null,
        ?string $changefreq = null,
        ?float $priority = null,
    ): void {
        if (!$this->isOpen) {
            $this->start();
        }

        $fragment = $this->buildUrlElement(
            $location,
            $lastmod,
            $changefreq ?? $this->defaultChangefreq,
            $priority ?? $this->defaultPriority,
        );

        if ($this->currentFileLinksCount > 0 && (
            $this->currentFileLinksCount >= $this->maxLinksCount
            || $this->bufferSize + strlen($fragment) + strlen(self::XML_FOOTER) > $this->maxBufferSize
        )) {
            $this->stop();
            $this->start();
        }

        $this->currentFileLinksCount++;
        $this->buffer .= $fragment;
        $this->bufferSize = strlen($this->buffer);

        if ($id !== null) {
            $idString = (string)$id;
            if ($this->currentIdFirst === null) {
                $this->currentIdFirst = $idString;
            }
            $this->currentIdLast = $idString;
            $this->currentIds[] = $idString;
        }
    }

    /**
     * Запускает генерацию нового файла карты.
     */
    public function start(): void
    {
        AtomicFile::ensureDirectory($this->storagePath);

        $this->buffer = self::XML_HEADER;
        $this->bufferSize = strlen($this->buffer);
        $this->isOpen = true;
        $this->currentFileNumber++;
        $this->currentFileLinksCount = 0;
        $this->currentIds = [];
        $this->currentIdFirst = null;
        $this->currentIdLast = null;
    }

    /**
     * Завершает текущий файл, атомарно пишет его на диск и добавляет в индекс.
     */
    public function stop(): void
    {
        if (!$this->isOpen) {
            return;
        }

        $this->buffer .= self::XML_FOOTER;

        $suffix = str_pad((string)$this->currentFileNumber, $this->suffixWidth, '0', STR_PAD_LEFT);
        $baseFilename = $this->filenameMask !== null
            ? str_replace('%s', $suffix, $this->filenameMask)
            : $this->name . $this->separator . $suffix;

        $filename = $baseFilename;

        if ($this->useGzip) {
            $filename .= '.xml.gz';
            $payload = gzencode($this->buffer, 9);
            if ($payload === false) {
                throw new SitemapGeneratorException("gzip compression failed for sitemap `{$filename}`");
            }
        } else {
            $filename .= '.xml';
            $payload = $this->buffer;
        }

        AtomicFile::write($this->storagePath . $filename, $payload);

        $this->filesMetadata[] = [
            'name' => $filename,
            'urls' => $this->currentFileLinksCount,
            'id_first' => $this->currentIdFirst,
            'id_last' => $this->currentIdLast,
            'ids_md5' => $this->currentIds !== [] ? md5(implode(',', $this->currentIds)) : null,
        ];
        $this->filesIndex[] = $filename;
        $this->currentIds = [];
        $this->currentIdFirst = null;
        $this->currentIdLast = null;
        $this->currentFileLinksCount = 0;
        $this->buffer = '';
        $this->bufferSize = 0;
        $this->isOpen = false;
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
     * @return array<int, array{name: string, urls: int, id_first: string|null, id_last: string|null, ids_md5: string|null}>
     */
    public function getFilesMetadata(): array
    {
        return $this->filesMetadata;
    }

    /**
     * XMLWriter экранирует остальные спецсимволы, но оставляет апострофы
     * в тексте элемента. Протокол Sitemap требует &apos; и для них.
     */
    public static function writeLocation(XMLWriter $writer, string $location): void
    {
        if (!str_contains($location, "'")) {
            $writer->writeElement('loc', $location);
            return;
        }

        $writer->startElement('loc');
        foreach (explode("'", $location) as $i => $part) {
            if ($i > 0) {
                $writer->writeRaw('&apos;');
            }
            $writer->text($part);
        }
        $writer->endElement();
    }

    public static function normalizeDateFormat(string $dateFormat): string
    {
        return $dateFormat === 'iso8601' ? 'c' : $dateFormat;
    }

    /**
     * Форматирует дату (unix-таймштамп или строковое описание даты) в нужный формат.
     */
    public static function formatDate(int|string $date, string $format = 'Y-m-d'): string
    {
        if (is_int($date) || ctype_digit((string)$date)) {
            $timestamp = (int)$date;
        } else {
            $timestamp = strtotime($date);
            if ($timestamp === false) {
                throw new SitemapGeneratorException("Invalid date value: '{$date}'");
            }
        }

        return date($format, $timestamp);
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
        self::writeLocation($w, $this->domain . self::encodeLocation($location));
        $w->writeElement('lastmod', self::formatDate($lastmod ?? time(), $this->dateFormat));

        if ($changefreq !== null) {
            $w->writeElement('changefreq', $changefreq);
        }

        if ($priority !== null) {
            $w->writeElement('priority', self::formatPriority($priority));
        }

        $w->endElement();

        return '  ' . $w->flush(true) . "\n";
    }

    /**
     * Кодирует недопустимые в URL символы (пробелы, кириллица и т.п.),
     * не трогая уже закодированные последовательности `%XX` и разделители URL.
     */
    public static function formatPriority(float $priority): string
    {
        // Тип xsd:decimal не допускает экспоненциальную запись.
        return rtrim(rtrim(sprintf('%.14F', $priority), '0'), '.');
    }

    public static function encodeLocation(string $location): string
    {
        $encoded = preg_replace_callback(
            '/[^A-Za-z0-9\-._~:\/?#\[\]@!$&\'()*+,;=%]/u',
            static fn(array $m): string => rawurlencode($m[0]),
            $location
        );

        return $encoded ?? $location;
    }
}
