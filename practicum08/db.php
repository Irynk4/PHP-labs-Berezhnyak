<?php
/**
 * db.php — Підключення до MySQL через PDO + лічильник SQL-запитів (практикуми №7–8).
 *
 * CountingPDO / CountingStatement рахують кожен виклик query() та execute(),
 * щоб показати, скільки SQL-запитів виконується на один HTTP-запит (проблема N+1).
 */

final class QueryCounter
{
    public static int $count = 0;

    public static function reset(): void
    {
        self::$count = 0;
    }
}

class CountingStatement extends PDOStatement
{
    public function execute(?array $params = null): bool
    {
        QueryCounter::$count++;
        return parent::execute($params);
    }
}

class CountingPDO extends PDO
{
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        QueryCounter::$count++;
        if ($fetchMode === null) {
            return parent::query($query);
        }
        return parent::query($query, $fetchMode, ...$fetchModeArgs);
    }
}

$host    = 'localhost';
$dbname  = 'practicum4';
$user    = 'root';
$pass    = ''; // За замовчуванням у XAMPP / OpenServer пароль порожній
$charset = 'utf8mb4';

$dsn = "mysql:host={$host};dbname={$dbname};charset={$charset}";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
    PDO::ATTR_STATEMENT_CLASS    => [CountingStatement::class],
];

try {
    $pdo = new CountingPDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    // Деталі (хост, користувач) — лише в лог; користувач бачить загальне повідомлення.
    error_log('db.php: помилка підключення до БД: ' . $e->getMessage());
    // API завжди відповідає JSON, тому помилку підключення теж віддаємо в цьому форматі
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'Помилка підключення до бази даних.'], JSON_UNESCAPED_UNICODE);
    exit;
}

return $pdo;
