# Что это?

Генератор sitemap`ов для произвольного сайта.

Version 2.100.5 (refactored, в разработке под 3.*)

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
- `--sections` - необязательная опция, список имён секций (через запятую) для обработки. Обрабатываются только указанные секции; `refresh_interval` при этом соблюдается.
- `--force` - необязательная опция, перегенерировать все выбранные секции, игнорируя `refresh_interval`.
- `--force-section=a,b` - необязательная опция, принудительно перегенерировать указанные секции (добавляются к выбранным).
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
  locale: 'en'                          # локаль сообщений: 'en' или 'ru'
  log_file: '/var/log/sitemapgenerator.log' # необязательный файл журнала (timestamp, уровень, сообщение)
  state_file: '$/my_sitemap.state.json' # файл состояния; по умолчанию <имя_конфига>.state.json рядом с конфигом
  leading_zero: 0                       # ширина паддинга суффикса нулями (0 = без паддинга)
  offset: 0                             # SQL OFFSET по умолчанию для секций
  limit: 0                              # максимум строк на секцию (0 = без ограничения)
  starting_suffix: 1                    # первый номер файла секции (по умолчанию 1)
  refresh_interval: 0                   # период ротации секций (0 = генерировать каждый запуск)
```

`refresh_interval` принимает секунды или строку вида `10m`, `24h`, `7d`, `1w`, а также комбинации `1h30m`. Значение `0` (по умолчанию) означает «генерировать при каждом запуске» — поведение полностью совместимо с версиями 2.99.x.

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

Генератор поддерживает БД (`sql`), текстовые файлы (`file`), файлы CSV (`csv`) и корень сайта (`root`).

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

### Секция с данными из CSV-файла

Для каждой страницы укажите идентификатор в столбце `csv_data_id`. Генератор подставляет его в `url_location` вместо `%s`. В настройках `csv_data_*` указываются имена столбцов из первой строки файла. Порядок столбцов произвольный.

```yaml
sections:
  products:
    source: csv
    filename: '$/products.csv'
    csv_data_id: slug
    csv_data_lastmod: updated
    csv_data_changefreq: frequency
    csv_data_priority: weight
    csv_delimiter: ','
    csv_enclosure: '"'
    url_location: 'products/%s/'
    url_changefreq: weekly
    url_priority: 0.5
```

Файл `products.csv` в кодировке UTF-8 (допускается BOM)

```csv
slug,updated,frequency,weight
tea,2024-01-02,daily,0.8
coffee,,,
```

Для `coffee` генератор укажет время генерации, частоту `weekly` и приоритет `0.5`. Если значение в строке пустое или имя столбца не задано, для `lastmod` используется текущее время, а для `changefreq` и `priority` — настройки секции. Если и они не заданы, соответствующие элементы в XML не добавляются.

- Заголовок обязателен. Каждый указанный в конфигурации столбец должен встречаться в нём ровно один раз. Пустые строки пропускаются.
- Допустимые значения частоты обновления — `always`, `hourly`, `daily`, `weekly`, `monthly`, `yearly`, `never`. Приоритет задаётся числом от 0 до 1 включительно.
- Разделитель и символ кавычек должны быть разными однобайтовыми символами. По умолчанию используются запятая и двойная кавычка. Для `csv_delimiter` также поддерживается написание `csv_delimeter`.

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
- `filename_mask` - маска имени файла с ровно одним `%s` и без расширения (например `articles-%s`); `.xml`/`.xml.gz` добавляется автоматически. По умолчанию `<radical><separator>%s`.
- `leading_zero` - ширина паддинга номера файла нулями (int, 0..10, по умолчанию 0).
- `offset` / `limit` - срез строк для выборки SQL-секции (`limit: 0` — без ограничения).
- `starting_suffix` - первый номер файла секции (по умолчанию 1; при нескольких файлах номера идут подряд).
- `refresh_interval` - минимальный интервал между успешными генерациями секции (см. «Инкрементальная генерация»).
- `enabled` - признак обработки секции.

# Инкрементальная генерация и ротация секций

Для больших сайтов можно разбить данные на «базовые» редко меняющиеся секции и «актуальные» часто меняющиеся секции, как rotate-индексы в Sphinx/Manticore. Генератор сам расписание не хранит: его запускает внешний крон (например, раз в 10 минут), а внутри для каждой секции задаётся период `refresh_interval`.

Секция перегенерируется на запуске, если:
- для неё ещё нет успешной записи в state-файле;
- истёк `refresh_interval` с момента последней успешной генерации;
- изменился конфиг секции (`config_hash`);
- пропал хотя бы один сгенерированный файл;
- передан `--force` / `--force-section` или секция выбрана впервые.

Если ничего генерировать не нужно, генератор не подключается к БД и не переписывает `sitemap.xml`/state-файл. Если в одной секции произошла ошибка, её старые файлы, запись в индексе и state сохраняются, статус помечается `error`, а код возврата становится ненулевым.

Пример с двумя секциями (SQL-условия задаются в запросах):

```yaml
global_settings:
  state_file: '$/.sitemap-state.json'   # по умолчанию <имя_конфига>.state.json
  leading_zero: 2
  refresh_interval: '24h'               # глобальный дефолт, можно перекрыть в секции

sections:
  articles_base:
    source: sql
    filename_mask: 'articles-%s'        # -> articles-00.xml.gz, articles-01.xml.gz, ...
    offset: 0
    limit: 20000
    starting_suffix: 0
    refresh_interval: '24h'
    sql_count_request: "SELECT COUNT(id) AS cnt FROM articles WHERE date_add < CURDATE()"
    sql_data_request: "SELECT id, cdate FROM articles WHERE date_add < CURDATE() ORDER BY id"
    sql_count_value: 'cnt'
    sql_data_id: 'id'
    sql_data_lastmod: 'cdate'
    url_location: 'articles/%s/'
    url_changefreq: 'daily'

  articles_today:
    source: sql
    filename_mask: 'articles-today-%s'
    offset: 0
    limit: 1000
    starting_suffix: 0
    refresh_interval: '10m'
    sql_count_request: "SELECT COUNT(id) AS cnt FROM articles WHERE date_add >= CURDATE()"
    sql_data_request: "SELECT id, cdate FROM articles WHERE date_add >= CURDATE() ORDER BY id"
    sql_count_value: 'cnt'
    sql_data_id: 'id'
    sql_data_lastmod: 'cdate'
    url_location: 'articles/%s/'
    url_changefreq: 'hourly'
```

State-файл (JSON, атомарная запись) хранит по секциям статус, `generated_at`, `next_run_at`, `config_hash`, список файлов и ошибку последней попытки. `sitemap.xml` собирается из state по всем включённым секциям в порядке конфига. При изменении конфига секции она перегенерируется вне зависимости от TTL. Поведение без новых параметров (`refresh_interval: 0`, `offset: 0`, `limit: 0`, `leading_zero: 0`, `starting_suffix: 1`) идентично версии 2.99.x.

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
