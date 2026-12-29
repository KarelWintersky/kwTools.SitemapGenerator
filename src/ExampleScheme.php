<?php

declare(strict_types=1);

namespace Arris\SitemapGenerator;

use Arris\SitemapGenerator\Config\ByteSize;
use Arris\SitemapGenerator\Config\DatabaseSettings;
use Arris\SitemapGenerator\Config\GlobalSettings;

final class ExampleScheme
{
    public static function render(): string
    {
        $replacements = [
            '{{VERSION}}' => Version::full(),
            '{{VERBOSE}}' => self::bool(GlobalSettings::DEFAULT_VERBOSE),
            '{{LOGGING}}' => self::bool(GlobalSettings::DEFAULT_LOGGING),
            '{{SUFFIX_WIDTH}}' => (string)GlobalSettings::DEFAULT_SUFFIX_WIDTH,
            '{{OFFSET}}' => (string)GlobalSettings::DEFAULT_OFFSET,
            '{{LIMIT}}' => (string)GlobalSettings::DEFAULT_LIMIT,
            '{{STARTING_SUFFIX}}' => (string)GlobalSettings::DEFAULT_STARTING_SUFFIX,
            '{{REFRESH_INTERVAL}}' => (string)GlobalSettings::DEFAULT_REFRESH_INTERVAL,
            '{{TRANSACTIONAL}}' => GlobalSettings::DEFAULT_TRANSACTIONAL,
            '{{SEPARATOR}}' => GlobalSettings::DEFAULT_SEPARATOR,
            '{{GZIP}}' => self::bool(GlobalSettings::DEFAULT_GZIP),
            '{{DATE_FORMAT}}' => GlobalSettings::DEFAULT_DATE_FORMAT,
            '{{URLS_PER_FILE}}' => (string)GlobalSettings::DEFAULT_URLS_PER_FILE,
            '{{BYTES_PER_FILE}}' => ByteSize::DEFAULT_VALUE,
            '{{SLEEP}}' => (string)GlobalSettings::DEFAULT_SLEEP,
            '{{DRIVER}}' => DatabaseSettings::DEFAULT_DRIVER,
            '{{HOSTNAME}}' => DatabaseSettings::DEFAULT_HOSTNAME,
            '{{PORT}}' => (string)DatabaseSettings::DEFAULT_PORT,
            '{{CHARSET}}' => DatabaseSettings::DEFAULT_CHARSET,
            '{{COLLATE}}' => DatabaseSettings::DEFAULT_CHARSET_COLLATE,
            '{{FETCH_MODE}}' => DatabaseSettings::DEFAULT_SQL_FETCH_MODE,
            '{{ROOT_PREFIX}}' => GlobalSettings::DEFAULT_ROOT_PAGE_PREFIX,
            '{{PRIORITY}}' => (string)GlobalSettings::DEFAULT_PRIORITY,
            '{{CHANGEFREQ}}' => GlobalSettings::DEFAULT_CHANGEFREQ,
        ];

        return strtr(self::template(), $replacements);
    }

    private static function bool(bool $value): string
    {
        return $value ? 'true' : 'false';
    }

    private static function template(): string
    {
        return <<<'YAML'
# Полная схема конфигурации Sitemap Generator {{VERSION}} (YAML)
# Для опциональных ключей указаны значения по умолчанию.

global:
  # [ОБЯЗАТЕЛЬНО] Базовый URL сайта (домен с финальным слэшем)
  href: 'https://example.com/'

  # Вывод прогресса на экран: false — только с ключом --verbose, true — всегда
  verbose: {{VERBOSE}}

  # Запись лога работы в файл log_file (независимо от verbose и --verbose)
  logging: {{LOGGING}}
  log_file: '/var/log/sitemapgenerator.log'

  # Файл состояния ротации. Если не указан — <имя_конфига>.state.json.
  # State ведётся только при явном state_file или refresh_interval > 0.
  # '$' означает каталог файла конфигурации.
  # state_file: '$/.sitemap.state.json'

  # Значения по умолчанию для секций (секция может переопределить):
  suffix_width: {{SUFFIX_WIDTH}}        # ширина номера файла: общее число цифр (0..10)
  offset: {{OFFSET}}                    # SQL OFFSET по умолчанию для секций
  limit: {{LIMIT}}                      # максимум строк на секцию (0 = без ограничения)
  starting_suffix: {{STARTING_SUFFIX}}  # первый номер файла секции
  refresh_interval: {{REFRESH_INTERVAL}} # период ротации: секунды или 10m/24h/7d/1w; 0 = каждый запуск

  # Транзакционность записи multi-file sitemap:
  # 'none'/false — без staging; 'partial' — откат только упавшей секции;
  # 'full'/true — откат всего набора (файлы секций, индекс и state)
  transactional: '{{TRANSACTIONAL}}'

output:
  # [ОБЯЗАТЕЛЬНО] Каталог для записи файлов sitemap
  directory: '/var/www/example.com/sitemaps/'

  # [ОБЯЗАТЕЛЬНО] Публичный URL каталога output.directory (с финальным слэшем)
  public_href: 'https://example.com/sitemaps/'

  # [ОБЯЗАТЕЛЬНО] Путь к итоговому sitemap.xml; '$' = output.directory
  index_file: '$sitemap.xml'

  # Разделитель между префиксом и номером файла
  filename_separator: '{{SEPARATOR}}'

  # Сжимать файлы в .xml.gz
  gzip: {{GZIP}}
  # Легаси-алиас (fallback, если gzip не задан; в --validate будет предупреждение):
  # use_gzip: true

  # 'iso8601' или любой формат date(), например 'Y-m-d'
  date_format: '{{DATE_FORMAT}}'

  # Single-file режим: один <urlset> в output.index_file; требует gzip: false и без state/ротации
  single_file: false

limits:
  # Максимальное количество URL в одном файле sitemap (1..50000)
  urls_per_file: {{URLS_PER_FILE}}
  # Максимальный размер файла без сжатия: байты или b/k/m/g (1024-кратные)
  bytes_per_file: {{BYTES_PER_FILE}}

sleep:
  # Пауза (мс) после каждой секции
  between_sections: {{SLEEP}}
  # Пауза (мс) между SQL-чанками (в stream — каждые urls_per_file строк)
  between_chunks: {{SLEEP}}

database:
  driver: '{{DRIVER}}'             # mysql | pgsql | sqlite
  hostname: '{{HOSTNAME}}'         # для sqlite — абсолютный путь к файлу БД
  port: {{PORT}}
  username: 'sitemapcreator'
  password: 'sitemappassword'
  database: 'example'
  charset: '{{CHARSET}}'
  charset_collate: '{{COLLATE}}'
  # Режим SQL-выборки: auto | stream | chunks; перекрывается в секции
  sql_fetch_mode: '{{FETCH_MODE}}'

root_page:
  # Добавлять корневую страницу сайта
  enabled: true
  # Префикс имени файла root-секции
  file_prefix: '{{ROOT_PREFIX}}'

sections:
  # Пример SQL-секции
  articles:
    enabled: true
    source: 'sql'
    radical: 'articles'
    filename_mask: 'articles-%s'
    suffix_width: 2                # общее число цифр: 00, 01, ...
    starting_suffix: 1
    refresh_interval: 0
    lastmod: 'NOW()'
    # Переопределения глобальных/секционных настроек (опционально):
    use_gzip: true
    sitemaps_storage: '/var/www/example.com/sitemaps/'
    site_href: 'https://example.com/'
    sleep:
      between_sections: 0
      between_chunks: 0
    url:
      location: 'articles/%s/'
      priority: {{PRIORITY}}
      changefreq: '{{CHANGEFREQ}}'
    sql:
      fetch_mode: 'auto'
      offset: 0
      limit: 0
      # ORDER BY обязателен; LIMIT добавляется автоматически
      data_request: 'SELECT id, cdate FROM articles ORDER BY id'
      data_id: 'id'
      data_lastmod: 'cdate'   # или 'NOW()'
      # Для sql.fetch_mode: chunks обязательны (для stream не нужны):
      # count_request: 'SELECT COUNT(id) AS cnt FROM articles'
      # count_value: 'cnt'

  # Пример SQL-секции с ротацией: refresh_interval > 0 требует ведения state-файла
  articles_today:
    enabled: true
    source: 'sql'
    radical: 'articles_today'
    filename_mask: 'articles-today-%s'
    suffix_width: 2                # общее число цифр: 00, 01, ...
    starting_suffix: 0
    refresh_interval: '10m'       # включает state-файл (по умолчанию <имя_конфига>.state.json)
    url:
      location: 'articles/%s/'
      priority: 0.8
      changefreq: 'hourly'
    sql:
      fetch_mode: 'auto'
      offset: 0
      limit: 1000
      data_request: 'SELECT id, cdate FROM articles WHERE actual = 1 ORDER BY id'
      data_id: 'id'
      data_lastmod: 'cdate'

  # Пример file-секции
  pages:
    enabled: true
    source: 'file'
    radical: 'pages'
    filename_mask: 'pages-%s'
    suffix_width: 2
    refresh_interval: '24h'        # также включает ведение state-файла
    lastmod: 'NOW()'
    file:
      path: '$/data/pages.txt'   # '$' — каталог конфигурации
    url:
      location: 'pages/%s/'
      priority: 0.5
      changefreq: 'weekly'

  # Пример CSV-секции (колонки ищутся по заголовку; delimiter только csv.delimiter)
  products:
    enabled: true
    source: 'csv'
    radical: 'products'
    lastmod: 'NOW()'
    csv:
      path: '$/data/products.csv'
      data_id: 'slug'
      data_lastmod: 'updated'
      data_changefreq: 'frequency'
      data_priority: 'weight'
      delimiter: ','
      enclosure: '"'
    url:
      location: 'products/%s/'
      priority: 0.5
      changefreq: 'weekly'

  # Пример явной root-секции (обычно достаточно root_page выше):
  # root:
  #   enabled: true
  #   source: 'root'
  #   radical: 'root'
  #   lastmod: 'NOW()'
  #   url:
  #     location: '%s'
  #     priority: 1
  #     changefreq: 'always'
YAML;
    }
}
