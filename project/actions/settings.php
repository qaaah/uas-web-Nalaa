<?php
/**
 * Backend Handler Fitur Settings Nalaa
 * Mengelola pengaturan akun (nama, email, kota, password) dan preferensi
 * kalender & notifikasi pada collection `users` (sub-objek `settings`).
 *
 * Keamanan:
 * - Wajib login (require_login)
 * - Proteksi CSRF (verify_csrf_token)
 * - Password hashing dengan password_hash() / password_verify()
 * - Data terpisah ketat per userId (MongoDB ObjectId)
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/services/aladhan.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('pages/settings.php');
}

if (!verify_csrf_token()) {
    set_flash('error', 'Token keamanan tidak valid atau sesi kedaluwarsa. Silakan coba lagi.');
    redirect_to('pages/settings.php');
}

$userId = current_user_object_id();
if ($userId === null) {
    redirect_to('pages/login.php');
}

$action = trim((string) ($_POST['action'] ?? ''));

try {
    $usersCol = mongo_collection('users');

    $user = $usersCol->findOne(['_id' => $userId]);
    if ($user === null) {
        set_flash('error', 'Akun tidak ditemukan. Silakan keluar lalu masuk kembali.');
        redirect_to('pages/settings.php');
    }

    switch ($action) {
        case 'update_account':
            $name = trim((string) ($_POST['name'] ?? ''));
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $kota = trim((string) ($_POST['kota'] ?? ''));

            if ($name === '' || mb_strlen($name, 'UTF-8') > 80) {
                set_flash('error', 'Nama lengkap wajib diisi (maksimal 80 karakter).');
                redirect_to('pages/settings.php');
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                set_flash('error', 'Format email tidak valid.');
                redirect_to('pages/settings.php');
            }

            if (mb_strlen($kota, 'UTF-8') > 60) {
                set_flash('error', 'Nama kota maksimal 60 karakter.');
                redirect_to('pages/settings.php');
            }

            // Pastikan email tidak digunakan oleh akun lain
            $duplicate = $usersCol->findOne([
                'email' => $email,
                '_id' => ['$ne' => $userId],
            ]);
            if ($duplicate !== null) {
                set_flash('error', 'Email sudah terdaftar pada akun lain. Silakan gunakan email berbeda.');
                redirect_to('pages/settings.php');
            }

            $usersCol->updateOne(
                ['_id' => $userId],
                [
                    '$set' => [
                        'name' => $name,
                        'email' => $email,
                        'kota' => $kota,
                        'updated_at' => mongo_now(),
                    ],
                ]
            );

            // Sinkronisasi session agar topbar/sidebar langsung terbarui
            $_SESSION['user_name'] = $name;
            $_SESSION['user_email'] = $email;

            set_flash('success', 'Informasi akun berhasil diperbarui.');
            break;

        case 'change_password':
            $currentPassword = (string) ($_POST['current_password'] ?? '');
            $newPassword = (string) ($_POST['new_password'] ?? '');
            $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

            if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
                set_flash('error', 'Semua kolom password wajib diisi.');
                redirect_to('pages/settings.php');
            }

            if (!password_verify($currentPassword, (string) ($user['password_hash'] ?? ''))) {
                set_flash('error', 'Password lama yang Anda masukkan salah.');
                redirect_to('pages/settings.php');
            }

            if (mb_strlen($newPassword, 'UTF-8') < 8) {
                set_flash('error', 'Password baru minimal harus terdiri dari 8 karakter.');
                redirect_to('pages/settings.php');
            }

            if ($newPassword !== $confirmPassword) {
                set_flash('error', 'Konfirmasi password tidak sama dengan password baru.');
                redirect_to('pages/settings.php');
            }

            if (password_verify($newPassword, (string) ($user['password_hash'] ?? ''))) {
                set_flash('error', 'Password baru harus berbeda dari password lama.');
                redirect_to('pages/settings.php');
            }

            $usersCol->updateOne(
                ['_id' => $userId],
                [
                    '$set' => [
                        'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                        'password_updated_at' => mongo_now(),
                        'updated_at' => mongo_now(),
                    ],
                ]
            );

            session_regenerate_id(true);
            set_flash('success', 'Password akun berhasil diubah.');
            break;

        case 'save_calendar_prefs':
            $offsetRaw = filter_input(INPUT_POST, 'hijri_offset', FILTER_VALIDATE_INT);
            $hijriOffset = ($offsetRaw !== false && $offsetRaw !== null) ? $offsetRaw : 0;
            $hijriOffset = max(-2, min(2, $hijriOffset));

            $methodRaw = filter_input(INPUT_POST, 'prayer_method', FILTER_VALIDATE_INT);
            $allowedMethods = [20, 3, 2]; // Kemenag RI, MWL, ISNA
            $prayerMethod = ($methodRaw !== false && $methodRaw !== null && in_array($methodRaw, $allowedMethods, true))
                ? $methodRaw
                : 20;

            $existingSettings = is_array($user['settings'] ?? null) || is_object($user['settings'] ?? null)
                ? (array) $user['settings']
                : [];

            $usersCol->updateOne(
                ['_id' => $userId],
                [
                    '$set' => [
                        'settings' => array_merge([
                            'hijri_offset' => 0,
                            'prayer_method' => 20,
                            'language' => 'id',
                            'notif_ibadah_harian' => true,
                            'notif_ramadan' => true,
                            'notif_puasa_sunnah' => true,
                            'notif_siklus' => true,
                        ], $existingSettings, [
                            'hijri_offset' => $hijriOffset,
                            'prayer_method' => $prayerMethod,
                            'language' => 'id',
                        ]),
                        'updated_at' => mongo_now(),
                    ],
                ]
            );

            set_flash('success', 'Preferensi kalender Hijriah berhasil disimpan.');
            break;

        case 'save_notifications':
            $notifIbadah = isset($_POST['notif_ibadah_harian']);
            $notifRamadan = isset($_POST['notif_ramadan']);
            $notifPuasa = isset($_POST['notif_puasa_sunnah']);
            $notifSiklus = isset($_POST['notif_siklus']);

            $existingSettings = is_array($user['settings'] ?? null) || is_object($user['settings'] ?? null)
                ? (array) $user['settings']
                : [];

            $usersCol->updateOne(
                ['_id' => $userId],
                [
                    '$set' => [
                        'settings' => array_merge([
                            'hijri_offset' => 0,
                            'prayer_method' => 20,
                            'language' => 'id',
                            'notif_ibadah_harian' => true,
                            'notif_ramadan' => true,
                            'notif_puasa_sunnah' => true,
                            'notif_siklus' => true,
                        ], $existingSettings, [
                            'notif_ibadah_harian' => $notifIbadah,
                            'notif_ramadan' => $notifRamadan,
                            'notif_puasa_sunnah' => $notifPuasa,
                            'notif_siklus' => $notifSiklus,
                        ]),
                        'updated_at' => mongo_now(),
                    ],
                ]
            );

            // Sinkronisasi ringan ke collection `ramadan` (doc_type: plan) jika pengguna sudah memiliki dokumen rencana Ramadan
            mongo_collection('ramadan')->updateMany(
                ['userId' => $userId, 'doc_type' => 'plan'],
                [
                    '$set' => [
                        'reminders.countdown' => $notifRamadan,
                        'updated_at' => mongo_now(),
                    ],
                ]
            );

            set_flash('success', 'Preferensi notifikasi dan pengingat berhasil disimpan.');
            break;

        default:
            set_flash('error', 'Aksi pengaturan tidak dikenali.');
            break;
    }
} catch (\Throwable $e) {
    error_log('Settings action error: ' . $e->getMessage());
    set_flash('error', 'Terjadi kendala saat menyimpan pengaturan. Pastikan layanan MongoDB aktif.');
}

redirect_to('pages/settings.php');
