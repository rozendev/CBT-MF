<?php

require __DIR__ . '/../vendor/autoload.php';

// Beberapa unit yang diuji memanggil helper CodeIgniter langsung, sedangkan
// bootstrap ini sengaja tidak memuat framework (tes unit harus cepat dan tidak
// butuh container). Sediakan seadanya, dan hanya kalau framework belum ada.
if (! function_exists('env')) {
    function env(string $key, $default = null)
    {
        return $_ENV[$key] ?? $_SERVER[$key] ?? (getenv($key) ?: $default);
    }
}

if (! defined('WRITEPATH')) {
    define('WRITEPATH', realpath(__DIR__ . '/../writable') . DIRECTORY_SEPARATOR);
}

if (! function_exists('base_url')) {
    function base_url(string $relativePath = ''): string
    {
        $base = rtrim((string) env('app.baseURL', 'http://localhost:8080/'), '/');
        $rel  = ltrim($relativePath, '/');
        return $rel === '' ? $base . '/' : $base . '/' . $rel;
    }
}

if (! function_exists('log_message')) {
    function log_message(string $level, string $message, array $context = []): void
    {
        // Tes tidak menegaskan apa pun soal log; buang saja.
    }
}
