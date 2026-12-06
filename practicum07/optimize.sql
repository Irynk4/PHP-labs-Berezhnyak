-- optimize.sql — крок 4 практикуму №7 (варіант 8): індекс на rooms.capacity.
-- Виконуйте у phpMyAdmin (вкладка SQL) або mysql-клієнті, база practicum4.
-- Перед цим наповніть таблицю:  php seed.php 5000

-- 1) ДО індексу (очікується type=ALL, rows ≈ кількість рядків таблиці)
EXPLAIN SELECT * FROM rooms WHERE capacity >= 40;
EXPLAIN SELECT COUNT(*) FROM rooms WHERE capacity = 25;

-- 2) Створення індексу
CREATE INDEX idx_rooms_capacity ON rooms (capacity);

-- 3) ПІСЛЯ індексу (очікується type=range / ref, rows помітно менше)
EXPLAIN SELECT * FROM rooms WHERE capacity >= 40;
EXPLAIN SELECT COUNT(*) FROM rooms WHERE capacity = 25;

-- Примітка: для запиту з малою вибірковістю (наприклад, capacity >= 1 повертає майже всі рядки)
-- оптимізатор може й далі обрати повне сканування — це нормально; тому для порівняння
-- беріть фільтр, що відсікає більшість рядків (capacity >= 40).

-- Повернення до вихідного стану (щоб повторити вимірювання «до»):
-- DROP INDEX idx_rooms_capacity ON rooms;
