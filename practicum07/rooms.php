<?php
/**
 * rooms.php — вибірки списку кімнат (практикум №7, варіант 8).
 *
 * Дві реалізації того самого списку (кожна кімната + поле same_capacity_count —
 * скільки кімнат мають таку саму місткість):
 *   - listRoomsLegacy()  — «ДО»: проблема N+1, без кешу;
 *   - findAvailable()    — «ПІСЛЯ»: один SQL-запит із підзапитом GROUP BY + файловий кеш.
 */

require_once __DIR__ . '/cache.php';

const ROOMS_CACHE_TTL = 60; // секунд

/** ПОВІЛЬНО (N+1): 1 запит на список + по одному запиту на кожну кімнату. */
function listRoomsLegacy(PDO $pdo, int $minCapacity = 0): array
{
    FileCache::$lastStatus = 'off';

    if ($minCapacity > 0) {
        $stmt = $pdo->prepare(
            'SELECT * FROM rooms WHERE capacity >= :cap ORDER BY capacity ASC, price_per_night ASC'
        );
        $stmt->execute([':cap' => $minCapacity]);
    } else {
        $stmt = $pdo->query('SELECT * FROM rooms ORDER BY id ASC');
    }
    $rooms = $stmt->fetchAll();

    foreach ($rooms as &$room) {
        $count = $pdo->prepare('SELECT COUNT(*) FROM rooms WHERE capacity = :capacity');
        $count->execute([':capacity' => $room['capacity']]);
        $room['same_capacity_count'] = (int)$count->fetchColumn();
    }
    unset($room);

    return $rooms;
}

/** ШВИДКО: один запит (JOIN із агрегатом GROUP BY capacity), без запитів у циклі. */
function queryRoomsWithCounts(PDO $pdo, int $minCapacity = 0): array
{
    $order = $minCapacity > 0 ? 'r.capacity ASC, r.price_per_night ASC' : 'r.id ASC';

    $stmt = $pdo->prepare(
        "SELECT r.*, c.cnt AS same_capacity_count
         FROM rooms r
         JOIN (SELECT capacity, COUNT(*) AS cnt FROM rooms GROUP BY capacity) c
              ON c.capacity = r.capacity
         WHERE r.capacity >= :cap
         ORDER BY {$order}"
    );
    $stmt->execute([':cap' => $minCapacity]);

    $rooms = $stmt->fetchAll();
    foreach ($rooms as &$room) {
        $room['same_capacity_count'] = (int)$room['same_capacity_count'];
    }
    unset($room);

    return $rooms;
}

/**
 * Список кімнат із місткістю не менше $capacity (0 — усі кімнати), з кешем на ROOMS_CACHE_TTL секунд.
 * Кеш скидається явно після створення кімнати (FileCache::clear()).
 */
function findAvailable(PDO $pdo, int $capacity = 0): array
{
    return FileCache::remember(
        'rooms:min_capacity:' . $capacity,
        ROOMS_CACHE_TTL,
        fn() => queryRoomsWithCounts($pdo, $capacity)
    );
}
