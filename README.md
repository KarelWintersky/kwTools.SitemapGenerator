# Что это?

Генератор sitemap`ов для произвольного сайта.

Version 2.302.0

# Установка

## Пререквизиты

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

NB: Для сборки необходим докер.

## Разработка и тесты

```
composer install
composer lint      # проверка синтаксиса
composer phpstan   # статический анализ
composer test      # PHPUnit-тесты
make test          # все тесты, кроме интеграционных (group=integration)
```

CI (GitHub Actions) прогоняет линтер, PHPStan, тесты и сборку PHAR на PHP 8.2 и 8.4.

## Тестовые БД и интеграционные тесты

Для интеграционных проверок SQL-источников на MySQL/PostgreSQL/SQLite есть генератор тестовых данных:

```
cp make_seed.yaml.example make_seed.yaml
# включите нужные бэкенды (mysql/pgsql/sqlite), укажите доступы и при необходимости count (по умолчанию 100000)
make make_seeds     # создаёт таблицу articles, генерирует конфиги и манифест в .seeds/
make test_seeds     # запускает интеграционные тесты (PHPUnit group=integration)
make clean_seeds    # удаляет .seeds/ и дропает созданные таблицы articles в тестовых БД
```

`make_seeds` генерирует данные батчами через PDO с выводом прогресса (каждые 5%), а также временные sitemap-конфиги `.seeds/<driver>/config.yaml` с секциями для проверки `auto`/`stream`/`chunks`, state и `transactional: full`. Без `.seeds/manifest.json` интеграционные тесты пропускаются; обычный `composer test` остаётся зелёным. `make_seed.yaml` и `.seeds/` не коммитятся.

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

- `--config` — обязательная опция, путь к YAML- или INI-конфигу. Поддерживаются обе формы: `--config /path/to/config.yaml` и `--config=/path/to/config.yaml`.
- `--sections` — список имён секций через запятую (`--sections a,b` или `--sections=a,b`); обрабатываются только указанные секции, `refresh_interval` при этом соблюдается. Требует включённого state (`global.state_file` или `refresh_interval > 0`): без state генератор завершится ошибкой, иначе индекс потерял бы невыбранные секции.
- `--force` — перегенерировать все выбранные секции, игнорируя `refresh_interval`.
- `--force-section a,b` — принудительно перегенерировать указанные секции (добавляются к выбранным); форма `--force-section=a,b` тоже работает. Как и `--sections`, требует включённого state.
- `--validate` — проверить конфиг и файловые пути без генерации sitemap, подключения к БД, чтения/записи state и создания файлов. Выход 0 при успехе, 1 при ошибке; с `--verbose` выводит эффективные параметры секций.
- `--example` — напечатать в stdout полную YAML-схему конфига с комментариями и значениями по умолчанию (не требует `--config`; удобно использовать как `sitemapgenerator --example > config.yaml`).
- `--help` — справка.
- `--verbose` — вывод прогресса на экран (перекрывает `global.verbose`, но не включает запись лога в файл).

Одновременный запуск генератора для одного и того же `output.index_file` блокируется lock-файлом `.sitemapgenerator-<hash>.lock` в каталоге индекса (хеш считается по абсолютному пути индекса). Разные сайты с одинаковым `index_file: '$sitemap.xml'`, но разными `output.directory`, друг другу не мешают.

Без `--config` (и без `--help`) выводится заголовок, ошибка `Missing required option: --config` и полная справка по опциям; код возврата 2.

### Пример конфигурации из CLI

```
sitemapgenerator --example > my_sitemap.yaml
sitemapgenerator --example | less
```

Печатает полную актуальную схему со всеми опциями, комментариями и дефолтными значениями.

### Проверка конфигурации

```
sitemapgenerator --config /path/to/my_sitemap.yaml --validate
sitemapgenerator --config /path/to/my_sitemap.yaml --validate --verbose
```

Проверяет YAML, схему и дополнительные файловые условия: существование/читаемость `file.path`/`csv.path` у включённых file/CSV-секций, доступность каталогов `output.directory`, `output.index_file`, `global.state_file` (если state используется) и секционных переопределений storage. Ничего не создаёт и не изменяет, в БД не ходит.

## Примеры конфигурации

В папке `/docs/example/`:

- `config.sitemap+db.yaml.example` — пример конфигурационного файла (YAML);
- `config.single-file.yaml.example` — пример конфигурации для режима `output.single_file: true` (один `<urlset>` в `output.index_file`, только разрешённые ключи секций);
- `config.sitemap+db.ini.example` — последняя версия с нативной поддержкой INI — 2.3.1, в версии 2.202.0 возвращена поддержка через легаси-адаптер.

## Безопасность доступа

Все настройки доступа к БД задаются в YAML-файлах. Предполагается, что конфиг-файлы недоступны посторонним; всё равно рекомендую создать для генерации сайтмэпа отдельного пользователя исключительно с правом SELECT:

```
CREATE USER 'sitemapcreator'@'localhost' IDENTIFIED BY 'sitemappassword';
GRANT SELECT ON database.* TO `sitemapcreator`@`localhost`;
FLUSH PRIVILEGES;
```

# Файл конфигурации (YAML)

Основные секции верхнего уровня:

- `global` — общие настройки и дефолты секций;
- `output` — куда и в каком виде писать sitemap-файлы;
- `limits` — лимиты файлов sitemap (необязательно);
- `sleep` — паузы между секциями/чанками (необязательно);
- `database` — настройки подключения к БД (необязательно, если нет SQL-секций);
- `root_page` — корневая страница сайта (необязательно);
- `sections` — одна или несколько секций.

Текущая схема (2.206+, иерархические блоки секций `url`/`sql`/`csv`/`file`/`sleep`) несовместима со старыми плоскими ключами секций и `global_settings` (алиасов нет).

## Legacy INI-конфигурация

Формат определяется по расширению файла: `.ini` — legacy INI, остальное — YAML. INI-файл читается адаптером и преобразуется в актуальную вложенную схему (2.206+):

- `[___GLOBAL_SETTINGS___]`: `sitehref` → `href`; `logging` → `verbose` (по умолчанию `true`, как раньше); `sitemaps_storage`/`sitemaps_href`/`sitemaps_mainindex`/`sitemaps_filename_separator`/`use_gzip`/`date_format_type` → `output.*` (`date_format_type`: `iso8601` → `iso8601`, иначе `Y-m-d`); `limit_urls`/`limit_bytes` → `limits.*` (дефолты `50000` и `50000000`); `sleep_between_sections`/`sleep_between_chunks` → `sleep.*`; `include_root_page` → `root_page`; `db_section_suffix` определяет секцию БД;
- `[___GLOBAL_SETTINGS:<suffix>___]` (по умолчанию `DATABASE`) → `database`; ключи `driver/hostname/port/username/password/database/charset/charset_collate` не переименовываются;
- остальные секции адаптер преобразует в актуальную вложенную схему: `url_*` → `url.*`, `sql_*` → `sql.*`, `filename` → `file.path`/`csv.path`, `csv_data_*`/`csv_delimiter`/`csv_enclosure` → `csv.*`, `sleep_between_*` → `sleep.*`; `lastmod` остаётся на уровне секции;
- для всех SQL-секций legacy INI принудительно выставляется `sql.fetch_mode: stream`; `ORDER BY` в `sql.data_request` не обязателен (валидатор выдаст предупреждение о не гарантированном порядке), `sql.count_request`/`sql.count_value` из старых INI игнорируются в stream.

Возможности текущих версий (2.200+: `refresh_interval`, `filename_mask`, `--example` и т.д.) документированы для YAML; legacy INI предназначен для существующих конфигураций 2.3.x.

## Секция `global`

```yaml
global:
  href: 'https://47news.ru/'                  # [ОБЯЗАТЕЛЬНО] URL сайта (с финальным слэшем)
  verbose: false                              # false: вывод на экран только с --verbose; true: всегда
  logging: false                              # true: писать лог в log_file независимо от verbose/--verbose
  log_file: '/var/log/sitemapgenerator.log'   # обязателен, если logging: true
  state_file: '$/.sitemap-state.json'         # '$' = каталог конфига (не output.directory); если не указан: <имя_конфига>.state.json
  suffix_width: 0                             # ширина номера файла: общее число цифр (0..10)
  starting_suffix: 1                          # первый номер файла секции
  refresh_interval: 0                         # период ротации; секунды или 10m/24h/7d/1w
  transactional: 'none'                       # none|partial|full (false = none, true = full)
```

- `verbose` и `logging` независимы: `verbose` управляет только выводом на экран, `logging` — только записью в `log_file`; ключ CLI `--verbose` включает только экран.
- `refresh_interval` принимает целое число секунд или строку вида `10m`, `24h`, `7d`, `1w`, а также комбинации `1h30m`. `0` — генерировать при каждом запуске.
- `state_file` поддерживает префикс `$` (каталог конфига). State ведётся только если `state_file` указан явно или хотя бы у одной включённой секции `refresh_interval > 0`; иначе state не читается и не создаётся.
- `transactional` управляет транзакционной записью multi-file sitemap: `'none'` (по умолчанию; boolean `false`) — без staging; `'partial'` — ошибка секции откатывает только её; `'full'` (boolean `true`) — ошибка любой секции или коммита откатывает весь набор (файлы секций, `output.index_file` и state, если он включён). Staging-каталоги создаются внутри целевых каталогов (на той же filesystem) и удаляются после завершения; для `output.single_file: true` ключ не применяется (одиночный файл и так пишется атомарно).

## Секция `output`

```yaml
output:
  directory: '/var/www/47news/www/sitemaps/'   # [ОБЯЗАТЕЛЬНО] каталог записи файлов sitemap
  public_href: 'https://47news.ru/sitemaps/'   # [ОБЯЗАТЕЛЬНО] публичный URL этого каталога
  index_file: '/var/www/47news/www/sitemap.xml' # [ОБЯЗАТЕЛЬНО] путь к sitemap.xml; '$' / '$/...' = output.directory (только здесь)
  filename_separator: '-'                      # разделитель префикса и номера файла
  gzip: true                                   # сжимать в .xml.gz
  date_format: 'iso8601'                       # 'iso8601' (c) | любой формат date(), напр. 'Y-m-d'
  single_file: false                           # см. «Single-file режим»
```

- `output.use_gzip` удалён: в YAML это жёсткая ошибка с подсказкой использовать `output.gzip`. В legacy INI-конфигах адаптер по-прежнему преобразует `use_gzip` в `output.gzip`.
- **Только для `output.index_file`**: префикс `$` (в том числе `$/...`) означает путь от `output.directory` (`$sitemap.xml` → `<output.directory>/sitemap.xml`, `$/sub/sitemap.xml` → `<output.directory>/sub/sitemap.xml`).
- В остальных местах конфига (`global.state_file`, `filename` у file/CSV-секций) `$` означает каталог файла конфигурации, **а не** `output.directory`.

### Single-file режим (`output.single_file`)

Опциональная надстройка для небольших сайтов: при `output.single_file: true` все включённые секции (в порядке конфига, включая `root_page`) сливаются в один `<urlset>`, который **атомарно пишется прямо в `output.index_file`**. Промежуточные файлы секций и `sitemapindex` не создаются; state не ведётся.

Ограничения (проверяются валидатором):

- `output.gzip: false` обязателен;
- нельзя `global.state_file` и `refresh_interval > 0` (глобально или в секции);
- `--sections` и `--force-section` запрещены — всегда генерируются все включённые секции;
- `limits.urls_per_file` и `limits.bytes_per_file` действуют суммарно на весь файл; при превышении — ошибка, старый `index_file` не изменяется, автосплита нет;
- в секциях разрешён только whitelist: top-level `enabled`, `source`, `lastmod`, `url`, `sql`, `csv`, `file`, `sleep`; в `url` — `location/priority/changefreq`, в `sql` — `fetch_mode/count_request/count_value/data_request/data_id/data_lastmod`, в `csv` — `path/data_id/data_lastmod/data_changefreq/data_priority/delimiter/enclosure`, в `file` — `path`, в `sleep` — `between_sections/between_chunks`. Ключи вывода/именования (`radical`, `filename_mask`, `suffix_width`, `starting_suffix`, `sitemaps_storage`, `site_href`, `use_gzip`), старые плоские ключи и любые неизвестные ключи — ошибка валидации;
- metadata URL'ов (`url.priority`/`url.changefreq`, CSV per-row значения, `priority: 0`) работают как в обычном режиме; при отсутствии значений теги не выводятся.

## Секция `limits`

```yaml
limits:
  urls_per_file: 50000       # 1..50000, по умолчанию 50000
  bytes_per_file: 50m        # байты; суффиксы b/k/m/g (и kb/mb/gb), 1024-кратные; по умолчанию 50m = 52 428 800
```

## Секция `sleep`

```yaml
sleep:
  between_sections: 0        # пауза (мс) после секции
  between_chunks: 0          # пауза (мс) между SQL-чанками (в stream — каждые urls_per_file строк)
```

## Секция `database`

Необязательная секция. Нужна, если есть включённые секции с `source: sql`:

```yaml
database:
  driver: 'mysql'            # mysql | pgsql | sqlite
  hostname: 'localhost'      # для sqlite — абсолютный путь к файлу БД
  username: 'sitemapcreator'
  password: 'sitemappassword'
  database: 'example'
  port: 3306
  charset: 'utf8mb4'
  charset_collate: 'utf8mb4_unicode_ci'
  sql_fetch_mode: 'auto'     # auto | stream | chunks; перекрывается в секции
```

### Режим SQL-выборки (`sql_fetch_mode`)

Задаётся в `database.sql_fetch_mode` и может быть переопределён в секции `sections.<name>.sql.fetch_mode` (в других местах не используется):

- `auto` (по умолчанию) — `stream` для MySQL и SQLite, `chunks` для PostgreSQL;
- `stream` — один потоковый запрос без `COUNT(*)` и без `LIMIT/OFFSET`-чанков; для MySQL PDO переключается в unbuffered-режим, строки читаются по одной и сразу уходят в XML-буфер. Сервер сортирует выборку один раз, нет повторных OFFSET-сканов и count-запроса; TCP backpressure естественно притормаживает поток. Размер файла sitemap определяется `limits.urls_per_file`/`limits.bytes_per_file`, прогресс и `sleep.between_chunks` считаются каждые `urls_per_file` строк;
- `chunks` — режим с `sql.count_request`/`sql.count_value` и чанками `LIMIT/OFFSET`.

В `stream` (и `auto` для MySQL/SQLite) `sql.count_request`/`sql.count_value` необязательны и не выполняются; в `chunks` — обязательны. Для больших таблиц рекомендуется составной индекс, покрывающий `WHERE` и `ORDER BY` (например, `(s_hidden, s_draft, id)`):

```sql
CREATE INDEX articles_s_hidden_s_draft_id_IDX ON articles (s_hidden, s_draft, id);
```

В MySQL/InnoDB это обычный B-tree; `USING HASH` в InnoDB не поддерживается (hash-индексы есть только у MEMORY-таблиц).

## Секция `root_page`

```yaml
root_page:
  enabled: true              # если секции нет или false — корневая страница не добавляется
  file_prefix: 'root'        # префикс имени файла (по умолчанию root)
```

## Секции сайтмапа

Данные берутся из источников `sql`, `file`, `csv`, `root`. Ключ секции — её имя.

### Секция с данными из БД

```yaml
sections:
  articles:
    source: 'sql'
    radical: 'articles'
    lastmod: 'NOW()'
    sql:
      fetch_mode: 'auto'        # перекрывает database.sql_fetch_mode
      data_request: 'SELECT id, lastmod FROM articles WHERE actual = 1 ORDER BY id'  # ORDER BY обязателен для chunks; в stream рекомендуется (без него — предупреждение); LIMIT добавляется автоматически (только для chunks)
      data_id: 'id'
      data_lastmod: 'lastmod'   # или 'NOW()' — текущее время
    url:
      location: 'articles/%s/'
      priority: 0.5
      changefreq: 'daily'
```

### Секция с данными из текстового файла

```yaml
sections:
  countries:
    source: 'file'
    file:
      path: '$/countries.txt'          # '$' — каталог файла конфигурации (не output.directory); относительный путь — от каталога конфига
    url:
      location: 'countries/%s/'
      priority: 0.5
      changefreq: 'weekly'
    lastmod: 'NOW()'
```

Пустая строчка пропускается. Строка `/` означает корень сайта.

### Секция с данными из CSV-файла

```yaml
sections:
  products:
    source: 'csv'
    lastmod: 'NOW()'                 # fallback для строк без даты
    csv:
      path: '$/products.csv'
      data_id: 'slug'                # обязательная колонка с идентификатором
      data_lastmod: 'updated'        # необязательно
      data_changefreq: 'frequency'   # необязательно
      data_priority: 'weight'        # необязательно
      delimiter: ','                 # однобайтовый, по умолчанию ','
      enclosure: '"'                 # однобайтовый, по умолчанию '"', должен отличаться от разделителя
    url:
      location: 'products/%s/'
      priority: 0.5
      changefreq: 'weekly'           # fallback для строк
```

- первая строка — обязательный заголовок; UTF-8 BOM допускается; столбцы ищутся по имени, порядок произвольный; пустые строки пропускаются;
- `csv.delimeter` / `csv_delimeter` (с одной `l`) — **не алиас**: ошибка валидации с подсказкой использовать `csv.delimiter`;
- `lastmod`: непустая ячейка используется как дата (проверяется, ошибка содержит номер записи); пустая ячейка или отсутствие колонки — fallback на `lastmod` секции (по умолчанию `NOW()` → текущее время);
- `changefreq`/`priority`: непустая ячейка валидируется (`always..never`, число 0..1) и перекрывает секцию; пустая ячейка или отсутствие колонки — значение из `url.changefreq`/`url.priority`; если в секции они не заданы, соответствующие XML-элементы не выводятся;
- `priority: 0` выводится как `<priority>0</priority>`; значения форматируются как decimal без экспоненты;
- `csv.path` проверяется в `--validate`; для CSV в state пишутся `path/mtime/size/md5` и ID из `csv.data_id` (`id_first/id_last/ids_md5`).

### Секция корня сайта

Обычно создаётся через `root_page`. Явная секция:

```yaml
sections:
  root:
    source: 'root'
    radical: 'root'
    url:
      location: '%s'
      priority: 1
      changefreq: 'always'
    lastmod: 'NOW()'
```

### Общие опции секций

- `enabled: 0` — отключить секцию (по умолчанию включена).
- `radical` — корень имени файла (`articles-1`, `articles-2`, ...), по умолчанию имя секции.
- `filename_mask` — маска имени файла с ровно одним `%s` и без расширения (например `articles-%s`); `.xml`/`.xml.gz` добавляется автоматически.
- `suffix_width` — ширина номера файла: общее число цифр (int 0..10; 0 — без паддинга, 2 — `01`, `02`, 5 — `00001`).
- `starting_suffix` — первый номер файла секции (по умолчанию 1).
- `refresh_interval` — минимальный интервал между успешными генерациями секции; перекрывает `global.refresh_interval`.
- `lastmod` — fallback lastmod для file/CSV/root (`NOW()` или дата).
- `use_gzip` — перекрывает `output.gzip` для секции.
- `sitemaps_storage` — перекрывает `output.directory` для секции.
- `site_href` — перекрывает `global.href` для секции.

Блоки секции (иерархическая схема 2.206.0):

- `url`: `location` (sprintf-маска), `priority` (0..1), `changefreq` (`always..never`);
- `sql`: `fetch_mode` (`auto|stream|chunks`), `count_request`, `count_value`, `data_request`, `data_id`, `data_lastmod`;
- `csv`: `path`, `data_id`, `data_lastmod`, `data_changefreq`, `data_priority`, `delimiter`, `enclosure`;
- `file`: `path`;
- `sleep`: `between_sections`, `between_chunks`.

Старые плоские ключи секций (`url_*`, `sql_*`, `csv_data_*`, `csv_delimiter`, `csv_enclosure`, `filename`, `sleep_between_*`, секционный `sql_fetch_mode`) — **жёсткая ошибка** с подсказкой нового пути. Неизвестные ключи в `global`, `output`, `limits`, `sleep`, `database`, `root_page`, на верхнем уровне секции и внутри блоков `url`/`sql`/`csv`/`file`/`sleep` — **ошибка валидации**.

# Инкрементальная генерация и ротация секций

Для больших сайтов секции можно разделить на «базовые» (редко меняются) и «актуальные» (меняются часто), как rotate-индексы в Sphinx/Manticore. Генератор расписание не хранит — его запускает внешний крон, а период задаётся `refresh_interval`.

Секция перегенерируется, если:
- нет успешной записи в state;
- истёк `refresh_interval` с момента последней успешной генерации;
- изменился конфиг или содержимое источника (`config_hash` / метаданные file-секции);
- пропал хотя бы один сгенерированный файл;
- сменились параметры БД (`driver/hostname/port/database/username`);
- передан `--force` / `--force-section` или секция выбрана впервые.

Если ничего генерировать не нужно, генератор не подключается к БД и не переписывает `sitemap.xml`/state.

Если все секции вернули 0 URL, это нормальный успешный результат: старые файлы секций удаляются, state обновляется (`files: []`, `urls_total: 0`), а `sitemap.xml` перезаписывается пустым валидным `<sitemapindex>` (без элементов `<sitemap>`); для `output.single_file: true` пишется пустой `<urlset>`. Код возврата 0.

При ошибке секции код возврата ненулевой. Поведение зависит от режима:
- в `output.single_file: true` файл пишется атомарно целиком в конце — старый `index_file` при ошибке не меняется;
- в multi-file режиме с `global.transactional: 'none'` (по умолчанию, `false`) файлы секции пишутся в `output.directory` по мере заполнения: при ошибке **до записи первого файла** старые файлы целы; при ошибке **в середине секции** уже записанные новые файлы могли заменить старые. Статус упавшей секции в state становится `error` (с сохранением старых файлов в записи), после цикла секций индекс и state пересобираются из консистентного состояния: успешные секции — с новыми файлами, упавшая — со старыми; `sitemap.xml` при этом переписывается (с тем же составом файлов упавшей секции);
- в multi-file режиме с `global.transactional: 'partial'` файлы каждой секции пишутся в staging и заменяют старые только после успешной генерации секции; ошибка секции отменяет только её (старые файлы секции и её файлы в индексе сохраняются, в state — статус `error`), остальные секции коммитятся, индекс и state пересобираются из консистентного состояния, код возврата ненулевой;
- в multi-file режиме с `global.transactional: 'full'` (`true`) все файлы секций, новый индекс и state (если state включён явно или через `refresh_interval > 0`) готовятся в staging; коммит выполняется только после успешной генерации всех секций, при любой ошибке генерации или коммита старые файлы/индекс/state восстанавливаются из backup и остаются нетронутыми, статус `error` в state не записывается.
- Staging и backup находятся в скрытых временных каталогах внутри целевых каталогов и удаляются после успешного коммита или отката. POSIX не даёт атомарного rename группы файлов: при `kill -9` в момент коммита возможна частичная замена, но при любых ошибках приложения/генерации/лимитов откат корректен.

Пример:

```yaml
global:
  href: 'https://47news.ru/'
  refresh_interval: '24h'

database:
  driver: 'mysql'
  hostname: 'localhost'
  username: 'sitemapcreator'
  password: 'sitemappassword'
  database: '47news'

output:
  directory: '/var/www/47news/www/sitemaps/'
  public_href: 'https://47news.ru/sitemaps/'
  index_file: '$sitemap.xml'

sections:
  articles_base:
    source: sql
    filename_mask: 'articles-%s'
    suffix_width: 2
    starting_suffix: 0
    refresh_interval: '24h'
    sql:
      data_request: "SELECT id, cdate FROM articles WHERE date_add < CURDATE() ORDER BY id"
      data_id: 'id'
      data_lastmod: 'cdate'
    url:
      location: 'articles/%s/'

  articles_today:
    source: sql
    filename_mask: 'articles-today-%s'
    starting_suffix: 0
    refresh_interval: '10m'
    sql:
      data_request: "SELECT id, cdate FROM articles WHERE date_add >= CURDATE() ORDER BY id"
      data_id: 'id'
      data_lastmod: 'cdate'
    url:
      location: 'articles/%s/'
```

State-файл (JSON, атомарная запись, версия 2) хранит:

- на верхнем уровне — идентификацию БД без пароля (`driver/hostname/port/database/username`);
- по секции — `status`, `generated_at`, `next_run_at`, `config_hash`, `query_fingerprint`, `source` (SQL-запросы/параметры либо метаданные file-источника: путь, `mtime`, `size`, `md5`), `urls_total`, `starting_suffix`;
- `files[]` — по каждому файлу `name`, `urls`, `id_first`, `id_last`, `ids_md5` (`md5(implode(',', $ids))`).

`sitemap.xml` собирается из state по всем включённым секциям в порядке конфига. Изменение `file`-источника или конфига секции перегенерирует её вне зависимости от TTL. State версии 1 при обновлении до 2.200.0 считается несовместимым: секции перегенерируются, ошибки нет.

# Ссылки

- [Спецификация Sitemap](https://www.sitemaps.org/ru/protocol.html)
- [библиотека XMLWriter](http://php.net/manual/ru/book.xmlwriter.php)
- [W3C Datetime Specification](https://www.w3.org/TR/NOTE-datetime)

# Совместимость

Требуется PHP 8.2 и выше. Основной формат — YAML; legacy INI-конфиг поддерживается через адаптер (определяется по расширению `.ini`).

# Сторонний код

`src/Io/TemporaryDirectory/` (`TemporaryDirectory.php` и исключения пакета) портированы из [spatie/temporary-directory](https://github.com/spatie/temporary-directory), лицензия MIT, copyright Spatie. Используются для создания staging-каталогов при транзакционной записи; оригинальный репозиторий и текст лицензии доступны по ссылке.

# Лицензия

MIT
