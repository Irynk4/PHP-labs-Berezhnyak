# Практикум 7: Експерименти з підвищеним навантаженням — оптимізація серверних скриптів (Варіант 8)

**Виконала:** _Бережняк Ірина Юріївна, група ІО-43_  
**Домен:** система бронювання (готель / зали). Ендпоінт навантаження: `resource=rooms`.

Проєкт розвиває API з практикуму №6. Варіант 8: індекс на `capacity`, N+1 «кількість кімнат із такою самою місткістю», кеш `findAvailable($capacity)`.

## Структура проєкту

- `api.php` — єдина точка входу API (П6) + профайлінг (`debug=1`) та режим порівняння `mode=legacy`.
- `rooms.php` — `listRoomsLegacy()` (N+1, «до»), `findAvailable()` (один запит + кеш, «після»).
- `cache.php` — файловий кеш із TTL 60 с і явною інвалідацією.
- `db.php` — підключення PDO; `CountingPDO` рахує SQL-запити (крок 3).
- `schema.sql` — таблиці `rooms` та `bookings`; `optimize.sql` — EXPLAIN і `CREATE INDEX` (крок 4).
- `seed.php` — наповнення тестовими кімнатами; `bench.php` — вимірювання без вебсервера.
- `index.php`, `style.css`, `script.js` — клієнт; `API.md` — специфікація API.

## Запуск (XAMPP)

1. Скопіюйте папку `practicum07` у `C:\xampp\htdocs\`, запустіть Apache і MySQL.
2. У phpMyAdmin виконайте `schema.sql` у базі `practicum4`.
3. Наповніть таблицю тестовими даними (з теки проєкту; `php.exe` має бути в PATH або вкажіть `C:\xampp\php\php.exe`):
   ```
   php seed.php 5000
   ```
4. Клієнт: <http://localhost/practicum07/index.php>

## Виконання кроків

### Кроки 1, 3. Профайлінг і лічильник SQL

`api.php` вимірює `microtime(true)` і `memory_get_peak_usage(true)`, а `CountingPDO` лічить `query()`/`execute()`. З параметром `debug=1` ці значення повертаються в полі `meta` і пишуться в `error_log`:

```
http://localhost/practicum07/api.php?resource=rooms&mode=legacy&debug=1
http://localhost/practicum07/api.php?resource=rooms&debug=1
```

Без вебсервера: `php bench.php 0 5` (мін. місткість 0 = усі кімнати, 5 повторів).

### Кроки 2, 7. Навантажувальне тестування (ab)

```
C:\xampp\apache\bin\ab.exe -s 300 -n 50 -c 5 "http://localhost/practicum07/api.php?resource=rooms&mode=legacy"
C:\xampp\apache\bin\ab.exe -s 300 -n 50 -c 5 "http://localhost/practicum07/api.php?resource=rooms"
```

Фіксуйте `Requests per second`, `Time per request (mean)` і `Failed requests`. Для чесного «до» виконуйте тест без індексу (до кроку 4).

### Крок 4. Індекс на `capacity`

Виконайте по черзі блоки з `optimize.sql`: `EXPLAIN` → `CREATE INDEX idx_rooms_capacity ON rooms (capacity)` → `EXPLAIN`. Запишіть `type` і `rows` до і після (очікується перехід `ALL` → `range`).

### Крок 5. Усунення N+1

`listRoomsLegacy()` для кожної кімнати робить окремий `SELECT COUNT(*) ... WHERE capacity = :capacity`. `queryRoomsWithCounts()` замінює це одним запитом із підзапитом `GROUP BY capacity`, тому кількість запитів падає з `1 + N` до `1`. Обидві реалізації повертають однакові дані.

### Крок 6. Кеш `findAvailable($capacity)`

Результат кешується у файлі на 60 секунд окремо для кожного `min_capacity`. Після успішного створення кімнати (`POST resource=rooms`) кеш скидається явно (`FileCache::clear()`); без змін даних він застаріває за TTL. Статус видно в `meta.cache` (`hit`/`miss`).

## Звіт «до / після»

Вимірювання виконано на локальній машині (Windows, XAMPP: Apache 2.4.58, PHP 8.2.12, MySQL/InnoDB), кількість кімнат у таблиці — **5013**:

| Показник | До (legacy) | Після (optimized) |
|---|---|---|
| Час виконання одного виклику, мс (`meta.time_ms` / `bench.php`) | 3684.06 | 44.02 (miss) / 15.68 (hit) |
| Пікова пам'ять, МБ | 6.00 | 6.00 |
| SQL-запитів на виклик | 5014 (`1 + N`) | 1 (miss) / 0 (hit) |
| `EXPLAIN`: type / rows (`capacity >= 40` / `>= 55`) | ALL / 5013 | range / 1 (`capacity >= 55`) |
| Requests per second (`ab -s 300 -n 50 -c 5`) | 0.23 | 92.59 |
| Time per request (mean), мс | 21468.303 | 54.000 |
| Failed requests | 0 | 0 |

**Пояснення:** замість окремого SQL-запиту на кожну кімнату тепер виконується один запит із `GROUP BY` (а повторні виклики віддаються з файлового кешу без звернення до БД), індекс на `capacity` дозволяє СУБД не сканувати всю таблицю при селективному фільтрі за місткістю (`range` замість `ALL`), тому зростає кількість запитів на секунду (з 0.23 до 92.59 req/sec), а середній час відповіді падає (з 21.47 с до 54 мс).
