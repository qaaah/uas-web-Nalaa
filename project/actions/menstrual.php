<?php
/**
 * Backend Handler Menstrual Cycle (catatan haid & wellness log)
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/services/cycle.php';
require_once dirname(__DIR__) . '/services/ibadah.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('pages/menstrual.php');
}

$today = aladhan_jakarta_now()->format('Y-m-d');
$date = cycle_parse($_POST['tanggal'] ?? null);
$tanggal = $date ? $date->format('Y-m-d') : $today;
$kembali = 'pages/menstrual.php?tanggal=' . $tanggal;

if (!verify_csrf_token()) {
    set_flash('error', 'Token keamanan tidak valid. Silakan coba lagi.');
    redirect_to($kembali);
}

$userId = current_user_object_id();
$action = (string) ($_POST['action'] ?? '');

/** Validasi lalu simpan catatan haid. Mengembalikan pesan error, atau null jika berhasil. */
function simpan_haid(\MongoDB\BSON\ObjectId $userId, ?array $lama, string $mulai, ?string $selesai): ?string
{
    $today = aladhan_jakarta_now()->format('Y-m-d');
    $data = ['tanggal_mulai' => $mulai, 'tanggal_selesai' => $selesai, 'haid_berlangsung' => $selesai === null];
    $akhir = cycle_end($data);

    if ($mulai > $today || ($selesai !== null && $selesai > $today)) {
        return 'Tanggal haid tidak boleh di masa depan.';
    }
    if ($selesai !== null && $selesai < $mulai) {
        return 'Tanggal selesai tidak boleh sebelum tanggal mulai.';
    }
    if (cycle_diff($mulai, $selesai ?? $today) + 1 > CYCLE_MAKS_HAID) {
        return 'Lama haid maksimal ' . CYCLE_MAKS_HAID . ' hari. Isi tanggal selesainya.';
    }
    foreach (cycle_all($userId) as $c) {
        if ($lama !== null && (string) $c['_id'] === (string) $lama['_id']) {
            continue;
        }
        if ($mulai <= cycle_end($c) && $akhir >= $c['tanggal_mulai']) {
            return 'Tanggal bertabrakan dengan catatan haid lain.';
        }
        if ($selesai === null && !empty($c['haid_berlangsung'])) {
            return 'Masih ada haid lain yang berlangsung. Selesaikan dulu.';
        }
    }

    cycle_ensure_migrated($userId);
    $col = mongo_collection('menstrual');
    $data['updated_at'] = mongo_now();

    if ($lama === null) {
        $col->insertOne($data + ['userId' => $userId, 'doc_type' => 'cycle', 'deleted_at' => null, 'created_at' => mongo_now()]);
    } else {
        $col->updateOne(['_id' => $lama['_id'], 'userId' => $userId, 'doc_type' => 'cycle'], ['$set' => $data]);
    }

    return null;
}

try {
    if ($action === 'simpan_haid' || $action === 'hapus_haid') {
        $id = (string) ($_POST['id'] ?? '');
        $lama = null;
        foreach (cycle_all($userId) as $c) {
            if ((string) $c['_id'] === $id) {
                $lama = $c;
            }
        }

        if ($id !== '' && $lama === null) {
            set_flash('error', 'Catatan haid tidak ditemukan.');
            redirect_to($kembali);
        }

        if ($action === 'hapus_haid') {
            if ($lama !== null) {
                mongo_collection('menstrual')->updateOne(
                    ['_id' => $lama['_id'], 'userId' => $userId, 'doc_type' => 'cycle'],
                    ['$set' => ['deleted_at' => mongo_now()]]
                );
                $error = null;
                $pesan = 'Catatan haid berhasil dihapus.';
            } else {
                $error = 'Catatan haid tidak ditemukan.';
            }
        } else {
            $mulai = cycle_parse($_POST['tanggal_mulai'] ?? null);
            $selesai = cycle_parse($_POST['tanggal_selesai'] ?? null);
            $berlangsung = !empty($_POST['haid_berlangsung']);

            if ($mulai === null || (!$berlangsung && $selesai === null)) {
                $error = 'Isi tanggal mulai dan selesai, atau centang "Haid masih berlangsung".';
            } else {
                $error = simpan_haid($userId, $lama, $mulai->format('Y-m-d'), $berlangsung ? null : $selesai->format('Y-m-d'));
                $kembali = 'pages/menstrual.php?tanggal=' . $mulai->format('Y-m-d');
                $pesan = 'Catatan haid berhasil disimpan.';
            }
        }

        if ($error !== null) {
            set_flash('error', $error);
        } else {
            cycle_sync_qadha($userId, true);
            ibadah_hitung_ulang($userId);
            set_flash('success', $pesan);
        }
    } elseif ($action === 'wellness') {
        if ($date === null || $tanggal > $today) {
            set_flash('error', 'Catatan hanya bisa diisi untuk hari ini atau sebelumnya.');
            redirect_to($kembali);
        }

        $mood = (string) ($_POST['suasana_hati'] ?? '');
        $gejala = is_array($_POST['gejala'] ?? null) ? $_POST['gejala'] : [];

        cycle_ensure_migrated($userId);
        mongo_collection('menstrual')->updateOne(
            ['userId' => $userId, 'doc_type' => 'wellness', 'tanggal' => $tanggal],
            [
                '$set' => [
                    'suasana_hati' => in_array($mood, CYCLE_MOOD, true) ? $mood : '',
                    'gejala' => array_values(array_intersect(CYCLE_GEJALA, $gejala)),
                    'tidur_menit' => max(0, min(1440, (int) ($_POST['tidur_menit'] ?? 0))),
                    'air_gelas' => max(0, min(30, (int) ($_POST['air_gelas'] ?? 0))),
                    'catatan' => mb_substr(trim((string) ($_POST['catatan'] ?? '')), 0, 500, 'UTF-8'),
                    'updated_at' => mongo_now(),
                ],
                '$setOnInsert' => ['created_at' => mongo_now()],
            ],
            ['upsert' => true]
        );
        set_flash('success', 'Catatan harian berhasil disimpan.');
    } else {
        set_flash('error', 'Aksi tidak dikenali.');
    }
} catch (\Throwable $e) {
    error_log('Menstrual: ' . $e->getMessage());
    set_flash('error', 'Terjadi kendala saat menyimpan. Pastikan layanan MongoDB aktif.');
}

redirect_to($kembali);
