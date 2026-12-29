1) Отметить, что при запросах вида

```sql
SELECT id, cdate FROM articles WHERE s_hidden = 0 AND s_draft = 0
```
рекомендуется составной индекс по s_hidden+s_draft

```sql
CREATE INDEX articles_s_hidden_IDX USING HASH ON articles (s_hidden,s_draft);
```

Записать в документацию!

2) сделать выгрузку из БД чанками, с паузой после каждого (если есть соотв опции) — [DONE: SqlProvider + sleep_between_chunks]

3) добавить возможность запускать секции поименно — [DONE: --sections articles,countries]

4) переписать на PHP8 и скомпилировать в require humbug/box — [DONE: PHP 8.2+, box 4.7.0]

5) Порезать пакет на классы и загружать их автолоадером, который будет собирать PHAR — [DONE: src/ + PSR-4]

6) логирование через AppLogger? — [DELEGATED: Messenger поверх karelwintersky/arris.toolkit.cli-console]

Точно есть? 

7) добавить ключ --verbose без которого ничего не выводится (если только в syslog) — [DONE: global.verbose / global.logging разделены в 2.200.0]

8) переписать на PHP8.2+ — [DONE]

9) Перевести конфиг на YAML (symfony/yaml) — [DONE]

10) Перейти на karelwintersky/arris.database и karelwintersky/arris.toolkit.cli-console — [DONE]

11) Собрать PHAR без vendor-файлов, но с классами зависимостей — [DONE: box force-autodiscovery]

12) Протестировать PHAR-сборку end-to-end — [DONE]


## Перенесено 29.12.2026 из TODO_NEWCONFIG.md

### Переименование ключей секций - рассматривается

- `sections.*.radical` -> `sections.*.file_prefix`

неясно зачем

- `sections.*.url_location` -> `sections.*.location`

Разумно

- `sections.*.url_priority` -> `sections.*.priority`

Разумно

- `sections.*.url_changefreq` -> `sections.*.changefreq`

Разумно

- `sections.*.site_href` / `sitehref` -> `sections.*.href`

Хм...

- `sections.*.use_gzip` -> `sections.*.output.gzip` (вложенный блок output)

Вложенный блок output отказать! 

- `sections.*.sitemaps_storage` -> `sections.*.output.directory` (вложенный блок output)

Вложенный блок output отказать!

- `sections.*.sleep_between_sections` / `sleep_between_chunks` -> `sections.*.sleep.between_sections` / `between_chunks` (вложенный блок sleep)

Вложенный блок sleep отказать!

### Вложенные блоки секций

- SQL-секция: сгруппировать плоские ключи в блок `sql:`
  - `sql_count_request` -> `sql.count`
  - `sql_count_value` -> `sql.count_column`
  - `sql_data_request` -> `sql.data`
  - `sql_data_id` -> `sql.id_column`
  - `sql_data_lastmod` объединить с общим `lastmod`
- File-секция: `filename` -> `file.path`

а смысл? 

### lastmod - легаси

- заменить магическую строку `'NOW()'` на токен `'now'` (сейчас поддержаны `'NOW()'` и фиксированная дата/колонка)

А смысл? Пускай будет магическая строка NOW()

### Прочее

- Разбиение `GlobalSettings` на DTO-блоки (App/Site/Output/Limits/Throttle/RootPage) — опционально, архитектурное

I like it.

