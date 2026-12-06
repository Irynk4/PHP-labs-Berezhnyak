<?php
/**
 * bench.php — профайлінг «до / після» без вебсервера (лише CLI), кроки 1, 3, 5, 6, 7.
 *
 *   php bench.php [мін_місткість=0] [кількість_повторів=50]
 *
 * Для кожного сценарію виводить середній час виклику, кількість SQL-запитів на один виклик
 * та пікову пам'ять:
 *   1) legacy            — N+1, без кешу («до»);
 *   2) optimized (cold)  — один запит GROUP BY, кеш щоразу скидається;
 *   3) optimized (warm)  — один запит GROUP BY + кеш (звичайна робота «після»).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Лише для командного рядка.');
}

/** @var PDO $pdo */
$pdo = require __DIR__ . '/db.php';
require_once __DIR__ . '/rooms.php';

$minCapacity = max(0, (int)($argv[1] ?? 0));
$runs        = max(1, (int)($argv[2] ?? 50));

function measure(string $label, int $runs, callable $call): void
{
    $call(); // прогрів (з'єднання, парсинг запитів)
    $totalMs = 0.0;
    $queries = 0;
    $rows    = 0;

    for ($i = 0; $i < $runs; $i++) {
        QueryCounter::reset();
        $start = microtime(true);
        $rows  = count($call());
        $totalMs += (microtime(true) - $start) * 1000;
        $queries = QueryCounter::$count; // однаково для кожного повтору
    }

    printf(
        "%-22s %8.2f мс | SQL-запитів: %5d | рядків: %5d\n",
        $label,
        $totalMs / $runs,
        $queries,
        $rows
    );
}

$total = $pdo->query('SELECT COUNT(*) FROM rooms')->fetchColumn();
echo "Кімнат у таблиці: {$total}; min_capacity={$minCapacity}; повторів: {$runs}\n";
echo str_repeat('-', 70) . "\n";

measure('legacy (N+1)', $runs, fn() => listRoomsLegacy($pdo, $minCapacity));
measure('optimized (cold)', $runs, function () use ($pdo, $minCapacity) {
    FileCache::clear();
    return findAvailable($pdo, $minCapacity);
});
FileCache::clear();
measure('optimized (warm cache)', $runs, fn() => findAvailable($pdo, $minCapacity));

printf("%s\nПікова пам'ять процесу: %.2f МБ\n", str_repeat('-', 70), memory_get_peak_usage(true) / 1024 / 1024);
