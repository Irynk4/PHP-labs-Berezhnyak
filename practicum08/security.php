<?php
/**
 * security.php — спільні засоби захисту (практикум №8): захищена сесія та CSRF-токен.
 *
 * Токен генерується один раз на сесію (bin2hex(random_bytes(32))) і порівнюється через hash_equals().
 * Сесія відкривається лише тоді, коли вона потрібна (видача токена, перевірка POST), і одразу
 * закривається — GET-запити списку кімнат сесії не створюють, тому оптимізації практикуму №7 не страждають
 * від блокування файлу сесії.
 */

const CSRF_SESSION_KEY = 'csrf_token';

/** Відкриває сесію з безпечними параметрами cookie (HttpOnly, SameSite=Lax, Secure на HTTPS). */
function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $path  = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/';

    session_name('practicum08_sid'); // власне ім'я, щоб не конфліктувати із сесіями інших практикумів
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => $path,
        'httponly' => true,
        'secure'   => $https,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** Повертає CSRF-токен поточної сесії (створює, якщо його ще немає). */
function csrfToken(): string
{
    startSecureSession();
    if (empty($_SESSION[CSRF_SESSION_KEY]) || !is_string($_SESSION[CSRF_SESSION_KEY])) {
        $_SESSION[CSRF_SESSION_KEY] = bin2hex(random_bytes(32));
    }
    $token = $_SESSION[CSRF_SESSION_KEY];
    session_write_close();
    return $token;
}

/** Перевіряє токен, надісланий клієнтом, з токеном сесії. Будь-який не-рядок (масив тощо) — недійсний. */
function verifyCsrfToken($given): bool
{
    startSecureSession();
    $expected = $_SESSION[CSRF_SESSION_KEY] ?? '';
    session_write_close();

    return is_string($expected) && $expected !== ''
        && is_string($given) && hash_equals($expected, $given);
}

/** Заголовки для HTML-сторінки: CSP забороняє виконання сторонніх і inline-скриптів. */
function sendHtmlSecurityHeaders(): void
{
    header("Content-Security-Policy: default-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store');
}
