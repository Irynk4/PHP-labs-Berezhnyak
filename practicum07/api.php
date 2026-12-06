<?php
/**
 * api.php — Єдина точка входу API (практикум №6 + оптимізації практикуму №7, варіант 8).
 *
 * ======================= КОНТРАКТ API =======================
 * Ресурс: rooms (id, number, capacity, price_per_night). Усі запити йдуть на api.php.
 *
 * GET  api.php?resource=rooms
 *        Список кімнат (фільтр &min_capacity=N). Кожна кімната містить same_capacity_count.  -> 200 | 400
 *        Додатково (П7): &debug=1 — додає поле meta (час, пам'ять, кількість SQL, статус кешу);
 *                        &mode=legacy — вихідна («повільна») реалізація N+1 без кешу, для порівняння.
 * GET  api.php?resource=rooms&id=N
 *        Одна кімната.                                                -> 200 | 400 | 404
 * POST api.php?resource=rooms
 *        Створення (number, capacity, price_per_night).               -> 201 | 400 | 409
 * POST api.php?resource=rooms&action=book&id=N
 *        Бронювання на дати (check_in, check_out, guest_name?).       -> 201 | 400 | 404 | 409
 * Інші методи для rooms                                               -> 405
 * Невідомий resource                                                  -> 404
 *
 * Формат відповіді:
 *   успіх:   {"success": true,  "data": ..., "meta": {...} (лише з debug=1)}
 *   помилка: {"success": false, "error": "опис", "field": "назва_поля"}   (field — лише для 400)
 * =============================================================
 */

$startedAt = microtime(true);

// Попередження/нотатки PHP ніколи не мають потрапляти в тіло відповіді перед JSON.
ini_set('display_errors', '0');

header('Content-Type: application/json; charset=utf-8');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/db.php';
require_once __DIR__ . '/rooms.php';

// Межі відповідають типам стовпців: INT UNSIGNED та DECIMAL(10,2).
const MAX_CAPACITY = 4294967295;
const MAX_PRICE    = 99999999.99;

// ---------- Допоміжні функції ----------

function respond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR
    );
    exit;
}

function success(int $status, $data, ?array $meta = null): void
{
    $payload = ['success' => true, 'data' => $data];
    if ($meta !== null) {
        $payload['meta'] = $meta;
    }
    respond($status, $payload);
}

function fail(int $status, string $error, ?string $field = null): void
{
    $payload = ['success' => false, 'error' => $error];
    if ($field !== null) {
        $payload['field'] = $field;
    }
    respond($status, $payload);
}

/** Профайлінг: час від початку скрипта, пікова пам'ять, кількість SQL, статус кешу. */
function buildMeta(string $mode): array
{
    global $startedAt;
    $meta = [
        'mode'           => $mode,
        'time_ms'        => round((microtime(true) - $startedAt) * 1000, 2),
        'peak_memory_mb' => round(memory_get_peak_usage(true) / 1024 / 1024, 2),
        'sql_queries'    => QueryCounter::$count,
        'cache'          => FileCache::$lastStatus,
    ];
    error_log(sprintf(
        'api.php rooms [%s]: %.2f мс, пам\'ять %.2f МБ, SQL-запитів %d, кеш %s',
        $meta['mode'], $meta['time_ms'], $meta['peak_memory_mb'], $meta['sql_queries'], $meta['cache']
    ));
    return $meta;
}

/** Вхідні дані: JSON-тіло (php://input) або $_POST. */
function getInput(): array
{
    $raw = file_get_contents('php://input');
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        if (empty($_POST)) {
            fail(400, 'Некоректний JSON у тілі запиту.');
        }
    }
    return $_POST;
}

/** Додатне ціле в межах [1; $max]. Масиви, об'єкти, bool, null та завеликі числа відхиляються. */
function isPositiveInt($value, int $max = MAX_CAPACITY): bool
{
    if (!is_int($value) && !is_string($value) && !is_float($value)) {
        return false;
    }
    return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]) !== false;
}

/** Ціна: число або рядок із цифр (до DECIMAL(10,2)); null, якщо значення некоректне. */
function parsePrice($value): ?float
{
    if (is_int($value) || is_float($value)) {
        $price = (float)$value;
    } elseif (is_string($value) && preg_match('/^\s*\d+(\.\d+)?\s*$/', $value)) {
        $price = (float)trim($value);
    } else {
        return null;
    }
    if (!is_finite($price)) {
        return null;
    }
    $price = round($price, 2);
    return ($price >= 0.01 && $price <= MAX_PRICE) ? $price : null;
}

/**
 * Текстове поле: відсутнє/null -> '', рядок або число -> рядок;
 * масив, об'єкт та bool дають 400 (раніше (string)масив давав Warning і значення "Array").
 */
function stringField(array $in, string $key, int $maxLen): string
{
    $value = $in[$key] ?? null;
    if ($value === null) {
        return '';
    }
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        fail(400, "Поле {$key} має бути рядком.", $key);
    }
    $value = trim((string)$value);
    if (mb_strlen($value) > $maxLen) {
        fail(400, "Поле {$key} занадто довге (максимум {$maxLen} символів).", $key);
    }
    return $value;
}

/** Розбір дати YYYY-MM-DD; null, якщо формат або дата некоректні. */
function parseDate($value): ?DateTimeImmutable
{
    if (!is_string($value)) {
        return null;
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return ($d && $d->format('Y-m-d') === $value) ? $d : null;
}

function findRoom(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM rooms WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

// ---------- Обробники ----------

function listRooms(PDO $pdo): void
{
    $min = 0;
    if (isset($_GET['min_capacity']) && $_GET['min_capacity'] !== '') {
        if (!isPositiveInt($_GET['min_capacity'])) {
            fail(
                400,
                'Поле min_capacity має бути додатним цілим числом (не більше ' . MAX_CAPACITY . ').',
                'min_capacity'
            );
        }
        $min = (int)$_GET['min_capacity'];
    }

    $modeParam = $_GET['mode'] ?? 'optimized';
    if ($modeParam !== 'optimized' && $modeParam !== 'legacy') {
        fail(400, 'Поле mode має бути optimized або legacy.', 'mode');
    }

    $rooms = $modeParam === 'legacy' ? listRoomsLegacy($pdo, $min) : findAvailable($pdo, $min);

    $meta = (($_GET['debug'] ?? '') === '1') ? buildMeta($modeParam) : null;
    success(200, $rooms, $meta);
}

function getRoom(PDO $pdo, $id): void
{
    if (!isPositiveInt($id)) {
        fail(400, 'Поле id має бути додатним цілим числом.', 'id');
    }
    $room = findRoom($pdo, (int)$id);
    if (!$room) {
        fail(404, "Кімнату з id={$id} не знайдено.");
    }
    success(200, $room);
}

function createRoom(PDO $pdo): void
{
    $in = getInput();

    $number = stringField($in, 'number', 100);
    if ($number === '') {
        fail(400, 'Поле number є обов\'язковим.', 'number');
    }
    if (!isset($in['capacity']) || !isPositiveInt($in['capacity'])) {
        fail(400, 'Поле capacity має бути цілим числом від 1 до ' . MAX_CAPACITY . '.', 'capacity');
    }
    $price = parsePrice($in['price_per_night'] ?? null);
    if ($price === null) {
        fail(400, 'Поле price_per_night має бути числом від 0.01 до ' . MAX_PRICE . '.', 'price_per_night');
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO rooms (number, capacity, price_per_night)
             VALUES (:number, :capacity, :price)'
        );
        $stmt->execute([
            ':number'   => $number,
            ':capacity' => (int)$in['capacity'],
            ':price'    => $price,
        ]);
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            fail(409, "Кімната з номером \"{$number}\" вже існує.", 'number');
        }
        throw $e;
    }

    // Дані змінилися — явно скидаємо кеш списків, щоб не показувати застарілий список.
    FileCache::clear();

    success(201, findRoom($pdo, (int)$pdo->lastInsertId()));
}

/** Доменна дія: бронювання кімнати на вказані дати. */
function bookRoom(PDO $pdo, $id): void
{
    if (!isPositiveInt($id)) {
        fail(400, 'Для дії book потрібен id кімнати (додатне ціле число).', 'id');
    }
    $roomId = (int)$id;

    $in       = getInput();
    $checkIn  = parseDate($in['check_in'] ?? null);
    $checkOut = parseDate($in['check_out'] ?? null);

    if (!$checkIn) {
        fail(400, 'Поле check_in є обов\'язковим, формат YYYY-MM-DD.', 'check_in');
    }
    if (!$checkOut) {
        fail(400, 'Поле check_out є обов\'язковим, формат YYYY-MM-DD.', 'check_out');
    }
    if ($checkIn < new DateTimeImmutable('today')) {
        fail(400, 'Дата check_in не може бути в минулому.', 'check_in');
    }
    if ($checkOut <= $checkIn) {
        fail(400, 'Дата check_out має бути пізніше за check_in.', 'check_out');
    }

    $guest = stringField($in, 'guest_name', 150);

    $inStr  = $checkIn->format('Y-m-d');
    $outStr = $checkOut->format('Y-m-d');

    try {
        $pdo->beginTransaction();

        // Блокуємо рядок кімнати, щоб одночасні запити не забронювали ті самі дати
        $stmt = $pdo->prepare('SELECT * FROM rooms WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $roomId]);
        $room = $stmt->fetch();
        if (!$room) {
            $pdo->rollBack();
            fail(404, "Кімнату з id={$roomId} не знайдено.");
        }

        // Періоди перетинаються, якщо існуючий check_in < новий check_out І існуючий check_out > новий check_in
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM bookings
             WHERE room_id = :room_id AND check_in < :check_out AND check_out > :check_in'
        );
        $stmt->execute([':room_id' => $roomId, ':check_in' => $inStr, ':check_out' => $outStr]);
        if ((int)$stmt->fetchColumn() > 0) {
            $pdo->rollBack();
            fail(409, 'Кімната вже заброньована на вказані дати.');
        }

        $stmt = $pdo->prepare(
            'INSERT INTO bookings (room_id, guest_name, check_in, check_out)
             VALUES (:room_id, :guest, :check_in, :check_out)'
        );
        $stmt->execute([
            ':room_id'   => $roomId,
            ':guest'     => $guest !== '' ? $guest : null,
            ':check_in'  => $inStr,
            ':check_out' => $outStr,
        ]);
        $bookingId = (int)$pdo->lastInsertId();
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $nights = (int)$checkIn->diff($checkOut)->days;
    success(201, [
        'booking_id'  => $bookingId,
        'room_id'     => $roomId,
        'room_number' => $room['number'],
        'guest_name'  => $guest !== '' ? $guest : null,
        'check_in'    => $inStr,
        'check_out'   => $outStr,
        'nights'      => $nights,
        'total_price' => round($nights * (float)$room['price_per_night'], 2),
    ]);
}

// ---------- Маршрутизація ----------

$method   = $_SERVER['REQUEST_METHOD'];
$resource = $_GET['resource'] ?? null;
$id       = $_GET['id'] ?? null;
$action   = $_GET['action'] ?? null;

if ($resource !== 'rooms') {
    fail(404, 'Невідомий ресурс. Доступний ресурс: rooms.');
}

try {
    if ($method === 'GET' && $id === null) {
        listRooms($pdo);
    } elseif ($method === 'GET') {
        getRoom($pdo, $id);
    } elseif ($method === 'POST' && $action === null) {
        createRoom($pdo);
    } elseif ($method === 'POST' && $action === 'book') {
        bookRoom($pdo, $id);
    } elseif ($method === 'POST') {
        fail(400, 'Невідома дія. Підтримується: book.', 'action');
    } else {
        header('Allow: GET, POST');
        fail(405, "Метод {$method} не підтримується для ресурсу rooms. Дозволено: GET, POST.");
    }
} catch (PDOException $e) {
    error_log('api.php PDOException: ' . $e->getMessage());
    fail(500, 'Помилка бази даних. Перевірте, що виконано schema.sql (таблиці rooms і bookings).');
} catch (Throwable $e) {
    error_log('api.php error: ' . $e->getMessage());
    fail(500, 'Внутрішня помилка сервера.');
}
