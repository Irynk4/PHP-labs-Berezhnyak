<?php
/**
 * db.php — Підключення до бази даних MySQL через PDO (як у практикумі №4).
 */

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
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    // API завжди відповідає JSON, тому помилку підключення теж віддаємо в цьому форматі
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'Помилка підключення до бази даних.'], JSON_UNESCAPED_UNICODE);
    exit;
}

return $pdo;
