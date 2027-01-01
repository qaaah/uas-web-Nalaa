<?php
/**
 * Service Qadha Tracker: utang puasa, catatan qadha, dan rekomendasi hari.
 *
 * Collection:
 * - qadha_debts    : { userId, sumber, jumlah_hari, tanggal_acuan, sumber_pencatatan, deleted_at }
 * - qadha_logs     : { userId, sumber, tanggal, jumlah_hari, deleted_at }
 * Utang dari haid saat Ramadan diisi otomatis oleh cycle_sync_qadha().
 */
require_once dirname(__DIR__) . '/config/mongodb.php';
require_once __DIR__ . '/aladhan.php';
require_once __DIR__ . '/cycle.php';

const QADHA_SUMBER = ['Haid', 'Sakit', 'Musafir'];

/**
 * Migrasi aman satu kali dari `qadha_debts` dan `qadha_logs` ke collection `qadha`.
 * Tidak menimpa data baru jika user sudah memiliki dokumen di `qadha`.
 */
function qadha_ensure_migrated(\MongoDB\BSON\ObjectId $userId): void
{
    static $done = [];
    $key = (string) $userId;
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;

    $usersCol = mongo_collection('users');
    if ($usersCol->countDocuments(['_id' => $userId, 'migrated_modules.qadha' => true], ['limit' => 1]) > 0) {
        return;
    }

    $col = mongo_collection('qadha');
    foreach (mongo_collection('qadha_debts')->find(['userId' => $userId], CYCLE_ARRAY_MAP) as $doc) {
        $id = $doc['_id'];
        unset($doc['_id']);
        $doc['doc_type'] = 'debt';
        $col->updateOne(['_id' => $id], ['$setOnInsert' => $doc], ['upsert' => true]);
    }

    foreach (mongo_collection('qadha_logs')->find(['userId' => $userId], CYCLE_ARRAY_MAP) as $doc) {
        $id = $doc['_id'];
        unset($doc['_id']);
        $doc['doc_type'] = 'log';
        $col->updateOne(['_id' => $id], ['$setOnInsert' => $doc], ['upsert' => true]);
    }

    $usersCol->updateOne(['_id' => $userId], ['$set' => ['migrated_modules.qadha' => true]]);
}

function qadha_debts(\MongoDB\BSON\ObjectId $userId, bool $fresh = false): array
{
    static $cache = [];
    $key = (string) $userId;
    if (!$fresh && array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    qadha_ensure_migrated($userId);
    $cache[$key] = mongo_collection('qadha')->find(
        ['userId' => $userId, 'doc_type' => 'debt', 'deleted_at' => null],
        ['sort' => ['tanggal_acuan' => -1]] + CYCLE_ARRAY_MAP
    )->toArray();

    return $cache[$key];
}

/** Catatan qadha, terbaru lebih dulu */
function qadha_logs(\MongoDB\BSON\ObjectId $userId, bool $fresh = false): array
{
    static $cache = [];
    $key = (string) $userId;
    if (!$fresh && array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    qadha_ensure_migrated($userId);
    $cache[$key] = mongo_collection('qadha')->find(
        ['userId' => $userId, 'doc_type' => 'log', 'deleted_at' => null],
        ['sort' => ['tanggal' => -1]] + CYCLE_ARRAY_MAP
    )->toArray();

    return $cache[$key];
}

/** Total utang, yang sudah dibayar, dan sisanya, per sumber maupun keseluruhan */
function qadha_summary(array $debts, array $logs): array
{
    $per = [];
    foreach (QADHA_SUMBER as $s) {
        $per[$s] = ['utang' => 0, 'bayar' => 0];
    }
    foreach ($debts as $d) {
        if (isset($per[$d['sumber']])) {
            $per[$d['sumber']]['utang'] += (int) $d['jumlah_hari'];
        }
    }
    foreach ($logs as $l) {
        if (isset($per[$l['sumber']])) {
            $per[$l['sumber']]['bayar'] += (int) $l['jumlah_hari'];
        }
    }

    $total = 0;
    $bayar = 0;
    foreach ($per as &$p) {
        $p['bayar'] = min($p['bayar'], $p['utang']);
        $p['sisa'] = $p['utang'] - $p['bayar'];
        $total += $p['utang'];
        $bayar += $p['bayar'];
    }
    unset($p);

    return [
        'per' => $per,
        'total' => $total,
        'bayar' => $bayar,
        'sisa' => $total - $bayar,
        'persen' => $total > 0 ? (int) round($bayar / $total * 100) : 0,
    ];
}

/** Sisa utang untuk badge sidebar. Mengembalikan 0 jika database bermasalah. */
function qadha_sisa(\MongoDB\BSON\ObjectId $userId): int
{
    try {
        return qadha_summary(qadha_debts($userId), qadha_logs($userId))['sisa'];
    } catch (\Throwable $e) {
        error_log('Qadha badge: ' . $e->getMessage());

        return 0;
    }
}

/** Alasan suatu tanggal tidak boleh dipakai qadha, atau null jika boleh */
function qadha_larangan(DateTimeImmutable $date): ?string
{
    $h = aladhan_get_date_hijri($date);
    if ($h === null) {
        return null;
    }

    if ($h['hijri_month'] === 9) {
        return 'Tanggal itu masih bulan Ramadan.';
    }
    if ($h['hijri_month'] === 10 && $h['hijri_day'] === 1) {
        return 'Tanggal itu Idul Fitri, tidak boleh berpuasa.';
    }
    if ($h['hijri_month'] === 12 && $h['hijri_day'] >= 10 && $h['hijri_day'] <= 13) {
        return 'Tanggal itu Idul Adha atau hari Tasyriq, tidak boleh berpuasa.';
    }

    return null;
}

/** Tiga hari terdekat yang cocok untuk qadha, di luar haid (termasuk perkiraannya) */
function qadha_rekomendasi(array $cycles, array $siklus, array $logs): array
{
    $today = aladhan_jakarta_now();
    $terpakai = array_column($logs, 'tanggal');
    $hasil = [];

    $haidDari = $siklus['berikutnya'];
    $haidSampai = $haidDari
        ? cycle_date($haidDari)->modify('+' . (($siklus['rata_haid'] ?? 7) - 1) . ' days')->format('Y-m-d')
        : null;

    for ($i = 1; $i <= 35 && count($hasil) < 3; $i++) {
        $d = $today->modify("+{$i} days");
        $ymd = $d->format('Y-m-d');
        $hari = (int) $d->format('N');
        $h = aladhan_get_date_hijri($d);
        $ayyamul = $h !== null && in_array($h['hijri_day'], [13, 14, 15], true);

        if (!$ayyamul && !in_array($hari, [1, 4, 6], true)) {
            continue;
        }
        if (in_array($ymd, $terpakai, true) || qadha_larangan($d) !== null || cycle_find($cycles, $ymd) !== null) {
            continue;
        }
        if ($haidDari && $ymd >= $haidDari && $ymd <= $haidSampai) {
            continue;
        }

        $judul = $ayyamul ? 'Ayyamul Bidh' : [1 => 'Puasa Senin', 4 => 'Puasa Kamis', 6 => 'Jadwal mingguan'][$hari];
        $tag = $i === 1 ? 'Besok' : ($ayyamul ? 'Penting' : ($hari === 6 ? 'Terjadwal' : 'Sunnah'));

        $hasil[] = ['date' => $d, 'judul' => $judul, 'tag' => $tag, 'hijri' => $h['hijri_label'] ?? ''];
    }

    return $hasil;
}

/** Tanggal lunas jika membayar 1 hari setiap Sabtu */
function qadha_perkiraan_lunas(int $sisa): ?DateTimeImmutable
{
    if ($sisa <= 0) {
        return null;
    }

    $today = aladhan_jakarta_now();
    $sabtu = $today->modify('+' . ((6 - (int) $today->format('N') + 7) % 7 ?: 7) . ' days');

    return $sabtu->modify('+' . ($sisa - 1) . ' weeks');
}
