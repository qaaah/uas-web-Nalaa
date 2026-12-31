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
 * Mengecek apakah pengguna sudah login (session berisi MongoDB ObjectId yang valid)
 */
function is_logged_in(): bool
{
    start_secure_session();
    $userId = $_SESSION['user_id'] ?? null;
    return is_string($userId) && mongo_object_id($userId) !== null;
}

/**
 * Mengambil ID pengguna (string 24 karakter hex ObjectId) yang sedang login
 */
function current_user_id(): ?string
{
    start_secure_session();
    $userId = $_SESSION['user_id'] ?? null;
    return (is_string($userId) && mongo_object_id($userId) !== null) ? $userId : null;
}

/**
 * Mengambil ID pengguna dalam bentuk objek MongoDB\BSON\ObjectId
 */
function current_user_object_id(): ?\MongoDB\BSON\ObjectId
{
    $userId = current_user_id();
    return $userId !== null ? mongo_object_id($userId) : null;
}

/**
 * Mengambil data ringkas pengguna yang sedang login dari session
 */
function current_user(): array
{
    start_secure_session();

    return [
        'id' => current_user_id(),
        'name' => $_SESSION['user_name'] ?? 'Muslimah',
        'email' => $_SESSION['user_email'] ?? '',
    ];
}

/**
 * Mengambil URL foto profil pengguna jika tersedia (di-cache di session agar hemat query)
 */
function current_user_avatar_url(): ?string
{
    start_secure_session();
    $userId = current_user_object_id();
    if ($userId === null) {
        return null;
    }

    if (!array_key_exists('user_foto', $_SESSION)) {
        try {
            $doc = mongo_collection('users')->findOne(
                ['_id' => $userId],
                ['projection' => ['foto' => 1]]
            );
            $_SESSION['user_foto'] = is_string($doc['foto'] ?? null) ? $doc['foto'] : '';
        } catch (\Throwable $e) {
            return null;
        }
    }

    $foto = basename((string) ($_SESSION['user_foto'] ?? ''));
    if ($foto === '') {
        return null;
    }

    $filePath = dirname(__DIR__) . '/assets/uploads/avatars/' . $foto;
    if (!is_file($filePath)) {
        return null;
    }

    return app_url('assets/uploads/avatars/' . $foto) . '?v=' . filemtime($filePath);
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
