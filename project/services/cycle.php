<?php
/**
 * Service Menstrual Cycle: catatan haid, estimasi siklus, dan utang qadha Ramadan.
 *
 * Collection:
 * - menstrual_cycles        : { userId, tanggal_mulai, tanggal_selesai, haid_berlangsung, deleted_at }
 * - menstrual_wellness_logs : { userId, tanggal, suasana_hati, gejala, tidur_menit, air_gelas, catatan }
 * - qadha_debts             : diisi otomatis untuk hari haid di bulan Ramadan
 */
require_once dirname(__DIR__) . '/config/mongodb.php';
require_once __DIR__ . '/aladhan.php';

const CYCLE_MAKS_HAID = 15;      // hari
const CYCLE_MIN_CATATAN = 3;     // jumlah haid tercatat sebelum estimasi ditampilkan
const CYCLE_MOOD = ['Tenang', 'Senang', 'Lelah', 'Sensitif'];
const CYCLE_GEJALA = ['Kram', 'Sakit kepala', 'Kembung', 'Pegal'];
const CYCLE_ARRAY_MAP = ['typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array']];

function cycle_date(string $ymd): DateTimeImmutable
{
    return new DateTimeImmutable($ymd, new DateTimeZone(NALAA_TIMEZONE));
}

/** Mengembalikan null jika format tanggal tidak valid */
function cycle_parse($input): ?DateTimeImmutable
{
    if (!is_string($input)) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $input, new DateTimeZone(NALAA_TIMEZONE));

    return ($date && $date->format('Y-m-d') === $input && $date->format('Y') >= '2000') ? $date : null;
}

/** Selisih hari dari $a ke $b */
function cycle_diff(string $a, string $b): int
{
    return (int) cycle_date($a)->diff(cycle_date($b))->format('%r%a');
}

/** Hari terakhir haid. Haid yang masih berlangsung dihitung sampai hari ini (maks. 15 hari). */
function cycle_end(array $c): string
{
    if (empty($c['haid_berlangsung'])) {
        return $c['tanggal_selesai'] ?? $c['tanggal_mulai'];
    }

    $batas = cycle_date($c['tanggal_mulai'])->modify('+' . (CYCLE_MAKS_HAID - 1) . ' days');

    return min(aladhan_jakarta_now(), $batas)->format('Y-m-d');
}

/**
 * Migrasi aman satu kali dari `menstrual_cycles` dan `menstrual_wellness_logs` ke `menstrual`.
 * Tidak menimpa data baru jika user sudah memiliki dokumen di `menstrual`.
 */
function cycle_ensure_migrated(\MongoDB\BSON\ObjectId $userId): void
{
    static $done = [];
    $key = (string) $userId;
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;

    $usersCol = mongo_collection('users');
    if ($usersCol->countDocuments(['_id' => $userId, 'migrated_modules.menstrual' => true], ['limit' => 1]) > 0) {
        return;
    }

    $col = mongo_collection('menstrual');
    foreach (mongo_collection('menstrual_cycles')->find(['userId' => $userId], CYCLE_ARRAY_MAP) as $doc) {
        $id = $doc['_id'];
        unset($doc['_id']);
        $doc['doc_type'] = 'cycle';
        $col->updateOne(['_id' => $id], ['$setOnInsert' => $doc], ['upsert' => true]);
    }

    foreach (mongo_collection('menstrual_wellness_logs')->find(['userId' => $userId], CYCLE_ARRAY_MAP) as $doc) {
        $id = $doc['_id'];
        unset($doc['_id']);
        $doc['doc_type'] = 'wellness';
        $col->updateOne(['_id' => $id], ['$setOnInsert' => $doc], ['upsert' => true]);
    }

    $usersCol->updateOne(['_id' => $userId], ['$set' => ['migrated_modules.menstrual' => true]]);
}

/** Semua catatan haid milik pengguna, urut dari yang paling lama (di-cache per request) */
function cycle_all(\MongoDB\BSON\ObjectId $userId, bool $fresh = false): array
{
    static $cache = [];
    $key = (string) $userId;
    if (!$fresh && array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    cycle_ensure_migrated($userId);
    $cache[$key] = mongo_collection('menstrual')->find(
        ['userId' => $userId, 'doc_type' => 'cycle', 'deleted_at' => null],
        ['sort' => ['tanggal_mulai' => 1]] + CYCLE_ARRAY_MAP
    )->toArray();

    return $cache[$key];
}

/** Catatan haid yang mencakup tanggal tertentu */
function cycle_find(array $cycles, string $ymd): ?array
{
    foreach ($cycles as $c) {
        if ($ymd >= $c['tanggal_mulai'] && $ymd <= cycle_end($c)) {
            return $c;
        }
    }

    return null;
}

/** Dipakai Ibadah Tracker untuk menjeda shalat & puasa */
function cycle_is_haid(\MongoDB\BSON\ObjectId $userId, DateTimeImmutable $date): bool
{
    return cycle_find(cycle_all($userId), $date->format('Y-m-d')) !== null;
}

/** Status, rata-rata, estimasi, dan riwayat (terbaru lebih dulu) */
function cycle_summary(array $cycles): array
{
    $today = aladhan_jakarta_now()->format('Y-m-d');
    $riwayat = [];
    $panjangList = [];
    $haidList = [];

    foreach ($cycles as $i => $c) {
        $next = $cycles[$i + 1] ?? null;
        $panjang = $next ? cycle_diff($c['tanggal_mulai'], $next['tanggal_mulai']) : null;
        $haid = cycle_diff($c['tanggal_mulai'], cycle_end($c)) + 1;

        // Jarak di atas 90 hari dianggap ada siklus yang tidak tercatat
        if ($panjang !== null && $panjang <= 90) {
            $panjangList[] = $panjang;
        }
        if (empty($c['haid_berlangsung'])) {
            $haidList[] = $haid;
        }

        $riwayat[] = ['data' => $c, 'panjang' => $panjang, 'haid' => $haid, 'akhir' => $next ? cycle_date($next['tanggal_mulai'])->modify('-1 day')->format('Y-m-d') : null];
    }

    $terakhir = $cycles ? $cycles[count($cycles) - 1] : null;
    $empat = array_slice($panjangList, -4);
    $rataSiklus = $empat ? (int) round(array_sum($empat) / count($empat)) : null;
    $berikutnya = null;

    if ($terakhir && $rataSiklus && count($cycles) >= CYCLE_MIN_CATATAN) {
        $berikutnya = cycle_date($terakhir['tanggal_mulai'])->modify("+{$rataSiklus} days")->format('Y-m-d');
    }

    $keteraturan = 'Belum cukup data';
    if (count($empat) >= 2) {
        $keteraturan = max($empat) - min($empat) <= 4 ? 'Teratur' : 'Bervariasi';
    }

    return [
        'terakhir' => $terakhir,
        'sedang_haid' => cycle_find($cycles, $today) !== null,
        'hari_ke' => $terakhir ? cycle_diff($terakhir['tanggal_mulai'], $today) + 1 : null,
        'rata_siklus' => $rataSiklus,
        'rata_haid' => $haidList ? (int) round(array_sum($haidList) / count($haidList)) : null,
        'jumlah_data' => count($empat),
        'berikutnya' => $berikutnya,
        'sisa' => $berikutnya ? cycle_diff($today, $berikutnya) : null,
        'keteraturan' => $keteraturan,
        'riwayat' => array_reverse($riwayat),
    ];
}

/** Jumlah hari Ramadan dalam satu catatan haid, beserta tahun Hijriahnya */
function cycle_ramadan(array $c): array
{
    $jumlah = 0;
    $tahun = null;

    for ($d = cycle_date($c['tanggal_mulai']); $d->format('Y-m-d') <= cycle_end($c); $d = $d->modify('+1 day')) {
        $h = aladhan_get_date_hijri($d);
        if ($h !== null && $h['hijri_month'] === 9) {
            $jumlah++;
            $tahun = $h['hijri_year'];
        }
    }

    return ['jumlah' => $jumlah, 'tahun' => $tahun];
}

/**
 * Menyamakan utang qadha otomatis dengan catatan haid. Aman dipanggil berulang kali.
 * Tanggal yang data Hijriahnya tidak bisa dimuat dibiarkan apa adanya.
 */
function cycle_sync_qadha(\MongoDB\BSON\ObjectId $userId, bool $force = false): void
{
    static $syncedRequest = [];
    $key = (string) $userId;
    if (!$force && isset($syncedRequest[$key])) {
        return;
    }
    $syncedRequest[$key] = true;

    if (session_status() === PHP_SESSION_ACTIVE) {
        $lastSync = (int) ($_SESSION['qadha_synced_at'][$key] ?? 0);
        if (!$force && (time() - $lastSync) < 600) {
            return;
        }
    }

    if (function_exists('qadha_ensure_migrated')) {
        qadha_ensure_migrated($userId);
    }
    $col = mongo_collection('qadha');
    $filter = ['userId' => $userId, 'doc_type' => 'debt', 'sumber_pencatatan' => 'menstrual_ramadhan', 'deleted_at' => null];
    $hariHaid = [];

    foreach (cycle_all($userId, $force) as $c) {
        for ($d = cycle_date($c['tanggal_mulai']); $d->format('Y-m-d') <= cycle_end($c); $d = $d->modify('+1 day')) {
            $hariHaid[$d->format('Y-m-d')] = true;
        }
    }

    $sudahAda = [];
    foreach ($col->find($filter, CYCLE_ARRAY_MAP) as $doc) {
        if (isset($hariHaid[$doc['tanggal_acuan']])) {
            $sudahAda[$doc['tanggal_acuan']] = true;
        } else {
            $col->updateOne(['_id' => $doc['_id']], ['$set' => ['deleted_at' => mongo_now()]]);
        }
    }

    foreach (array_keys($hariHaid) as $ymd) {
        $h = isset($sudahAda[$ymd]) ? null : aladhan_get_date_hijri(cycle_date($ymd));
        if ($h === null || $h['hijri_month'] !== 9) {
            continue;
        }
        $col->insertOne([
            'userId' => $userId,
            'doc_type' => 'debt',
            'sumber' => 'Haid',
            'jumlah_hari' => 1,
            'tanggal_acuan' => $ymd,
            'sumber_pencatatan' => 'menstrual_ramadhan',
            'deleted_at' => null,
            'created_at' => mongo_now(),
            'updated_at' => mongo_now(),
        ]);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['qadha_synced_at'][$key] = time();
    }
}
