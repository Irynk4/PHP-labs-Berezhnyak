<?php
/**
 * seed.php — наповнення таблиці rooms тестовими даними для вимірювань (лише CLI).
 *
 *   php seed.php 5000     — додати 5000 кімнат із номерами S-00001 ... (місткість 1–50)
 *   php seed.php clear    — видалити лише тестові кімнати (number LIKE 'S-%')
 *
 * Дані детерміновані (mt_srand), тому вимірювання відтворювані.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Лише для командного рядка.');
}

/** @var PDO $pdo */
$pdo = require __DIR__ . '/db.php';
require_once __DIR__ . '/cache.php';

$arg = $argv[1] ?? '5000';

if ($arg === 'clear') {
    $deleted = $pdo->exec("DELETE FROM rooms WHERE number LIKE 'S-%'");
    FileCache::clear();
    echo "Видалено тестових кімнат: {$deleted}\n";
    exit(0);
}

$total = (int)$arg;
if ($total <= 0 || $total > 1000000) {
    fwrite(STDERR, "Вкажіть кількість від 1 до 1000000 або clear.\n");
    exit(1);
}

mt_srand(8);
$stmt = $pdo->prepare(
    'INSERT IGNORE INTO rooms (number, capacity, price_per_night) VALUES (:number, :capacity, :price)'
);

$pdo->beginTransaction();
$added = 0;
for ($i = 1; $i <= $total; $i++) {
    $stmt->execute([
        ':number'   => sprintf('S-%05d', $i),
        ':capacity' => mt_rand(1, 50),
        ':price'    => mt_rand(80000, 500000) / 100,
    ]);
    $added += $stmt->rowCount();
}
$pdo->commit();
FileCache::clear();

echo "Додано кімнат: {$added} (усього в таблиці: " . $pdo->query('SELECT COUNT(*) FROM rooms')->fetchColumn() . ")\n";
