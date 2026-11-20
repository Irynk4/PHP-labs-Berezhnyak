# Практикум 6: Розробка власного прикладного програмного інтерфейсу (API) (Варіант 8)

**Виконала:** _Бережняк Ірина Юріївна, група ІО-43_

Реалізація REST-подібного API з єдиною точкою входу (`api.php`) та демонстраційного клієнта (`index.php`) для системи бронювання готельних номерів і конференц-залів.

## Структура проєкту

- `api.php` — єдина точка входу API (обробка маршрутів, валідація даних, перевірка конфліктів бронювання, повернення JSON та HTTP-статусів).
- `db.php` — підключення до бази даних MySQL (`practicum4`) через PDO.
- `schema.sql` — SQL-скрипт для створення таблиць `rooms` та `bookings` і наповнення тестовими даними.
- `index.php`, `style.css`, `script.js` — клієнтський веб-інтерфейс для взаємодії з API через `fetch()`.
- `API.md` — специфікація ендпоінтів, форматів запитів і відповідей.

## Як запустити локально (XAMPP)

1. Скопіюйте папку проєкту `practicum06` у директорію `C:\xampp\htdocs\`.
2. Запустіть модулі **Apache** та **MySQL** у **XAMPP Control Panel**.
3. Відкрийте phpMyAdmin (`http://localhost/phpmyadmin`), створіть базу даних `practicum4` (кодування `utf8mb4_unicode_ci`) та імпортуйте файл `schema.sql`.
4. Демонстраційний клієнт доступний у браузері за адресою:
   <http://localhost/practicum06/index.php>

## Приклади перевірки через термінал (Windows)

> **Примітка для Windows:** у PowerShell використовуйте `curl.exe` замість `curl` (щоб не викликати вбудований псевдонім `Invoke-WebRequest`), а для передачі JSON без спотворення лапок додавайте оператор `--%` (або виконуйте команди у звичайному `cmd`). Для коректного відображення кирилиці в консолі виконайте `chcp 65001`.

**200 — отримання списку всіх кімнат**
```powershell
curl.exe -i "http://localhost/practicum06/api.php?resource=rooms"
```

**200 — фільтрація кімнат за мінімальною місткістю**
```powershell
curl.exe -i "http://localhost/practicum06/api.php?resource=rooms&min_capacity=4"
```

**200 — отримання однієї кімнати за ID**
```powershell
curl.exe -i "http://localhost/practicum06/api.php?resource=rooms&id=1"
```

**404 — запит неіснуючої кімнати**
```powershell
curl.exe -i "http://localhost/practicum06/api.php?resource=rooms&id=999"
```

**201 — створення нової кімнати**
```powershell
curl.exe --% -i -X POST "http://localhost/practicum06/api.php?resource=rooms" -H "Content-Type: application/json" -d "{\"number\":\"601\",\"capacity\":2,\"price_per_night\":1800}"
```

**400 — помилка валідації при створенні (некоректні дані)**
```powershell
curl.exe --% -i -X POST "http://localhost/practicum06/api.php?resource=rooms" -H "Content-Type: application/json" -d "{\"number\":\"\",\"capacity\":-1,\"price_per_night\":0}"
```

**201 — бронювання кімнати (доменна дія `action=book`)**
```powershell
curl.exe --% -i -X POST "http://localhost/practicum06/api.php?action=book&id=1" -H "Content-Type: application/json" -d "{\"guest_name\":\"Ірина Бережняк\",\"check_in\":\"2026-12-10\",\"check_out\":\"2026-12-12\"}"
```

**409 — конфлікт дат при повторному бронюванні на зайнятий період**
```powershell
curl.exe --% -i -X POST "http://localhost/practicum06/api.php?action=book&id=1" -H "Content-Type: application/json" -d "{\"guest_name\":\"Олена Коваль\",\"check_in\":\"2026-12-11\",\"check_out\":\"2026-12-13\"}"
```

**405 — використання непідтримуваного HTTP-методу**
```powershell
curl.exe -i -X DELETE "http://localhost/practicum06/api.php?resource=rooms&id=1"
```
