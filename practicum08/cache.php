<?php
/**
 * cache.php — простий файловий кеш із часом життя (TTL), практикуми №7–8.
 *
 * Файли лежать у системній тимчасовій теці. Запис атомарний (tmp-файл + rename),
 * тому паралельні запити (ab -c 20) ніколи не побачать недописаний JSON.
 */

final class FileCache
{
    private const PREFIX = 'rooms_';

    /** Статус останнього звернення: hit | miss (для профайлінгу). */
    public static string $lastStatus = 'off';

    private static function dir(): string
    {
        // Окрема тека для кожної копії проєкту; права 0700 — інші користувачі системи не можуть
        // підкласти власний JSON у кеш і підмінити відповідь API (практикум №8).
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'practicum08_cache_' . substr(md5(__DIR__), 0, 8);
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        return $dir;
    }

    private static function path(string $key): string
    {
        return self::dir() . DIRECTORY_SEPARATOR . self::PREFIX . md5($key) . '.json';
    }

    /** Повертає значення з кешу, а якщо воно відсутнє чи застаріле — викликає $producer і зберігає результат. */
    public static function remember(string $key, int $ttlSeconds, callable $producer): mixed
    {
        $file = self::path($key);

        if (is_file($file) && (time() - (int)@filemtime($file)) < $ttlSeconds) {
            $raw = @file_get_contents($file);
            if ($raw !== false) {
                $value = json_decode($raw, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    self::$lastStatus = 'hit';
                    return $value;
                }
            }
        }

        $value = $producer();
        self::$lastStatus = 'miss';

        $tmp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, json_encode($value, JSON_UNESCAPED_UNICODE), LOCK_EX) !== false) {
            @rename($tmp, $file);
        }
        return $value;
    }

    /** Явна інвалідація: видаляє весь кеш списків кімнат (викликається після змін даних). */
    public static function clear(): void
    {
        foreach (glob(self::dir() . DIRECTORY_SEPARATOR . self::PREFIX . '*.json') ?: [] as $file) {
            @unlink($file);
        }
    }
}
