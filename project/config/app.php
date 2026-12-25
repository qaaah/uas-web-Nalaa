<?php
/**
 * Konfigurasi Utama Aplikasi Nalaa
 * File ini membaca konfigurasi dari file .env dan menyediakan helper dasar.
 */

// Lokasi file .env di root proyek
$envPath = dirname(__DIR__) . '/.env';

if (file_exists($envPath)) {
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    foreach ($lines as $line) {
        $line = trim($line);

        // Lewati baris komentar (#) atau baris tanpa tanda '='
        if ($line === '' || strpos($line, '#') === 0 || strpos($line, '=') === false) {
            continue;
        }

        list($key, $value) = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);

        // Hapus tanda kutip di awal dan akhir nilai jika ada
        $value = trim($value, "\"'");

        // Simpan ke $_ENV dan getenv()
        if (!array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $value;
            putenv("$key=$value");
        }
    }
}

/**
 * Mengambil nilai konfigurasi dari .env dengan nilai bawaan (default)
 */
function env_get(string $key, string $default = ''): string
{
    if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
        return $_ENV[$key];
    }

    $val = getenv($key);
    return ($val !== false && $val !== '') ? $val : $default;
}

/**
 * Menghasilkan URL lengkap aplikasi berdasarkan APP_URL di .env
 */
function app_url(string $path = ''): string
{
    $baseUrl = rtrim(env_get('APP_URL', 'http://localhost/uas-web-Nalaa/project'), '/');
    $cleanPath = ltrim($path, '/');

    return $cleanPath === '' ? $baseUrl : $baseUrl . '/' . $cleanPath;
}

// Atur zona waktu aplikasi
date_default_timezone_set(env_get('APP_TIMEZONE', 'Asia/Jakarta'));
