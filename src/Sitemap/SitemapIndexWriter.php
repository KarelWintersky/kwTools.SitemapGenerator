<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Sitemap;

use Arris\SitemapGenerator\Io\AtomicFile;
use XMLWriter;

final class SitemapIndexWriter
{
    /**
     * @param string             $wwwLocation      URL к каталогу файлов sitemap (с доменом и финальным слэшем)
     * @param string             $fsIndexLocation  путь к файлу индекса
     * @param array<int, string> $files            список имён файлов sitemap
     * @param int|string         $lastmod          дата модификации (unix-таймштамп или строка)
     * @param string             $dateFormatType   'iso8601' | иное => Y-m-d
     */
    public static function write(
        string $wwwLocation,
        string $fsIndexLocation,
        array $files,
        int|string $lastmod = 'Today',
        string $dateFormatType = 'YMD',
    ): void {
        $format = ($dateFormatType === 'iso8601') ? 'c' : 'Y-m-d';

        $indexWriter = new XMLWriter();
        $indexWriter->openMemory();
        $indexWriter->startDocument('1.0', 'UTF-8');
        $indexWriter->setIndent(true);
        $indexWriter->startElement('sitemapindex');
        $indexWriter->writeAttribute('xmlns', SitemapFileSaver::SCHEMA);

        foreach ($files as $filename) {
            $indexWriter->startElement('sitemap');
            SitemapFileSaver::writeLocation($indexWriter, $wwwLocation . $filename);
            $indexWriter->writeElement('lastmod', SitemapFileSaver::formatDate($lastmod, $format));
            $indexWriter->endElement();
        }

        $indexWriter->fullEndElement();
        $indexWriter->endDocument();

        AtomicFile::write($fsIndexLocation, $indexWriter->flush(true));
    }
}
