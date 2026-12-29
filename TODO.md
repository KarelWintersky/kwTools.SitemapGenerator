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

### Переименование ключей секций

- `sections.*.radical` -> `sections.*.file_prefix`
  - [ОТКЛОНЕНО] неясно зачем; `radical` остаётся (полный контроль имени файла уже дают `filename_mask`, `suffix_width`, `starting_suffix`).

- `sections.*.url_location` -> `url.location`
  - [DONE: 2.206.0] перенесено в блок `url` как `url.location`.

- `sections.*.url_priority` -> `url.priority`
  - [DONE: 2.206.0] `url.priority`.

- `sections.*.url_changefreq` -> `url.changefreq`
  - [DONE: 2.206.0] `url.changefreq`.

- `sections.*.site_href` / `sitehref` -> `sections.*.href`
  - [ЧАСТИЧНО / ОБСУЖДАЕТСЯ] `site_href` остался override для `global.href`; старый алиас `sitehref` пока читается в `Section::fromArray`.
  - Предложение: оставить `site_href` (явно указывает, что перекрывается `global.href`), от переименования в `href` отказаться (можно спутать с `url.location`); legacy-алиас `sitehref` удалить в `3.0.0` как жёсткую ошибку.

- `sections.*.use_gzip` -> `sections.*.output.gzip` (вложенный блок output)
  - [ОТКЛОНЕНО] вложенный `output` в секции не вводим; `use_gzip` остаётся override `output.gzip`.

- `sections.*.sitemaps_storage` -> `sections.*.output.directory` (вложенный блок output)
  - [ОТКЛОНЕНО] вложенный `output` в секции не вводим; `sitemaps_storage` остаётся override `output.directory`.

- `sections.*.sleep_between_sections` / `sleep_between_chunks` -> `sleep.*`
  - [DONE: 2.206.0] перенесены в блок `sleep` (`between_sections`, `between_chunks`). Более ранняя пометка «вложенный sleep отказать» устарела — блок принят в иерархии 2.206.0.

### Вложенные блоки секций

- [DONE: 2.206.0] SQL-секция сгруппирована в блок `sql:`:
  - `sql_count_request` -> `sql.count_request`
  - `sql_count_value` -> `sql.count_value`
  - `sql_data_request` -> `sql.data_request`
  - `sql_data_id` -> `sql.data_id`
  - `sql_data_lastmod` -> `sql.data_lastmod` (объединение с общим `lastmod` не делали: `lastmod` остался fallback на уровне секции)
  - `sql_fetch_mode` / `offset` / `limit` -> `sql.fetch_mode` / `sql.offset` / `sql.limit`
- [DONE: 2.206.0] CSV-секция сгруппирована в блок `csv:` (`path`, `data_id`, `data_lastmod`, `data_changefreq`, `data_priority`, `delimiter`, `enclosure`).
- [DONE: 2.206.0] File-секция: `filename` -> `file.path`.
- [DONE: 2.206.0] `sleep`: `between_sections`, `between_chunks`.
- [DONE: 2.206.0] Старые плоские ключи секций — жёсткая ошибка с подсказкой нового пути; неизвестные ключи — warning + игнорирование (в `3.0.0` станут ошибкой).

### lastmod - легаси

- заменить магическую строку `'NOW()'` на токен `'now'`
  - [ОТКЛОНЕНО] оставляем `'NOW()'` (наряду с колонкой/фиксированной датой) — привычно и работает.

### DTO-блоки

- [DONE: 2.206.0] DTO-блоки секций: `SqlSettings`, `UrlSettings`, `CsvSettings`, `FileSettings`, `SleepSettings` в `src/Config/Settings/`; `Section` использует их.
- [TODO] Разбиение `GlobalSettings` на DTO-блоки (`App/Global`, `Site/Href`, `Output`, `Limits`, `Sleep`, `RootPage`) — архитектурное, без изменения формата конфига.
  - Предложение по решению: вынести поля по блокам в `src/Config/Settings/` (`OutputSettings`, `LimitsSettings`, `SleepSettings`, `RootPageSettings` + глобальные `href/verbose/logging/logFile/stateFile/suffixWidth/offset/limit/startingSuffix/refreshInterval`); `Config` хранит отдельные readonly-объекты вместо одного `GlobalSettings`; на переходный период можно оставить `GlobalSettings` фасадом/агрегатом, чтобы не ломать потребителей; обновить `Generator`, `ConfigPreflight`, `Command`, `ExampleScheme`, `SingleFile*`, тесты. Конфиг и CLI не затрагиваются — только внутренняя структура.
