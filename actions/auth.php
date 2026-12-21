<?php
/**
 * Backend Handler Autentikasi (Login, Register, Logout)
 * Akan diimplementasikan penuh pada Tahap 2.
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';

start_secure_session();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['error' => 'Method tidak diizinkan'], 405);
}

if (!verify_csrf_token()) {
    json_response(['error' => 'Token CSRF tidak valid'], 403);
}

$action = $_POST['action'] ?? '';
if ($action === 'logout') {
    $_SESSION = [];
    session_destroy();
    redirect_to('pages/login.php');
}

// Placeholder untuk login & register (Tahap 2)
redirect_to('pages/dashboard.php');
