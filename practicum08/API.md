# API бронювання — специфікація (практикуми №6–8)

Єдина точка входу: `api.php`. Усі відповіді — JSON (`Content-Type: application/json; charset=utf-8`).

## Формат відповіді

Успіх: `{ "success": true, "data": ... }`
Помилка: `{ "success": false, "error": "опис", "field": "назва_поля" }` (`field` — лише для 400).

У JSON символи `< > & ' "` віддаються як `<` тощо (`JSON_HEX_*`), заголовки `X-Content-Type-Options: nosniff` і `Content-Security-Policy: default-src 'none'`.

## CSRF-захист (практикум №8)

Усі `POST` потребують токена сесії:

1. Токен видає `index.php` (`<meta name="csrf-token">`) або `GET api.php?resource=csrf` → `{"success":true,"data":{"csrf_token":"…"}}`.
2. Клієнт надсилає його в заголовку `X-CSRF-Token: …` (або в полі `csrf_token` тіла запиту).
3. Токен прив'язаний до сесії (cookie `practicum08_sid`, HttpOnly, SameSite=Lax). Без токена, з чужим/старим токеном або без cookie сесії — **403** `{"success":false,"error":"Недійсний або відсутній CSRF-токен…"}`; дія не виконується.

Приклад (curl, cookie зберігається у файлі):
```
curl -s -c jar.txt "http://localhost/practicum08/api.php?resource=csrf"
curl -s -b jar.txt -X POST "http://localhost/practicum08/api.php?resource=rooms" ^
  -H "Content-Type: application/json" -H "X-CSRF-Token: <токен>" ^
  -d "{\"number\":\"701\",\"capacity\":2,\"price_per_night\":1800}"
```

## Ресурси

| Запит | Опис | Коди |
|---|---|---|
| `GET ?resource=csrf` | токен поточної сесії | 200 |
| `GET ?resource=rooms[&min_capacity=N]` | список кімнат (+ `same_capacity_count`) | 200, 400 |
| `GET ?resource=rooms&id=N` | одна кімната | 200, 400, 404 |
| `POST ?resource=rooms` | створення: `number`, `capacity`, `price_per_night` | 201, 400, 403, 409 |
| `POST ?resource=rooms&action=book&id=N` | бронювання: `check_in`, `check_out`, `guest_name?` | 201, 400, 403, 404, 409 |
| `GET ?resource=bookings[&room_id=N]` | список бронювань (до 100) | 200, 400 |
| `POST ?resource=bookings&action=cancel&id=N` | скасування (видалення) бронювання | 200, 400, 403, 404 |
| `GET ?resource=bookings&action=cancel&id=N` | **не виконується**: зміна даних за GET заборонена | 405 |
| інші методи / невідомий `resource` | `Allow` у заголовку для 405 | 405 / 404 |

### Діагностика (практикум №7)

`debug=1` додає `meta` (час, пам'ять, кількість SQL, статус кешу), `mode=legacy` вмикає N+1 без кешу.
Обидва доступні **лише з localhost** (`REMOTE_ADDR` 127.0.0.1 / ::1): `mode=legacy` з іншої адреси → 403, `debug` ігнорується.

### Валідація (400)

- `number`, `guest_name`: рядок або ціле; масив, об'єкт, bool, дріб, керівні символи (`\u0000`–`\u001F`, `\u007F`), некоректний UTF-8 → 400.
- `number` ≤ 100, `guest_name` ≤ 150 символів.
- `capacity`, `min_capacity`, `room_id`, `id`: ціле 1…4294967295.
- `price_per_night`: число 0.01…99999999.99.
- `check_in` / `check_out`: `YYYY-MM-DD`, існуюча дата; `check_in` не в минулому; `check_out` пізніше за `check_in`.
- некоректний JSON, JSON-скаляр замість об'єкта → 400.

### Помилки сервера (500)

Користувач бачить лише загальне повідомлення; деталі (`PDOException` тощо) пишуться в `error_log()`.
