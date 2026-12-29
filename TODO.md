1) Отметить в документации рекомендацию по индексам для SQL-выборок с фильтрами/ORDER BY.

Для запросов вида:

```sql
SELECT id, cdate FROM articles WHERE s_hidden = 0 AND s_draft = 0 ORDER BY id
```

рекомендуется составной индекс, покрывающий `WHERE` и `ORDER BY` (в MySQL/InnoDB — обычный B-tree; `USING HASH` в InnoDB не поддерживается):

```sql
CREATE INDEX articles_s_hidden_s_draft_id_IDX ON articles (s_hidden, s_draft, id);
```

Записать в README (раздел про SQL-секции / производительность).

2) (Опционально) Интеграция PSR-3 / AppLogger вместо собственного Messenger? Сейчас логирование реализовано в `Messenger` (`global.verbose` — экран, `global.logging` + `global.log_file` — файл), зависимости от `karelwintersky/arris.logger` нет. Оставить как есть или сделать адаптер позже.
