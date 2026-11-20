<?php
/**
 * api.php — Єдина точка входу прикладного програмного інтерфейсу (API).
 *
 * Практична робота №6 (Варіант 8: Система бронювання, готель/зали)
 *
 * ======================= КОНТРАКТ API =======================
 * Ресурс: rooms (id, number, capacity, price_per_night). Усі запити йдуть на api.php.
 *
 * GET  api.php?resource=rooms
 *        Список кімнат (необов'язковий фільтр &min_capacity=N).      -> 200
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
 *   успіх:   {"success": true,  "data": ...}
 *   помилка: {"success": false, "error": "опис", "field": "назва_поля"}   (field — лише для 400)
 * =============================================================
 */

header('Content-Type: application/json; charset=utf-8');

/** @var PDO $pdo */
$pdo = require __DIR__ . '/db.php';

// ---------- Допоміжні функції ----------

function respond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function success(int $status, $data): void
{
    respond($status, ['success' => true, 'data' => $data]);
}

function fail(int $status, string $error, ?string $field = null): void
{
    $payload = ['success' => false, 'error' => $error];
    if ($field !== null) {
        $payload['field'] = $field;
    }
    respond($status, $payload);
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

function isPositiveInt($value): bool
{
    return filter_var($value, FILTER_VALIDATE_INT) !== false && (int)$value > 0;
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
    if (isset($_GET['min_capacity']) && $_GET['min_capacity'] !== '') {
        if (!isPositiveInt($_GET['min_capacity'])) {
            fail(400, 'Поле min_capacity має бути додатним цілим числом.', 'min_capacity');
        }
        $stmt = $pdo->prepare(
            'SELECT * FROM rooms WHERE capacity >= :cap ORDER BY capacity ASC, price_per_night ASC'
        );
        $stmt->execute([':cap' => (int)$_GET['min_capacity']]);
    } else {
        $stmt = $pdo->query('SELECT * FROM rooms ORDER BY id ASC');
    }
    success(200, $stmt->fetchAll());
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

    $number = isset($in['number']) ? trim((string)$in['number']) : '';
    if ($number === '') {
        fail(400, 'Поле number є обов\'язковим.', 'number');
    }
    if (mb_strlen($number) > 100) {
        fail(400, 'Поле number занадто довге (максимум 100 символів).', 'number');
    }
    if (!isset($in['capacity']) || !isPositiveInt($in['capacity'])) {
        fail(400, 'Поле capacity має бути цілим додатним числом.', 'capacity');
    }
    if (!isset($in['price_per_night']) || !is_numeric($in['price_per_night']) || (float)$in['price_per_night'] <= 0) {
        fail(400, 'Поле price_per_night має бути додатним числом.', 'price_per_night');
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO rooms (number, capacity, price_per_night)
             VALUES (:number, :capacity, :price)'
        );
        $stmt->execute([
            ':number'   => $number,
            ':capacity' => (int)$in['capacity'],
            ':price'    => (float)$in['price_per_night'],
        ]);
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            fail(409, "Кімната з номером \"{$number}\" вже існує.", 'number');
        }
        throw $e;
    }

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

    $guest = isset($in['guest_name']) ? trim((string)$in['guest_name']) : '';
    if (mb_strlen($guest) > 150) {
        fail(400, 'Поле guest_name занадто довге (максимум 150 символів).', 'guest_name');
    }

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
    fail(500, 'Помилка бази даних. Перевірте, що виконано schema.sql (таблиці rooms і bookings).');
}
