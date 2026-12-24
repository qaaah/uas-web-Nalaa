<?php
/**
 * Kumpulan Fungsi Pembantu Umum (Reusable Helpers)
 */

/**
 * Escape string sebelum ditampilkan ke HTML untuk mencegah XSS
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Mengirim respons JSON dengan HTTP status code yang sesuai
 */
function json_response(array $data, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Redirect ke URL tertentu
 */
function redirect_to(string $path): void
{
    header('Location: ' . app_url($path));
    exit;
}

/**
 * Mengambil inisial huruf pertama nama untuk avatar
 */
function get_initial(?string $name): string
{
    $trimmed = trim((string) $name);
    if ($trimmed === '') {
        return 'N';
    }
    return strtoupper(mb_substr($trimmed, 0, 1, 'UTF-8'));
}

/**
 * Format tanggal Indonesia (contoh: Selasa, 17 November 2026)
 */
function format_tanggal_indonesia(string $dateStr): string
{
    $hari = [
        'Sunday' => 'Minggu',
        'Monday' => 'Senin',
        'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday' => 'Kamis',
        'Friday' => 'Jumat',
        'Saturday' => 'Sabtu',
    ];

    $bulan = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    $timestamp = strtotime($dateStr);
    if ($timestamp === false) {
        return $dateStr;
    }

    $namaHari = $hari[date('l', $timestamp)] ?? date('l', $timestamp);
    $tgl = date('j', $timestamp);
    $namaBulan = $bulan[(int) date('n', $timestamp)] ?? date('F', $timestamp);
    $tahun = date('Y', $timestamp);

    return "{$namaHari}, {$tgl} {$namaBulan} {$tahun}";
}

/**
 * Menyimpan pesan flash sementara di session (error atau success)
 */
function set_flash(string $type, string $message): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

/**
 * Mengambil dan menghapus pesan flash dari session
 */
function get_flash(): ?array
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return $flash;
}
