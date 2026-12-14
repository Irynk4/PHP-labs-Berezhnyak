-- optimize.sql — індекс на rooms.capacity (практикум №7, варіант 8).
-- Виконуйте у phpMyAdmin (вкладка SQL) або mysql-клієнті, база practicum4.
-- Перед цим наповніть таблицю:  php seed.php 5000
--
-- ВАЖЛИВО: EXPLAIN знімається саме на запиті, який виконує API (queryRoomsWithCounts у rooms.php),
-- і з ОДНАКОВОЮ умовою до та після індексу (тут capacity >= 40 в обох випадках).
-- Для кожного рядка плану запишіть table / type / key / rows — у запиті дві таблиці
-- (основна r і похідна c), тож плани треба порівнювати для обох рядків окремо.

-- 1) ДО індексу
EXPLAIN SELECT r.*, c.cnt AS same_capacity_count
FROM rooms r
JOIN (SELECT capacity, COUNT(*) AS cnt FROM rooms GROUP BY capacity) c ON c.capacity = r.capacity
WHERE r.capacity >= 40
ORDER BY r.capacity ASC, r.price_per_night ASC;

-- 2) Створення індексу
CREATE INDEX idx_rooms_capacity ON rooms (capacity);

-- 3) ПІСЛЯ індексу — той самий запит з тією самою умовою
EXPLAIN SELECT r.*, c.cnt AS same_capacity_count
FROM rooms r
JOIN (SELECT capacity, COUNT(*) AS cnt FROM rooms GROUP BY capacity) c ON c.capacity = r.capacity
WHERE r.capacity >= 40
ORDER BY r.capacity ASC, r.price_per_night ASC;

-- Повернення до вихідного стану (щоб повторити вимірювання «до»):
-- DROP INDEX idx_rooms_capacity ON rooms;
