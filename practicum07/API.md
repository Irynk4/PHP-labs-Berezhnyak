# API бронювання (rooms) — специфікація

Єдина точка входу: `api.php`. Усі відповіді — JSON (`Content-Type: application/json; charset=utf-8`).

## Формат відповіді

Успіх:
```json
{ "success": true, "data": ... }
```
Помилка:
```json
{ "success": false, "error": "опис", "field": "назва_поля" }
```
`field` присутнє лише для помилок валідації (400). Із параметром `debug=1` до успішної відповіді списку додається `meta`.

## Ресурс `rooms`

Поля: `id`, `number` (рядок, до 100 символів, унікальний), `capacity` (ціле, 1…4294967295), `price_per_night` (число, 0.01…99999999.99).
Список також повертає `same_capacity_count` — кількість кімнат із такою самою місткістю.

| Метод і URL | Опис | Коди |
|---|---|---|
| `GET api.php?resource=rooms` | Список кімнат. Фільтр `&min_capacity=N` | 200, 400 |
| `GET api.php?resource=rooms&id=N` | Одна кімната | 200, 400, 404 |
| `POST api.php?resource=rooms` | Створення. Тіло JSON: `number`, `capacity`, `price_per_night` | 201, 400, 409 |
| `POST api.php?resource=rooms&action=book&id=N` | Бронювання. Тіло JSON: `check_in`, `check_out` (YYYY-MM-DD), `guest_name?` | 201, 400, 404, 409 |
| інші методи | `Allow: GET, POST` | 405 |
| невідомий `resource` | | 404 |

### Параметри профайлінгу (практикум №7)

| Параметр | Значення | Дія |
|---|---|---|
| `debug` | `1` | додає `meta`: `mode`, `time_ms`, `peak_memory_mb`, `sql_queries`, `cache` (`hit`/`miss`/`off`) |
| `mode` | `optimized` (за замовчуванням), `legacy` | `legacy` — вихідна реалізація з N+1 і без кешу (для порівняння «до/після»); інше значення → 400 |

### Валідація (400)

- `number`, `guest_name`: лише рядок (або число для `number`); масив, об'єкт, `true/false` → 400.
- `capacity`, `min_capacity`, `id`: ціле від 1 до 4294967295; завелике значення → 400 (а не 500).
- `price_per_night`: число або рядок із цифр, від 0.01 до 99999999.99; завелике → 400.
- `check_in` / `check_out`: дата `YYYY-MM-DD`, `check_in` не в минулому, `check_out` пізніше за `check_in`.

### Кешування (практикум №7)

Список кімнат (`findAvailable($capacity)`) кешується у файлі на 60 секунд окремо для кожного значення `min_capacity`.
Після успішного `POST rooms` кеш скидається явно, тому нова кімната з'являється у списку одразу.

## Приклади відповідей

`GET api.php?resource=rooms&min_capacity=40&debug=1`
```json
{
  "success": true,
  "data": [
    { "id": 12, "number": "S-00012", "capacity": 41, "price_per_night": "1250.00", "same_capacity_count": 98 }
  ],
  "meta": { "mode": "optimized", "time_ms": 3.1, "peak_memory_mb": 2, "sql_queries": 1, "cache": "miss" }
}
```

`POST api.php?resource=rooms` з `{"number":["a"],"capacity":2,"price_per_night":1000}`
```json
{ "success": false, "error": "Поле number має бути рядком.", "field": "number" }
```
