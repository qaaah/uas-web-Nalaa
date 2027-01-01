<?php
/**
 * Backend Handler Profile: data diri, foto, password, dan hapus akun.
 * Keluar memakai actions/auth.php milik modul autentikasi.
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';

require_login();

const PROFILE_HALAMAN = 'pages/profile.php';
const PROFILE_FOTO_MAKS = 2 * 1024 * 1024;
const PROFILE_FOTO_MIME = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
const PROFILE_COLLECTION = [
    'ibadah', 'menstrual', 'qadha', 'qadha_settings', 'ramadan',
    'ibadah_logs', 'ibadah_targets', 'menstrual_cycles', 'menstrual_wellness_logs',
    'qadha_debts', 'qadha_logs', 'ramadan_plans', 'ramadan_fasting_logs', 'user_settings',
];

function profile_is_fetch(): bool
{
    return strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'fetch';
}

function profile_selesai(string $type, string $message, array $extra = []): void
{
    if (profile_is_fetch()) {
        $ok = ($type === 'success');
        if ($ok) {
            set_flash($type, $message);
        }
        json_response(['ok' => $ok, 'message' => $message] + $extra, $ok ? 200 : 400);
    }

    set_flash($type, $message);
    redirect_to(PROFILE_HALAMAN);
}

function profile_input(string $key): string
{
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}

function profile_hapus_file_foto(?string $foto): void
{
    if ($foto) {
        $path = dirname(__DIR__) . '/assets/uploads/avatars/' . basename($foto);
        if (is_file($path)) {
            unlink($path);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to(PROFILE_HALAMAN);
}

// Kiriman yang melebihi post_max_size membuat $_POST kosong
if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    profile_selesai('error', 'File terlalu besar. Ukuran foto maksimal 2 MB.');
}

if (!verify_csrf_token()) {
    profile_selesai('error', 'Token keamanan tidak valid atau sesi telah kedaluwarsa. Silakan coba lagi.');
}

$userId = current_user_object_id();

try {
    $users = mongo_collection('users');
    $user = $users->findOne(['_id' => $userId]);
    if ($user === null) {
        profile_selesai('error', 'Akun tidak ditemukan. Silakan keluar lalu masuk lagi.');
    }

    switch (profile_input('action')) {
        case 'data_diri':
            $nama = trim(profile_input('name'));
            $email = strtolower(trim(profile_input('email')));
            $kota = trim(profile_input('kota'));

            if ($nama === '' || mb_strlen($nama, 'UTF-8') > 80) {
                profile_selesai('error', 'Nama lengkap wajib diisi, maksimal 80 karakter.');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                profile_selesai('error', 'Format email tidak valid.');
            }
            if (mb_strlen($kota, 'UTF-8') > 60) {
                profile_selesai('error', 'Nama kota maksimal 60 karakter.');
            }
            if ($users->findOne(['email' => $email, '_id' => ['$ne' => $userId]]) !== null) {
                profile_selesai('error', 'Email sudah dipakai akun lain.');
            }

            $users->updateOne(['_id' => $userId], ['$set' => [
                'name' => $nama,
                'email' => $email,
                'kota' => $kota,
                'updated_at' => mongo_now(),
            ]]);
            $_SESSION['user_name'] = $nama;
            $_SESSION['user_email'] = $email;
            profile_selesai('success', 'Data diri berhasil diperbarui.');
            break;

        case 'foto':
            $file = $_FILES['foto'] ?? null;
            $error = is_array($file) && is_int($file['error'] ?? null) ? $file['error'] : UPLOAD_ERR_NO_FILE;

            if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || ($error === UPLOAD_ERR_OK && $file['size'] > PROFILE_FOTO_MAKS)) {
                profile_selesai('error', 'Ukuran foto maksimal 2 MB.');
            }
            if ($error !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
                error_log('Profile foto: upload gagal, kode error ' . $error);
                profile_selesai('error', 'Pilih file gambar terlebih dahulu atau upload gagal.');
            }

            // Jenis file ditentukan dari isinya, bukan dari nama yang dikirim
            $info = @getimagesize($file['tmp_name']);
            $ext = is_array($info) ? (PROFILE_FOTO_MIME[$info['mime'] ?? ''] ?? null) : null;
            if ($ext === null) {
                profile_selesai('error', 'Format foto harus JPG, PNG, atau WEBP.');
            }

            $dir = dirname(__DIR__) . '/assets/uploads/avatars';
            if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                profile_selesai('error', 'Folder penyimpanan foto tidak bisa dibuat.');
            }
            $nama = (string) $userId . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
            $targetPath = "{$dir}/{$nama}";
            if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
                profile_selesai('error', 'Foto gagal disimpan ke folder server.');
            }

            $oldFoto = isset($user['foto']) ? (string) $user['foto'] : null;
             try {
                $users->updateOne(
                    ['_id' => $userId],
                    ['$set' => ['foto' => $nama, 'updated_at' => mongo_now()]]
                );
            } catch (\Throwable $e) {
                // Database gagal: buang file baru, foto lama tidak disentuh
                profile_hapus_file_foto($nama);
                throw $e;
            }

            // Perbarui session & hapus foto lama hanya setelah DB berhasil diperbarui
            $_SESSION['user_foto'] = $nama;
            if ($oldFoto !== null && $oldFoto !== '' && basename($oldFoto) !== $nama) {
                profile_hapus_file_foto($oldFoto);
            }

            $avatarUrl = app_url('assets/uploads/avatars/' . $nama) . '?v=' . filemtime($targetPath);
            profile_selesai('success', 'Foto profil berhasil diperbarui.', ['avatar_url' => $avatarUrl]);
            break;

        case 'password':
            $lama = profile_input('password_lama');
            $baru = profile_input('password_baru');

            if (!password_verify($lama, (string) ($user['password_hash'] ?? ''))) {
                profile_selesai('error', 'Password lama salah.');
            }
            if (mb_strlen($baru, 'UTF-8') < 8) {
                profile_selesai('error', 'Password baru minimal 8 karakter.');
            }
            if ($baru !== profile_input('password_konfirmasi')) {
                profile_selesai('error', 'Konfirmasi password tidak sama dengan password baru.');
            }

            $users->updateOne(['_id' => $userId], ['$set' => [
                'password_hash' => password_hash($baru, PASSWORD_DEFAULT),
                'password_updated_at' => mongo_now(),
                'updated_at' => mongo_now(),
            ]]);
            session_regenerate_id(true);
            profile_selesai('success', 'Password berhasil diubah.');
            break;

        case 'hapus_akun':
            if (!password_verify(profile_input('password'), (string) ($user['password_hash'] ?? ''))) {
                profile_selesai('error', 'Password salah, akun tidak dihapus.');
            }

            // Data pribadi dihapus permanen, akun terakhir agar bisa diulang jika gagal di tengah
            foreach (PROFILE_COLLECTION as $collection) {
                mongo_collection($collection)->deleteMany(['userId' => $userId]);
            }
            profile_hapus_file_foto($user['foto'] ?? null);
            $users->deleteOne(['_id' => $userId]);

            $_SESSION = [];
            session_regenerate_id(true);
            set_flash('success', 'Akun dan seluruh datanya sudah dihapus.');
            redirect_to('pages/login.php');
            break;

        default:
            profile_selesai('error', 'Aksi tidak dikenali.');
    }
} catch (\Throwable $e) {
    error_log('Profile: ' . $e->getMessage());
    profile_selesai('error', 'Terjadi kendala. Pastikan layanan MongoDB aktif.');
}
