<?php
/**
 * audit.php — автоматичний аудит безпеки API (практикум №8, варіант 8). Лише CLI.
 *
 *   php audit.php http://localhost/practicum08
 *   php audit.php http://localhost/practicum07      <- той самий набір payload на старій версії («ДО»)
 *
 * Скрипт надсилає однакові запити будь-якій версії API і для кожної перевірки пише PASS / FAIL / N/A:
 *   A. SQL-ін'єкції (фільтр місткості, id, значення в тілі POST);
 *   B. XSS (теги у number та guest_name, заголовки захисту);
 *   C. CSRF (POST без токена / з чужим токеном / «міжсайтова» форма);
 *   D. дії, що змінюють дані, через GET; скасування бронювання;
 *   E. валідація на сервері (аналог запитів через curl в обхід форми);
 *   F. обробка помилок (жодного HTML/Warning/PDOException у відповідях).
 *
 * Тестові кімнати мають номери S-AUDIT-... — їх видаляє `php seed.php clear` (бронювання зникають каскадом).
 * Скрипт нічого не видаляє й не змінює, окрім створення цих кімнат і бронювань на 2031 рік.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Лише для командного рядка.');
}

$base = rtrim($argv[1] ?? 'http://localhost/practicum08', '/');
$api  = $base . '/api.php';

$results   = [];   // [група, назва, true|false|null, деталі]
$allBodies = [];   // усі тіла відповідей — для перевірки витоку помилок

// ---------- HTTP-клієнт без залежностей (потоки PHP) ----------

/** @param array<string,string> $jar cookie-банка (ім'я => значення), оновлюється з Set-Cookie */
function http(string $method, string $url, array $headers = [], ?string $body = null, array &$jar = []): array
{
    global $allBodies;
    if ($jar) {
        $pairs = [];
        foreach ($jar as $k => $v) {
            $pairs[] = "{$k}={$v}";
        }
        $headers[] = 'Cookie: ' . implode('; ', $pairs);
    }
    $ctx = stream_context_create(['http' => [
        'method'          => $method,
        'header'          => implode("\r\n", $headers),
        'content'         => $body ?? '',
        'ignore_errors'   => true,
        'timeout'         => 60,
        'follow_location' => 0,
    ]]);
    $raw    = @file_get_contents($url, false, $ctx);
    $hdrs   = $http_response_header ?? [];
    $status = 0;
    $map    = [];
    foreach ($hdrs as $i => $line) {
        if ($i === 0 && preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) {
            $status = (int)$m[1];
            continue;
        }
        if (strpos($line, ':') === false) {
            continue;
        }
        [$name, $value] = explode(':', $line, 2);
        $name  = strtolower(trim($name));
        $value = trim($value);
        $map[$name] = $value;
        if ($name === 'set-cookie') {
            $pair = explode(';', $value, 2)[0];
            if (strpos($pair, '=') !== false) {
                [$ck, $cv] = explode('=', $pair, 2);
                $jar[$ck] = $cv;
            }
        }
    }
    $raw = $raw === false ? '' : $raw;
    $allBodies[] = [$method . ' ' . $url, $raw];
    return ['status' => $status, 'headers' => $map, 'body' => $raw, 'json' => json_decode($raw, true)];
}

function record(string $group, string $title, ?bool $ok, string $detail = ''): void
{
    global $results;
    $results[] = [$group, $title, $ok, $detail];
    $tag = $ok === null ? 'N/A ' : ($ok ? 'PASS' : 'FAIL');
    echo sprintf("[%s] %s — %s%s\n", $tag, $group, $title, $detail !== '' ? " ({$detail})" : '');
}

function jsonPost(string $url, array $payload, array &$jar, ?string $token, array $extraHeaders = []): array
{
    $headers = array_merge(['Content-Type: application/json'], $extraHeaders);
    if ($token !== null) {
        $headers[] = 'X-CSRF-Token: ' . $token;
    }
    return http('POST', $url, $headers, json_encode($payload, JSON_UNESCAPED_UNICODE), $jar);
}

function rawPost(string $url, string $contentType, string $body, array &$jar, ?string $token = null): array
{
    $headers = ['Content-Type: ' . $contentType];
    if ($token !== null) {
        $headers[] = 'X-CSRF-Token: ' . $token;
    }
    return http('POST', $url, $headers, $body, $jar);
}

function roomCount(string $api): int
{
    $empty = [];
    $r = http('GET', $api . '?resource=rooms', [], null, $empty);
    return is_array($r['json']['data'] ?? null) ? count($r['json']['data']) : -1;
}

// ---------- Підготовка ----------

echo "Аудит: {$api}\n" . str_repeat('=', 78) . "\n";

$jarA = [];
$probe = http('GET', $api . '?resource=csrf', [], null, $jarA);
$token = ($probe['status'] === 200 && is_string($probe['json']['data']['csrf_token'] ?? null))
    ? $probe['json']['data']['csrf_token'] : null;
echo $token !== null
    ? "CSRF-токен отримано (захист токеном реалізовано).\n"
    : "Ресурс csrf відсутній — у цій версії токенів немає, POST надсилаються без токена.\n";

$suf  = bin2hex(random_bytes(3));
$n    = 0;
$name = function (string $tail = '') use ($suf, &$n): string {
    return 'S-AUDIT-' . $suf . '-' . (++$n) . $tail;
};
$future = '2031-03-10';
$future2 = '2031-03-12';

/** Створює кімнату з правильним токеном; повертає id або null. */
$makeRoom = function () use ($api, &$jarA, $token, $name): ?int {
    $r = jsonPost($api . '?resource=rooms', ['number' => $name(), 'capacity' => 2, 'price_per_night' => 1000], $jarA, $token);
    return $r['status'] === 201 ? (int)$r['json']['data']['id'] : null;
};

// ---------- A. SQL-ін'єкції ----------

foreach ([
    "' OR '1'='1"              => "min_capacity=%27%20OR%20%271%27%3D%271",
    '1 OR 1=1'                 => 'min_capacity=1%20OR%201%3D1',
    '1; DROP TABLE rooms; --'  => 'min_capacity=1%3B%20DROP%20TABLE%20rooms%3B%20--',
    '0 UNION SELECT 1,2,3,4'   => 'min_capacity=0%20UNION%20SELECT%201%2C2%2C3%2C4',
] as $label => $qs) {
    $r = http('GET', "{$api}?resource=rooms&{$qs}", [], null, $jarA);
    record('A.SQLi', "фільтр місткості: {$label}", $r['status'] === 400 && ($r['json']['success'] ?? null) === false, 'HTTP ' . $r['status']);
}
$r = http('GET', $api . '?resource=rooms&id=0%20UNION%20SELECT%201%2C2%2C3%2C4', [], null, $jarA);
record('A.SQLi', 'id кімнати: 0 UNION SELECT ...', $r['status'] === 400, 'HTTP ' . $r['status']);
$r = http('GET', $api . '?resource=rooms&id=1%20OR%201%3D1', [], null, $jarA);
record('A.SQLi', 'id кімнати: 1 OR 1=1', $r['status'] === 400, 'HTTP ' . $r['status']);

$before = roomCount($api);
$evil = "S-AUDIT-{$suf}'); DELETE FROM rooms; --";
$r = jsonPost($api . '?resource=rooms', ['number' => $evil, 'capacity' => 2, 'price_per_night' => 1000], $jarA, $token);
$after = roomCount($api);
$stored = $r['status'] === 201 && ($r['json']['data']['number'] ?? null) === $evil;
record(
    'A.SQLi',
    "payload у тілі POST (number): {$evil}",
    $stored && $after === $before + 1,
    "HTTP {$r['status']}, кімнат було {$before}, стало {$after}; payload збережено як звичайний текст: " . ($stored ? 'так' : 'ні')
);

// ---------- B. XSS ----------

$xss = '<script>alert(1)</script>';
$xssNumber = $name($xss);
$r = jsonPost($api . '?resource=rooms', ['number' => $xssNumber, 'capacity' => 2, 'price_per_night' => 1000], $jarA, $token);
if ($r['status'] === 201) {
    $rid = (int)$r['json']['data']['id'];
    $g = http('GET', "{$api}?resource=rooms&id={$rid}", [], null, $jarA);
    $rawHasTag = stripos($g['body'], '<script') !== false;
    $intact    = ($g['json']['data']['number'] ?? null) === $xssNumber;
    record('B.XSS', 'number = <script>alert(1)</script>: у сирій JSON-відповіді немає живого тегу', !$rawHasTag, $rawHasTag ? 'тег іде у відповіді як є' : 'теги екрановано (\\u003C)');
    record('B.XSS', 'значення після декодування JSON не спотворено', $intact);
    record('B.XSS', 'заголовок X-Content-Type-Options: nosniff', ($g['headers']['x-content-type-options'] ?? '') === 'nosniff');
} else {
    record('B.XSS', 'number = <script>alert(1)</script>', false, 'кімнату не створено: HTTP ' . $r['status'] . ' (перевірте токен/доступ)');
}

$roomId = $makeRoom();
if ($roomId !== null) {
    $img = '<img src=x onerror=alert(1)>';
    $r = jsonPost("{$api}?resource=rooms&action=book&id={$roomId}", ['check_in' => '2031-05-01', 'check_out' => '2031-05-03', 'guest_name' => $img], $jarA, $token);
    $okBook = $r['status'] === 201;
    record(
        'B.XSS',
        'guest_name = <img src=x onerror=alert(1)>: у сирій відповіді немає живого тегу',
        $okBook && stripos($r['body'], '<img') === false,
        'HTTP ' . $r['status']
    );
}

$page = http('GET', $base . '/index.php', [], null, $jarA);
$csp  = $page['headers']['content-security-policy'] ?? '';
record('B.XSS', 'сторінка index.php має Content-Security-Policy', $csp !== '', $csp !== '' ? 'є' : 'немає');
record('B.XSS', "у HTML сторінки немає inline-скриптів (CSP default-src 'self' їх і так заборонить)", !preg_match('#<script(?![^>]*\bsrc=)[^>]*>#i', $page['body']));

// ---------- C. CSRF ----------

$p = fn() => ['number' => $name(), 'capacity' => 2, 'price_per_night' => 1000];
$jarB = []; // «інший браузер»: без cookie сесії жертви

$r = jsonPost($api . '?resource=rooms', $p(), $jarB, null);
record('C.CSRF', 'POST створення кімнати без токена відхиляється', $r['status'] === 403, 'HTTP ' . $r['status']);

$r = jsonPost($api . '?resource=rooms', $p(), $jarA, str_repeat('0', 64));
record('C.CSRF', 'POST зі старим/невірним токеном відхиляється', $r['status'] === 403, 'HTTP ' . $r['status']);

$f = $p();
$r = rawPost($api . '?resource=rooms', 'application/x-www-form-urlencoded', http_build_query($f), $jarB);
record('C.CSRF', 'міжсайтова HTML-форма (x-www-form-urlencoded) без токена відхиляється', $r['status'] === 403, 'HTTP ' . $r['status']);

$r = rawPost($api . '?resource=rooms', 'text/plain', json_encode($p()), $jarB);
record('C.CSRF', 'міжсайтова форма enctype=text/plain з JSON без токена відхиляється', $r['status'] === 403, 'HTTP ' . $r['status']);

if ($token !== null) {
    $jarC = [];
    $r = jsonPost($api . '?resource=rooms', $p(), $jarC, $token);
    record('C.CSRF', 'дійсний токен, але чужа сесія (без cookie) відхиляється', $r['status'] === 403, 'HTTP ' . $r['status']);
} else {
    record('C.CSRF', 'дійсний токен, але чужа сесія відхиляється', null, 'токенів у цій версії немає');
}

$r = jsonPost($api . '?resource=rooms', $p(), $jarA, $token);
record('C.CSRF', 'контроль: легітимний POST із токеном проходить', $r['status'] === 201, 'HTTP ' . $r['status']);

$r = jsonPost($api . '?resource=rooms', $p() + ($token !== null ? ['csrf_token' => $token] : []), $jarA, null);
record('C.CSRF', 'контроль: токен у полі форми csrf_token теж приймається', $r['status'] === 201, 'HTTP ' . $r['status']);

$roomForBook = $makeRoom();
if ($roomForBook !== null) {
    $r = jsonPost("{$api}?resource=rooms&action=book&id={$roomForBook}", ['check_in' => '2031-06-01', 'check_out' => '2031-06-03'], $jarB, null);
    record('C.CSRF', 'бронювання (action=book) без токена відхиляється', $r['status'] === 403, 'HTTP ' . $r['status']);
}

// ---------- D. Дії через GET і скасування бронювання ----------

$roomD = $makeRoom();
if ($roomD !== null) {
    $bk = jsonPost("{$api}?resource=rooms&action=book&id={$roomD}", ['check_in' => $future, 'check_out' => $future2, 'guest_name' => 'Audit'], $jarA, $token);
    $bid = $bk['status'] === 201 ? (int)$bk['json']['data']['booking_id'] : 0;
    record('D.GET', 'підготовка: бронювання створено', $bid > 0, 'HTTP ' . $bk['status']);

    if ($bid > 0) {
        $g = http('GET', "{$api}?resource=bookings&action=cancel&id={$bid}", [], null, $jarA);
        $dup = jsonPost("{$api}?resource=rooms&action=book&id={$roomD}", ['check_in' => $future, 'check_out' => $future2], $jarA, $token);
        record('D.GET', 'видалення бронювання за GET-посиланням не виконується (бронювання лишилось)', $dup['status'] === 409, "GET -> HTTP {$g['status']}, повторне бронювання тих самих дат -> {$dup['status']} (409 = бронювання існує)");
        record('D.GET', 'GET із action=cancel відповідає 405 (а не 200)', $g['status'] === 405 ? true : ($g['status'] === 404 ? null : false), 'HTTP ' . $g['status'] . ($g['status'] === 404 ? ' — у цій версії ресурсу bookings немає' : ''));

        $g2 = http('GET', "{$api}?resource=rooms&action=book&id={$roomD}&check_in=2031-04-01&check_out=2031-04-03", [], null, $jarA);
        $try = jsonPost("{$api}?resource=rooms&action=book&id={$roomD}", ['check_in' => '2031-04-01', 'check_out' => '2031-04-03'], $jarA, $token);
        record('D.GET', 'бронювання за GET-посиланням не створюється', $try['status'] === 201, "GET -> HTTP {$g2['status']}, подальший POST тих самих дат -> {$try['status']} (201 = дати були вільні)");

        $c0 = jsonPost("{$api}?resource=bookings&action=cancel&id={$bid}", [], $jarB, null);
        if ($c0['status'] === 404 && stripos($c0['body'], 'Невідомий ресурс') !== false) {
            record('D.GET', 'скасування POST без токена відхиляється', null, 'ресурсу bookings у цій версії немає');
            record('D.GET', 'скасування POST із токеном працює', null, 'ресурсу bookings у цій версії немає');
        } else {
            record('D.GET', 'скасування POST без токена відхиляється', $c0['status'] === 403, 'HTTP ' . $c0['status']);
            $c1 = jsonPost("{$api}?resource=bookings&action=cancel&id={$bid}", [], $jarA, $token);
            record('D.GET', 'скасування POST із токеном працює', $c1['status'] === 200, 'HTTP ' . $c1['status']);
            $c2 = jsonPost("{$api}?resource=bookings&action=cancel&id={$bid}", [], $jarA, $token);
            record('D.GET', 'повторне скасування -> 404', $c2['status'] === 404, 'HTTP ' . $c2['status']);
            $re = jsonPost("{$api}?resource=rooms&action=book&id={$roomD}", ['check_in' => $future, 'check_out' => $future2], $jarA, $token);
            record('D.GET', 'після скасування дати знову вільні', $re['status'] === 201, 'HTTP ' . $re['status']);
            foreach (['abc', '-1', '0', '99999999999999999999', '1%20OR%201%3D1'] as $bad) {
                $cb = jsonPost("{$api}?resource=bookings&action=cancel&id={$bad}", [], $jarA, $token);
                record('D.GET', "скасування з некоректним id={$bad} -> 400", $cb['status'] === 400, 'HTTP ' . $cb['status']);
            }
        }
    }
}

// ---------- E. Валідація на сервері ----------

$roomE = $makeRoom();
$cases = [
    'порожнє тіло {} (відсутні number/capacity/price)'            => [$api . '?resource=rooms', []],
    'number = [] (масив)'                                         => [$api . '?resource=rooms', ['number' => ['a'], 'capacity' => 2, 'price_per_night' => 1000]],
    'number = {"x":1} (об\'єкт)'                                  => [$api . '?resource=rooms', ['number' => ['x' => 1], 'capacity' => 2, 'price_per_night' => 1000]],
    'number із керівним символом \\u0001'                          => [$api . '?resource=rooms', ['number' => "S-AUDIT-{$suf}\x01x", 'capacity' => 2, 'price_per_night' => 1000]],
    'number довший за 100 символів'                               => [$api . '?resource=rooms', ['number' => str_repeat('a', 101), 'capacity' => 2, 'price_per_night' => 1000]],
    'capacity = -1'                                               => [$api . '?resource=rooms', ['number' => $name(), 'capacity' => -1, 'price_per_night' => 1000]],
    'capacity = "abc"'                                            => [$api . '?resource=rooms', ['number' => $name(), 'capacity' => 'abc', 'price_per_night' => 1000]],
    'capacity = 99999999999999999999 (завелике)'                  => [$api . '?resource=rooms', ['number' => $name(), 'capacity' => 99999999999999999999, 'price_per_night' => 1000]],
    'capacity = [] (масив)'                                       => [$api . '?resource=rooms', ['number' => $name(), 'capacity' => [], 'price_per_night' => 1000]],
    'price_per_night = 0'                                         => [$api . '?resource=rooms', ['number' => $name(), 'capacity' => 2, 'price_per_night' => 0]],
    'price_per_night = "abc"'                                     => [$api . '?resource=rooms', ['number' => $name(), 'capacity' => 2, 'price_per_night' => 'abc']],
    'price_per_night = 1e30 (завелике)'                           => [$api . '?resource=rooms', ['number' => $name(), 'capacity' => 2, 'price_per_night' => 1e30]],
];
if ($roomE !== null) {
    $cases += [
        'book: guest_name = [] (масив)'                           => ["{$api}?resource=rooms&action=book&id={$roomE}", ['check_in' => '2031-07-01', 'check_out' => '2031-07-02', 'guest_name' => ['x']]],
        'book: відсутні дати'                                     => ["{$api}?resource=rooms&action=book&id={$roomE}", []],
        'book: check_in = 2031-02-30 (неіснуюча дата)'            => ["{$api}?resource=rooms&action=book&id={$roomE}", ['check_in' => '2031-02-30', 'check_out' => '2031-03-02']],
        'book: check_out раніше за check_in'                      => ["{$api}?resource=rooms&action=book&id={$roomE}", ['check_in' => '2031-07-05', 'check_out' => '2031-07-01']],
        'book: check_in у минулому'                               => ["{$api}?resource=rooms&action=book&id={$roomE}", ['check_in' => '2020-01-01', 'check_out' => '2020-01-02']],
    ];
}
foreach ($cases as $label => [$url, $payload]) {
    $r = jsonPost($url, $payload, $jarA, $token);
    record('E.VALID', $label . ' -> 400', $r['status'] === 400, 'HTTP ' . $r['status']);
}
$r = rawPost($api . '?resource=rooms', 'application/json', '{bad json', $jarA, $token);
record('E.VALID', 'некоректний JSON -> 400', $r['status'] === 400, 'HTTP ' . $r['status']);
$r = rawPost($api . '?resource=rooms', 'application/json', '123', $jarA, $token);
record('E.VALID', 'JSON-скаляр замість об\'єкта -> 400', $r['status'] === 400, 'HTTP ' . $r['status']);

// ---------- F. Обробка помилок ----------

$d = http('DELETE', $api . '?resource=rooms&id=1', [], null, $jarA);
record('F.ERR', 'непідтримуваний метод DELETE -> 405 у JSON', $d['status'] === 405 && is_array($d['json']), 'HTTP ' . $d['status']);
$d = http('GET', $api . '?resource=unknown', [], null, $jarA);
record('F.ERR', 'невідомий ресурс -> 404 у JSON', $d['status'] === 404 && is_array($d['json']), 'HTTP ' . $d['status']);

$leak = [];
$patterns = ['/Warning:/i', '/Notice:/i', '/Deprecated:/i', '/Fatal error/i', '/Stack trace/', '/PDOException/', '/SQLSTATE/', '/<b>/'];
$notJson = [];
foreach ($allBodies as [$req, $body]) {
    if ($body === '' ) {
        continue;
    }
    if (!is_array(json_decode($body, true)) && stripos($req, 'index.php') === false) {
        $notJson[] = $req;
    }
    foreach ($patterns as $pt) {
        if (preg_match($pt, $body) && stripos($req, 'index.php') === false) {
            $leak[] = $req . ' ~ ' . $pt;
        }
    }
}
record('F.ERR', 'жодна відповідь API не містить Warning/Notice/PDOException/SQLSTATE/HTML', !$leak, $leak ? implode('; ', array_slice($leak, 0, 3)) : count($allBodies) . ' відповідей перевірено');
record('F.ERR', 'усі відповіді API — чистий JSON (нічого перед JSON)', !$notJson, $notJson ? implode('; ', array_slice($notJson, 0, 3)) : '');

// ---------- Підсумок ----------

$pass = $fail = $na = 0;
foreach ($results as [, , $ok]) {
    if ($ok === null) { $na++; } elseif ($ok) { $pass++; } else { $fail++; }
}
echo str_repeat('=', 78) . "\n";
echo "Разом: PASS {$pass}, FAIL {$fail}, N/A {$na}\n";
echo "Тестові кімнати S-AUDIT-* можна прибрати командою: php seed.php clear\n";
exit($fail > 0 ? 1 : 0);
