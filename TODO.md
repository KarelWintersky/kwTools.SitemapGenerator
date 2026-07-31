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

6) добавить ключ --verbose без которого ничего не выводится (если только в syslog) — [DONE: --verbose перекрывает logging]

7) переписать на PHP8.2+ — [DONE]

8) Перевести конфиг на YAML (symfony/yaml) — [DONE]

9) Перейти на karelwintersky/arris.database и karelwintersky/arris.toolkit.cli-console — [DONE]

10) Собрать PHAR без vendor-файлов, но с классами зависимостей — [DONE: box force-autodiscovery]

11) Протестировать PHAR-сборку end-to-end — [DONE]
