1) Отметить, что при запросах вида

```sql
SELECT id, cdate FROM articles WHERE s_hidden = 0 AND s_draft = 0
```
рекомендуется составной индекс по s_hidden+s_draft

```sql
CREATE INDEX articles_s_hidden_IDX USING HASH ON articles (s_hidden,s_draft);
```

2) сделать выгрузку из БД чанками, с паузой после каждого (если есть соотв опции) — [DONE: SqlProvider + sleep_between_chunks]

3) добавить возможность запускать секции поименно — [DONE: --sections articles,countries]

4) переписать на PHP8 и скомпилировать в require humbug/box — [DONE: PHP 8.2+, box 4.7.0]

5) Порезать пакет на классы и загружать их автолоадером, который будет собирать PHAR — [DONE: src/ + PSR-4]

6) логирование через AppLogger? — [DELEGATED: Messenger поверх karelwintersky/arris.toolkit.cli-console]

6) добавить ключ --verbose без которого ничего не выводится (если только в syslog) — [DONE: global.verbose / global.logging разделены в 2.200.0]

7) переписать на PHP8.2+ — [DONE]

8) Перевести конфиг на YAML (symfony/yaml) — [DONE]

9) Перейти на karelwintersky/arris.database и karelwintersky/arris.toolkit.cli-console — [DONE]

10) Собрать PHAR без vendor-файлов, но с классами зависимостей — [DONE: box force-autodiscovery]

11) Протестировать PHAR-сборку end-to-end — [DONE]


## Не реализовано из TODO_NEWCONFIG.md (перенесено 29.12.2026)

### Переименование ключей секций
- `sections.*.radical` -> `sections.*.file_prefix`
- `sections.*.url_location` -> `sections.*.location`
- `sections.*.url_priority` -> `sections.*.priority`
- `sections.*.url_changefreq` -> `sections.*.changefreq`
- `sections.*.site_href` / `sitehref` -> `sections.*.href`
- `sections.*.use_gzip` -> `sections.*.output.gzip` (вложенный блок output)
- `sections.*.sitemaps_storage` -> `sections.*.output.directory` (вложенный блок output)
- `sections.*.sleep_between_sections` / `sleep_between_chunks` -> `sections.*.sleep.between_sections` / `between_chunks` (вложенный блок sleep)

### Вложенные блоки секций
- SQL-секция: сгруппировать плоские ключи в блок `sql:`
  - `sql_count_request` -> `sql.count`
  - `sql_count_value` -> `sql.count_column`
  - `sql_data_request` -> `sql.data`
  - `sql_data_id` -> `sql.id_column`
  - `sql_data_lastmod` объединить с общим `lastmod`
- File-секция: `filename` -> `file.path`

### lastmod
- заменить магическую строку `'NOW()'` на токен `'now'` (сейчас поддержаны `'NOW()'` и фиксированная дата/колонка)

### database
- `hostname` -> `host`
- `username` -> `user`
- `database` -> `name`
- `charset_collate` -> `collation`

### Прочее
- Разбиение `GlobalSettings` на DTO-блоки (App/Site/Output/Limits/Throttle/RootPage) — опционально, архитектурное
- Миграция прод-конфига 47news (`/etc/ajur/47news/sitemap.47news.yaml`) на актуальную схему (если ещё актуально)
- Опциональный автодетект старой плоской схемы конфига — не реализовывать (решено: жёсткая схема без алиасов)
