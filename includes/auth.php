<?php
/**
 * Helper Autentikasi & Session
 */

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/config/mongodb.php';

/**
 * Memulai session PHP dengan pengaturan cookie yang aman
 */
function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true, // Cegah akses cookie via JavaScript (anti XSS)
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

/**
 * Mengecek apakah pengguna sudah login
 */
function is_logged_in(): bool
{
    start_secure_session();
    return isset($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0;
}

/**
 * Mengambil ID pengguna yang sedang login
 */
function current_user_id(): ?int
{
    start_secure_session();
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

/**
 * Mengambil data ringkas pengguna yang sedang login dari session
 */
function current_user(): array
{
    start_secure_session();

    return [
        'id' => $_SESSION['user_id'] ?? null,
        'name' => $_SESSION['user_name'] ?? 'Muslimah',
        'email' => $_SESSION['user_email'] ?? '',
    ];
}

/**
 * Memaksa halaman privat hanya bisa diakses oleh pengguna yang sudah login
 */
function require_login(): void
{
    if (!is_logged_in()) {
        header('Location: ' . app_url('pages/login.php'));
        exit;
    }
}
