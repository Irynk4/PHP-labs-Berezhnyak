<?php
/**
 * index.php — Демонстраційна сторінка-клієнт для API (практикуми №6–8, варіант 8).
 * Уся логіка роботи з API — у script.js (fetch до api.php).
 * Сторінка видає CSRF-токен сесії (meta csrf-token) і заголовки безпеки; скриптів у HTML немає (CSP).
 */
require_once __DIR__ . '/security.php';

$csrf = csrfToken();
sendHtmlSecurityHeaders();
?>
<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
    <title>API бронювання | Практикум 8</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<header class="top">
    <h1>Система бронювання (готель / зали)</h1>
    <p>Демонстраційний клієнт для власного API (<code>api.php</code>)</p>
</header>

<main class="layout">
    <section class="panel">
        <h2>Додати кімнату <small>POST resource=rooms</small></h2>
        <form id="createForm" novalidate>
            <label>Номер / назва
                <input type="text" id="cNumber" placeholder="Наприклад: 105">
            </label>
            <label>Місткість (осіб)
                <input type="number" id="cCapacity" min="1" placeholder="2">
            </label>
            <label>Ціна за добу (грн)
                <input type="number" id="cPrice" step="0.01" min="0" placeholder="1500.00">
            </label>
            <button type="submit">Створити</button>
        </form>

        <h2>Забронювати <small>POST action=book&amp;id=N</small></h2>
        <form id="bookForm" novalidate>
            <label>Кімната
                <select id="bRoom"></select>
            </label>
            <label>Заїзд
                <input type="date" id="bIn">
            </label>
            <label>Виїзд
                <input type="date" id="bOut">
            </label>
            <label>Ім'я гостя (необов'язково)
                <input type="text" id="bGuest">
            </label>
            <button type="submit">Забронювати</button>
        </form>
    </section>

    <section class="panel wide">
        <div class="row">
            <h2>Кімнати <small>GET resource=rooms</small></h2>
            <input type="number" id="minCap" min="1" placeholder="Мін. місткість">
            <button type="button" id="reloadBtn" class="secondary">Оновити</button>
        </div>
        <label class="inline"><input type="checkbox" id="legacy"> Режим legacy (N+1, без кешу; лише з localhost) — порівняння в блоці «Остання відповідь API» (поле meta)</label>

        <div id="message" class="message hidden"></div>

        <table>
            <thead>
            <tr><th>ID</th><th>Номер / назва</th><th>Місткість</th><th>Ціна за добу</th><th>Однакова місткість</th><th></th></tr>
            </thead>
            <tbody id="rooms"></tbody>
        </table>

        <h2>Бронювання <small>GET resource=bookings · POST action=cancel&amp;id=N</small></h2>
        <table>
            <thead>
            <tr><th>ID</th><th>Кімната</th><th>Гість</th><th>Заїзд</th><th>Виїзд</th><th></th></tr>
            </thead>
            <tbody id="bookings"></tbody>
        </table>

        <h2>Остання відповідь API</h2>
        <pre id="log" class="log">Ще не було запитів.</pre>
    </section>
</main>

<script src="script.js"></script>
</body>
</html>
