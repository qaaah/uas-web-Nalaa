<?php
/**
 * Entry Point Utama Aplikasi Nalaa
 * Mengarahkan pengguna ke Dashboard jika sudah login, atau ke halaman Login jika belum.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    redirect_to('pages/dashboard.php');
}

redirect_to('pages/login.php');
