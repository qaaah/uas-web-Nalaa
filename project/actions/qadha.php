<?php
/**
 * Backend Handler Qadha Tracker
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/services/qadha.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('pages/qadha.php');
}

$action = (string) ($_POST['action'] ?? '');
$kembali = in_array($action, ['tambah_utang', 'hapus_utang'], true) ? 'pages/qadha.php?tab=utang' : 'pages/qadha.php';

if (!verify_csrf_token()) {
    set_flash('error', 'Token keamanan tidak valid. Silakan coba lagi.');
    redirect_to($kembali);
}

$userId = current_user_object_id();
$today = aladhan_jakarta_now()->format('Y-m-d');
$sumber = (string) ($_POST['sumber'] ?? '');
$date = cycle_parse($_POST['tanggal'] ?? null);
$id = mongo_object_id((string) ($_POST['id'] ?? '') ?: '-');

try {
    if ($action === 'catat') {
        $logs = qadha_logs($userId);
        $ringkas = qadha_summary(qadha_debts($userId), $logs);
        $error = null;

        if (!in_array($sumber, QADHA_SUMBER, true)) {
            $error = 'Pilih sumber utang.';
        } elseif ($date === null || $date->format('Y-m-d') > $today) {
            $error = 'Tanggal qadha harus hari ini atau sebelumnya.';
        } elseif ($ringkas['per'][$sumber]['sisa'] < 1) {
            $error = "Tidak ada sisa utang dari {$sumber}.";
        } elseif (in_array($date->format('Y-m-d'), array_column($logs, 'tanggal'), true)) {
            $error = 'Tanggal itu sudah dicatat.';
        } elseif (cycle_find(cycle_all($userId), $date->format('Y-m-d')) !== null) {
            $error = 'Tanggal itu tercatat sebagai hari haid.';
        } else {
            $error = qadha_larangan($date);
        }

        if ($error === null) {
            qadha_ensure_migrated($userId);
            mongo_collection('qadha')->insertOne([
                'userId' => $userId,
                'doc_type' => 'log',
                'sumber' => $sumber,
                'tanggal' => $date->format('Y-m-d'),
                'jumlah_hari' => 1,
                'deleted_at' => null,
                'created_at' => mongo_now(),
                'updated_at' => mongo_now(),
            ]);
        }
        set_flash($error === null ? 'success' : 'error', $error ?? 'Puasa qadha berhasil dicatat.');
    } elseif ($action === 'batal') {
        qadha_ensure_migrated($userId);
        $hasil = $id ? mongo_collection('qadha')->updateOne(
            ['_id' => $id, 'userId' => $userId, 'doc_type' => 'log', 'deleted_at' => null],
            ['$set' => ['deleted_at' => mongo_now()]]
        ) : null;
        $ok = $hasil !== null && $hasil->getModifiedCount() === 1;
        set_flash($ok ? 'success' : 'error', $ok ? 'Catatan qadha dibatalkan.' : 'Catatan tidak ditemukan.');
    } elseif ($action === 'tambah_utang') {
        $jumlah = (int) ($_POST['jumlah'] ?? 0);

        if (!in_array($sumber, QADHA_SUMBER, true) || $jumlah < 1 || $jumlah > 60) {
            set_flash('error', 'Pilih sumber dan isi jumlah 1 sampai 60 hari.');
        } elseif ($date === null || $date->format('Y-m-d') > $today) {
            set_flash('error', 'Tanggal catatan harus hari ini atau sebelumnya.');
        } else {
            qadha_ensure_migrated($userId);
            mongo_collection('qadha')->insertOne([
                'userId' => $userId,
                'doc_type' => 'debt',
                'sumber' => $sumber,
                'jumlah_hari' => $jumlah,
                'tanggal_acuan' => $date->format('Y-m-d'),
                'sumber_pencatatan' => 'manual',
                'deleted_at' => null,
                'created_at' => mongo_now(),
                'updated_at' => mongo_now(),
            ]);
            set_flash('success', 'Utang puasa berhasil ditambahkan.');
        }
    } elseif ($action === 'hapus_utang') {
        // Hanya utang manual; utang otomatis mengikuti catatan di Menstrual Cycle
        qadha_ensure_migrated($userId);
        $hasil = $id ? mongo_collection('qadha')->updateOne(
            ['_id' => $id, 'userId' => $userId, 'doc_type' => 'debt', 'sumber_pencatatan' => 'manual', 'deleted_at' => null],
            ['$set' => ['deleted_at' => mongo_now()]]
        ) : null;
        $ok = $hasil !== null && $hasil->getModifiedCount() === 1;
        set_flash($ok ? 'success' : 'error', $ok ? 'Utang dihapus.' : 'Utang tidak ditemukan.');
    } else {
        set_flash('error', 'Aksi tidak dikenali.');
    }
} catch (\Throwable $e) {
    error_log('Qadha: ' . $e->getMessage());
    set_flash('error', 'Terjadi kendala saat menyimpan. Pastikan layanan MongoDB aktif.');
}

redirect_to($kembali);
