<?php
/**
 * Backend Handler Autentikasi (Login, Register, Logout)
 * Menggunakan PHP Native + MongoDB (collection: users).
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';

start_secure_session();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['error' => 'Method tidak diizinkan'], 405);
}

$action = $_POST['action'] ?? '';

if (!verify_csrf_token()) {
    $targetPage = ($action === 'register') ? 'pages/register.php' : 'pages/login.php';
    set_flash('error', 'Token keamanan tidak valid atau sesi telah kedaluwarsa. Silakan coba lagi.');
    redirect_to($targetPage);
}

switch ($action) {
    case 'register':
        handle_register();
        break;

    case 'login':
        handle_login();
        break;

    case 'logout':
        handle_logout();
        break;

    default:
        set_flash('error', 'Aksi autentikasi tidak dikenali.');
        redirect_to('pages/login.php');
}

/**
 * Proses pendaftaran pengguna baru ke MongoDB
 */
function handle_register(): void
{
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
    $termsAccepted = isset($_POST['terms']);

    if ($name === '' || $email === '' || $password === '' || $confirmPassword === '') {
        set_flash('error', 'Semua kolom wajib diisi.');
        redirect_to('pages/register.php');
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        set_flash('error', 'Format email tidak valid.');
        redirect_to('pages/register.php');
    }

    if (mb_strlen($password, 'UTF-8') < 8) {
        set_flash('error', 'Password minimal harus terdiri dari 8 karakter.');
        redirect_to('pages/register.php');
    }

    if ($password !== $confirmPassword) {
        set_flash('error', 'Konfirmasi password tidak sama dengan password.');
        redirect_to('pages/register.php');
    }

    if (!$termsAccepted) {
        set_flash('error', 'Harap setujui Syarat dan Ketentuan serta Kebijakan Privasi.');
        redirect_to('pages/register.php');
    }

    try {
        $users = mongo_collection('users');

        // Cek apakah email sudah terdaftar
        $existingUser = $users->findOne(['email' => $email]);
        if ($existingUser !== null) {
            set_flash('error', 'Email sudah terdaftar. Silakan masuk atau gunakan email lain.');
            redirect_to('pages/register.php');
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $result = $users->insertOne([
            'name' => $name,
            'email' => $email,
            'password_hash' => $passwordHash,
            'created_at' => mongo_now(),
            'updated_at' => mongo_now(),
        ]);

        if ($result->getInsertedCount() !== 1) {
            set_flash('error', 'Pendaftaran gagal disimpan. Silakan coba lagi.');
            redirect_to('pages/register.php');
        }

        set_flash('success', 'Akun berhasil dibuat! Silakan masuk menggunakan email dan password Anda.');
        redirect_to('pages/login.php');
    } catch (\Throwable $e) {
        set_flash('error', 'Terjadi kendala saat mendaftar. Pastikan layanan MongoDB aktif.');
        redirect_to('pages/register.php');
    }
}

/**
 * Proses login pengguna dengan verifikasi MongoDB & password_verify
 */
function handle_login(): void
{
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $remember = isset($_POST['remember']);

    if ($email === '' || $password === '') {
        set_flash('error', 'Email dan password wajib diisi.');
        redirect_to('pages/login.php');
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        set_flash('error', 'Format email tidak valid.');
        redirect_to('pages/login.php');
    }

    try {
        $users = mongo_collection('users');
        $user = $users->findOne(['email' => $email]);

        if ($user === null || !password_verify($password, (string) ($user['password_hash'] ?? ''))) {
            set_flash('error', 'Email atau password salah.');
            redirect_to('pages/login.php');
        }

        // Regenerasi ID session untuk mencegah session fixation
        session_regenerate_id(true);

        // Simpan MongoDB ObjectId dalam bentuk string 24-karakter hex
        $_SESSION['user_id'] = (string) $user['_id'];
        $_SESSION['user_name'] = (string) ($user['name'] ?? 'Muslimah');
        $_SESSION['user_email'] = (string) ($user['email'] ?? $email);

        // Jika "Ingat saya" dicentang, perpanjang cookie session selama 7 hari
        if ($remember) {
            $params = session_get_cookie_params();
            setcookie(session_name(), session_id(), [
                'expires' => time() + (60 * 60 * 24 * 7),
                'path' => $params['path'] ?: '/',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        set_flash('success', 'Selamat datang kembali, ' . $_SESSION['user_name'] . '!');
        redirect_to('pages/dashboard.php');
    } catch (\Throwable $e) {
        set_flash('error', 'Terjadi kendala saat masuk. Pastikan layanan MongoDB aktif.');
        redirect_to('pages/login.php');
    }
}

/**
 * Proses logout pengguna dan hapus session
 */
function handle_logout(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'] ?: '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    session_destroy();

    start_secure_session();
    set_flash('success', 'Anda telah berhasil keluar dari akun.');
    redirect_to('pages/login.php');
}
