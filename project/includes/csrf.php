<?php
/**
 * Helper Proteksi CSRF (Cross-Site Request Forgery)
 */

require_once __DIR__ . '/auth.php';

/**
 * Mengambil atau membuat CSRF token di dalam session
 */
function csrf_token(): string
{
    start_secure_session();

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Menghasilkan input hidden untuk form HTML
 */
function csrf_field(): string
{
    $token = htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8');
    return '<input type="hidden" name="csrf_token" value="' . $token . '">';
}

/**
 * Memverifikasi CSRF token dari form POST atau header X-CSRF-Token (fetch API)
 */
function verify_csrf_token(?string $submittedToken = null): bool
{
    start_secure_session();

    if ($submittedToken === null) {
        $submittedToken = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    }

    if (empty($_SESSION['csrf_token']) || empty($submittedToken)) {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $submittedToken);
}
