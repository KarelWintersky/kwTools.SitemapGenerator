# Что это?

Генератор sitemap`ов для произвольного сайта.

Version 2.100.1 (refactored, в разработке под 3.*)

# Установка

## Пререквезиты

PHP 8.2+ (php-cli, php-pdo, php-xml, php-mbstring, ext-zlib), Composer.
Для работы с БД требуется соответствующее расширение PDO: `pdo_mysql`, `pdo_pgsql` или `pdo_sqlite`.

## Из исходников

```
git clone https://github.com/KarelWintersky/kwTools.SitemapGenerator.git
cd kwTools.SitemapGenerator
make deps        # composer install
make phar        # сборка sitemapgenerator.phar
sudo make install
sitemapgenerator --help
```

## Разработка и тесты

```
composer install
composer lint      # проверка синтаксиса
composer phpstan   # статический анализ
composer test      # PHPUnit-тесты
```

CI (GitHub Actions) прогоняет линтер, PHPStan, тесты и сборку PHAR на PHP 8.2 и 8.4.

## Из DEB-пакета

DEB-пакеты публикуются в релизах:

https://github.com/KarelWintersky/kwTools.SitemapGenerator/releases
```
sudo dpkg -i <file>.deb
```

## Запуск

```
sitemapgenerator --config /path/to/my_sitemap.yaml
```

## Параметры командной строки

- `--config` - обязательная опция, указывает путь к YAML-конфигу.
- `--sections` - необязательная опция, список имён секций (через запятую) для обработки. Обрабатываются только указанные секции.
- `--help` - необязательная опция, выводит справку.
- `--verbose` - необязательная опция, перекрывает опцию конфигурации `logging` из глобальной секции и выводит прогресс создания sitemaps.

## Примеры конфигурации

В папке `/docs/example/` лежит пример конфигурационного файла:

- `config.sitemap+db.yaml.example` - пример конфигурационного файла (YAML)

## Безопасность доступа

Все настройки доступа к БД и инструкции по построению сайтмэпов задаются в YAML-файлах. Предполагается, что конфиг-файлы недоступны
посторонним, но я все равно рекомендую создать для генерации сайтмэпа отдельного пользователя исключительно с правом SELECT
и указывать его credentials в файле конфигурации:

Команды для MySQL:
```
CREATE USER 'sitemapcreator'@'localhost' IDENTIFIED BY 'sitemappassword';
GRANT SELECT ON database.* TO `sitemapcreator`@`localhost`;
FLUSH PRIVILEGES;
```

# Файл конфигурации (YAML)

Файл конфигурации состоит из трёх секций:

- секция глобальных настроек
- секция настроек подключения к БД (необязательна, если нет SQL-секций)
- одна или несколько секций, описывающих, как строить сайтмап для страниц определенной категории

## Секция глобальных настроек

Обязательная секция `global_settings`:

```
global_settings:
  sitehref: 'http://www.example.com/'
  sitemaps_href: 'http://www.example.com/sitemaps/'
  sitemaps_storage: '/var/www/example.com/sitemaps/'
  sitemaps_mainindex: '$sitemap.xml'
```

- `sitehref` [ОБЯЗАТЕЛЬНО] - URL сайта (домен, включая финальный слэш)
- `sitemaps_href` [ОБЯЗАТЕЛЬНО] - URL к промежуточным файлам сайтмапов (включая домен и финальный слеш)
- `sitemaps_storage` [ОБЯЗАТЕЛЬНО] - директория для записи файлов сайтмапов (нужны права на запись)
- `sitemaps_mainindex` [ОБЯЗАТЕЛЬНО] - путь и имя основного (индексного) файла сайтмэпа. Префикс `$` означает, что файл сохраняется в каталог `sitemaps_storage`.

Опциональные опции:

```
  sitemaps_filename_separator: '-'      # разделитель корня имени файла и его номера (по умолчанию '-')
  limit_urls: 50000                     # максимальное количество URL в файле (по умолчанию 50000, максимум 50000)
  limit_bytes: 50000000                 # максимальный размер файла без сжатия (по умолчанию 50000000, максимум 52428800)
  use_gzip: true                        # использовать ли gzip-сжатие (по умолчанию true)
  logging: true                         # выводить ли прогресс генерации (по умолчанию true)
  date_format_type: 'iso8601'           # 'iso8601' (2004-12-23T18:00:15+00:00) или 'YMD' (2004-12-23)
  include_root_page: 1                  # 0 - не создавать секцию корня; 1 - создать root-файл; строка - имя файла корня
  sleep_between_sections: 0             # пауза (мс) между секциями
  sleep_between_chunks: 0               # пауза (мс) между чанками SQL-выборки
  locale: 'en'                          ; локаль сообщений: 'en' или 'ru'
  log_file: '/var/log/sitemapgenerator.log' # необязательный файл журнала (timestamp, уровень, сообщение)
```

## Секция настроек подключения к БД

Необязательная секция `database`. Нужна только если есть секции с `source: sql`:

```
database:
  driver: 'mysql'            # mysql | pgsql | sqlite
  hostname: 'localhost'      # для sqlite - абсолютный путь к файлу БД
  username: 'sitemapcreator'
  password: 'sitemappassword'
  database: 'example'
  port: 3306
  charset: 'utf8mb4'
  charset_collate: 'utf8mb4_unicode_ci'
```

## Секции сайтмапа

Данные для построения сайтмапа берутся из трёх источников: БД (`sql`), текстовый файл (`file`), корень сайта (`root`).

### Секция с данными из БД

```
sections:
  articles:
    source: 'sql'
    sql_count_request: 'SELECT COUNT(id) AS cnt FROM articles WHERE actual = 1'
    sql_count_value: 'cnt'
    sql_data_request: 'SELECT id, lastmod FROM articles WHERE actual = 1 ORDER BY id'  # ORDER BY обязателен; LIMIT добавляется автоматически
    sql_data_id: 'id'
    sql_data_lastmod: 'lastmod'          # или 'NOW()' - использовать текущий момент времени
    url_location: 'articles/%s/'
    url_priority: '0.5'
    url_changefreq: 'daily'
```

### Секция с данными из текстового файла

```
sections:
  countries:
    source: 'file'
    filename: '$/countries.txt'          # '$' означает каталог файла конфигурации
    url_location: 'countries/%s/'
    url_priority: '0.5'
    url_changefreq: 'weekly'
    lastmod: 'NOW()'
```

Пустая строчка в текстовом файле-источнике означает пустую строку, так делать не рекомендуется.
Если в статическом файле нужно указать путь к корню сайта - добавьте строчку `/`.

### Секция корня сайта

```
sections:
  root:
    source: 'root'
    radical: 'root'
    url_priority: '1'
    url_changefreq: 'always'
```

Обычно корень создаётся автоматически через `global_settings/include_root_page`.

### Общие опции секций

- `enabled: 0` - запретить обработку секции (в отладочных целях). Любое другое значение или отсутствие опции - обрабатывать.
- `radical` - корень имени файла (`articles-1`, `articles-2`, ...). По умолчанию - имя секции.
- `use_gzip` - перекрывает глобальную опцию `use_gzip` для секции.
- `sitemaps_storage` - перекрывает глобальную `sitemaps_storage` для секции.
- `site_href` - перекрывает глобальную `sitehref` для секции.
- `sleep_between_sections` / `sleep_between_chunks` - перекрывают глобальные значения.
- `enabled` - признак обработки секции.

# Скорость работы

На моём домашнем сервере (Gentoo/4.14.15 на GA-N3150N-D3V, CPU Celeron™ N3150 (1.6 GHz), PHP 7.1.13, HDD WD Blue 5400rpm in RAID1)
для тестовой БД с ~800 тыс. записей файлы сайтмэпа создаются около 45 секунд.

При этом пиковое потребление памяти составляет ~80 Мб.

На реальном проекте (400 тысяч статей/фоторепортажей) генерация занимает 10-11 секунд, пиковое потребление памяти 35-40 Мб.

# Ссылки

- [Спецификация Sitemap](https://www.sitemaps.org/ru/protocol.html)
- [библиотека XMLWriter](http://php.net/manual/ru/book.xmlwriter.php)
- [W3C Datetime Specification](https://www.w3.org/TR/NOTE-datetime)

# Совместимость

Требуется PHP 8.2 и выше.

# Лицензия

MIT
