<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator\Config;

final class Config
{
    /**
     * @param GlobalSettings      $global
     * @param DatabaseSettings|null $database  секция БД (может отсутствовать, если все секции из файлов)
     * @param array<int, Section> $sections
     * @param string              $configDir каталог файла конфигурации
     * @param string              $configPath полный путь к файлу конфигурации
     * @param array<int, string>  $validationWarnings предупреждения валидации конфига
     */
    public function __construct(
        public readonly GlobalSettings $global,
        public readonly ?DatabaseSettings $database,
        public readonly array $sections,
        public readonly string $configDir,
        public readonly string $configPath = '',
        public readonly array $validationWarnings = [],
    ) {
    }
}
