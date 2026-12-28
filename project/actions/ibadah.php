<?php
/**
 * Backend Handler Ibadah Tracker (checklist harian & CRUD target)
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/services/ibadah.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('pages/ibadah.php');
}

$date = ibadah_tanggal($_POST['tanggal'] ?? null);
$kembali = 'pages/ibadah.php?tanggal=' . $date->format('Y-m-d');

if (!verify_csrf_token()) {
    set_flash('error', 'Token keamanan tidak valid. Silakan coba lagi.');
    redirect_to($kembali);
}

$userId = current_user_object_id();
$action = (string) ($_POST['action'] ?? '');

try {
    if ($action === 'toggle') {
        $kunci = (string) ($_POST['item'] ?? '');
        $nilai = ($_POST['nilai'] ?? '') === '1';
        $valid = ['puasa'];
        foreach (IBADAH_GRUP as $g) {
            $valid = array_merge($valid, array_keys($g['item']));
        }

        if (!in_array($kunci, $valid, true)) {
            set_flash('error', 'Item ibadah tidak dikenali.');
        } elseif ($kunci === 'tilawah') {
            $target = ibadah_target_tilawah(ibadah_daftar_target($userId));
            ibadah_simpan($userId, $date, ['tilawah' => $nilai ? $target : 0]);
        } else {
            ibadah_simpan($userId, $date, ["selesai.{$kunci}" => $nilai]);
        }
    } elseif ($action === 'tilawah') {
        $delta = (int) ($_POST['delta'] ?? 0) > 0 ? 1 : -1;
        $tanggal = $date->format('Y-m-d');
        $lama = (int) (ibadah_logs($userId, $tanggal, $tanggal)[$tanggal]['tilawah'] ?? 0);
        ibadah_simpan($userId, $date, ['tilawah' => min(604, max(0, $lama + $delta))]);
    } elseif ($action === 'simpan_target') {
        $id = (string) ($_POST['id'] ?? '');
        $nama = trim((string) ($_POST['nama_target'] ?? ''));
        $sumber = (string) ($_POST['sumber'] ?? '');
        $periode = ($_POST['periode'] ?? '') === 'mingguan' ? 'mingguan' : 'harian';
        $jumlah = (int) ($_POST['jumlah'] ?? 0);
        $maks = IBADAH_SUMBER[$sumber][$periode === 'harian' ? 2 : 3] ?? 0;

        if ($nama === '' || mb_strlen($nama, 'UTF-8') > 60) {
            set_flash('error', 'Nama target wajib diisi, maksimal 60 karakter.');
        } elseif ($maks === 0) {
            set_flash('error', 'Jenis ibadah tidak dikenali.');
        } elseif ($jumlah < 1 || $jumlah > $maks) {
            set_flash('error', "Jumlah untuk pilihan ini harus antara 1 dan {$maks}.");
        } else {
            $col = mongo_collection('ibadah_targets');
            $data = ['nama_target' => $nama, 'sumber' => $sumber, 'jumlah' => $jumlah, 'periode' => $periode, 'updated_at' => mongo_now()];

            if ($id === '') {
                $col->insertOne($data + ['userId' => $userId, 'deleted_at' => null, 'created_at' => mongo_now()]);
                set_flash('success', 'Target berhasil ditambahkan.');
            } else {
                $oid = mongo_object_id($id);
                $hasil = $oid ? $col->updateOne(['_id' => $oid, 'userId' => $userId, 'deleted_at' => null], ['$set' => $data]) : null;
                $ok = $hasil !== null && $hasil->getMatchedCount() === 1;
                set_flash($ok ? 'success' : 'error', $ok ? 'Target berhasil diperbarui.' : 'Target tidak ditemukan.');
            }
            // Target tilawah bisa berubah, jadi hitung ulang persen hari ini
            ibadah_simpan($userId, aladhan_jakarta_now(), []);
        }
    } elseif ($action === 'hapus_target') {
        $oid = mongo_object_id((string) ($_POST['id'] ?? '') ?: '-');
        $hasil = $oid ? mongo_collection('ibadah_targets')->updateOne(
            ['_id' => $oid, 'userId' => $userId, 'deleted_at' => null],
            ['$set' => ['deleted_at' => mongo_now()]]
        ) : null;
        $ok = $hasil !== null && $hasil->getModifiedCount() === 1;
        if ($ok) {
            ibadah_simpan($userId, aladhan_jakarta_now(), []);
        }
        set_flash($ok ? 'success' : 'error', $ok ? 'Target berhasil dihapus.' : 'Target tidak ditemukan.');
    } else {
        set_flash('error', 'Aksi tidak dikenali.');
    }
} catch (\Throwable $e) {
    error_log('Ibadah: ' . $e->getMessage());
    set_flash('error', 'Terjadi kendala saat menyimpan. Pastikan layanan MongoDB aktif.');
}

redirect_to($kembali);
