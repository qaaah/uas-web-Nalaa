<?php
/**
 * Service Ibadah Tracker: daftar checklist, hitung progres, streak, dan target.
 *
 * Collection:
 * - ibadah_logs    : { userId, tanggal, selesai:{kunci:bool}, tilawah:int, total_aktif, total_selesai, persen }
 * - ibadah_targets : { userId, nama_target, kategori | sumber, jumlah, periode, deleted_at }
 *   kategori = target buatan pengguna (tampil sebagai item checklist)
 *   sumber   = target bawaan (memantau item yang sudah ada di checklist)
 */
require_once dirname(__DIR__) . '/config/mongodb.php';
require_once __DIR__ . '/aladhan.php';
require_once __DIR__ . '/cycle.php';

const IBADAH_GRUP = [
    'wajib'  => ['label' => 'Shalat wajib', 'item' => ['subuh' => 'Subuh', 'dzuhur' => 'Dzuhur', 'ashar' => 'Ashar', 'maghrib' => 'Maghrib', 'isya' => 'Isya']],
    'tilawah' => ['label' => 'Tilawah', 'item' => ['tilawah' => "Tilawah Al-Qur'an"]],
    'dzikir' => ['label' => 'Dzikir', 'item' => ['dzikir_pagi' => 'Dzikir pagi', 'dzikir_petang' => 'Dzikir petang']],
    'sunnah' => ['label' => 'Shalat sunnah', 'item' => ['dhuha' => 'Shalat Dhuha', 'rawatib' => 'Rawatib', 'witir' => 'Witir']],
];

/** Pilihan "Jenis ibadah" saat menambah target */
const IBADAH_KATEGORI = [
    'wajib'   => 'Shalat wajib',
    'sunnah'  => 'Shalat sunnah',
    'tilawah' => 'Tilawah',
    'dzikir'  => 'Dzikir',
    'puasa'   => 'Puasa sunnah',
    'lainnya' => 'Lainnya',
];

/** Sumber data yang bisa dijadikan target: label, satuan, batas harian, batas mingguan */
const IBADAH_SUMBER = [
    'tilawah' => ['Tilawah Al-Qur\'an', 'halaman', 604, 4228],
    'dzikir'  => ['Dzikir pagi & petang', 'sesi', 2, 14],
    'dhuha'   => ['Shalat Dhuha', 'hari', 1, 7],
    'rawatib' => ['Shalat Rawatib', 'hari', 1, 7],
    'witir'   => ['Shalat Witir', 'hari', 1, 7],
    'puasa'   => ['Puasa sunnah', 'hari', 1, 7],
];

const IBADAH_TILAWAH_DEFAULT = 5;
const IBADAH_AMBANG_STREAK = 50; // minimal persen agar satu hari dihitung
const IBADAH_ARRAY_MAP = ['typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array']];

/** Tanggal valid dan tidak di masa depan; selain itu dikembalikan ke hari ini */
function ibadah_tanggal($input): DateTimeImmutable
{
    $today = aladhan_jakarta_now();
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', is_string($input) ? $input : '', new DateTimeZone(NALAA_TIMEZONE));

    if (!$date || $date->format('Y-m-d') !== $input || $date > $today || $date->format('Y') < '2000') {
        return $today;
    }

    return $date;
}

/** Info Hijriah & puasa sunnah. Jika API gagal, hanya Senin/Kamis yang dikenali. */
function ibadah_info_hari(DateTimeImmutable $date): array
{
    $hijri = aladhan_get_date_hijri($date);

    if ($hijri !== null) {
        $labels = array_column($hijri['fasting'], 'label');
    } else {
        $labels = [1 => ['Puasa Senin'], 4 => ['Puasa Kamis']][(int) $date->format('N')] ?? [];
    }

    return ['hijri' => $hijri, 'puasa' => implode(' & ', $labels)];
}

/**
 * Migrasi aman satu kali dari `ibadah_targets` dan `ibadah_logs` ke collection `ibadah`.
 * Tidak menimpa data baru jika user sudah memiliki dokumen di `ibadah`.
 */
function ibadah_ensure_migrated(\MongoDB\BSON\ObjectId $userId): void
{
    static $done = [];
    $key = (string) $userId;
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;

    $usersCol = mongo_collection('users');
    if ($usersCol->countDocuments(['_id' => $userId, 'migrated_modules.ibadah' => true], ['limit' => 1]) > 0) {
        return;
    }

    $col = mongo_collection('ibadah');
    foreach (mongo_collection('ibadah_targets')->find(['userId' => $userId], IBADAH_ARRAY_MAP) as $doc) {
        $id = $doc['_id'];
        unset($doc['_id']);
        $doc['doc_type'] = 'target';
        $col->updateOne(
            ['_id' => $id],
            ['$setOnInsert' => $doc],
            ['upsert' => true]
        );
    }

    foreach (mongo_collection('ibadah_logs')->find(['userId' => $userId], IBADAH_ARRAY_MAP) as $doc) {
        $id = $doc['_id'];
        unset($doc['_id']);
        $doc['doc_type'] = 'log';
        $col->updateOne(
            ['_id' => $id],
            ['$setOnInsert' => $doc],
            ['upsert' => true]
        );
    }

    $usersCol->updateOne(['_id' => $userId], ['$set' => ['migrated_modules.ibadah' => true]]);
}

/** Buat 4 target contoh saat pengguna pertama kali membuka tracker */
function ibadah_seed_target(\MongoDB\BSON\ObjectId $userId): void
{
    ibadah_ensure_migrated($userId);
    $col = mongo_collection('ibadah');

    if ($col->countDocuments(['userId' => $userId, 'doc_type' => 'target', 'sumber' => ['$exists' => true]]) > 0) {
        return;
    }

    $awal = [
        ['Tilawah harian', 'tilawah', IBADAH_TILAWAH_DEFAULT, 'harian'],
        ['Dzikir pagi & petang', 'dzikir', 2, 'harian'],
        ['Shalat Dhuha', 'dhuha', 4, 'mingguan'],
        ['Puasa Senin & Kamis', 'puasa', 2, 'mingguan'],
    ];

    foreach ($awal as [$nama, $sumber, $jumlah, $periode]) {
        $col->insertOne([
            'userId' => $userId,
            'doc_type' => 'target',
            'nama_target' => $nama,
            'sumber' => $sumber,
            'jumlah' => $jumlah,
            'periode' => $periode,
            'deleted_at' => null,
            'created_at' => mongo_now(),
            'updated_at' => mongo_now(),
        ]);
    }
}

function ibadah_daftar_target(\MongoDB\BSON\ObjectId $userId): array
{
    ibadah_ensure_migrated($userId);
    return mongo_collection('ibadah')->find(
        ['userId' => $userId, 'doc_type' => 'target', 'deleted_at' => null, '$or' => [
            ['sumber' => ['$exists' => true]],
            ['kategori' => ['$exists' => true]],
        ]],
        ['sort' => ['created_at' => 1, '_id' => 1]] + IBADAH_ARRAY_MAP
    )->toArray();
}

/** Jumlah halaman per hari mengikuti target tilawah harian milik pengguna */
function ibadah_target_tilawah(array $targets): int
{
    foreach ($targets as $t) {
        if (($t['sumber'] ?? '') === 'tilawah' && $t['periode'] === 'harian') {
            return max(1, (int) $t['jumlah']);
        }
    }

    return IBADAH_TILAWAH_DEFAULT;
}

/** Semua target buatan pengguna, termasuk yang sudah dihapus (untuk riwayat) */
function ibadah_item_kustom(\MongoDB\BSON\ObjectId $userId): array
{
    ibadah_ensure_migrated($userId);
    return mongo_collection('ibadah')->find(
        ['userId' => $userId, 'doc_type' => 'target', 'kategori' => ['$exists' => true]],
        ['sort' => ['created_at' => 1, '_id' => 1]] + IBADAH_ARRAY_MAP
    )->toArray();
}

/**
 * Item buatan pengguna yang berlaku pada satu tanggal, dikelompokkan per kategori.
 * Berlaku sejak hari dibuat sampai sehari sebelum dihapus.
 */
function ibadah_item_pada(array $semua, DateTimeImmutable $date): array
{
    $zona = new DateTimeZone(NALAA_TIMEZONE);
    $tgl = static fn ($waktu): string => $waktu->toDateTime()->setTimezone($zona)->format('Y-m-d');
    $hari = $date->format('Y-m-d');
    $hasil = [];

    foreach ($semua as $t) {
        if ($tgl($t['created_at']) > $hari || ($t['deleted_at'] !== null && $tgl($t['deleted_at']) <= $hari)) {
            continue;
        }
        $hasil[$t['kategori']]['t_' . $t['_id']] = $t['nama_target'];
    }

    return $hasil;
}

/** Ambil log dalam rentang tanggal, dikunci per tanggal */
function ibadah_logs(\MongoDB\BSON\ObjectId $userId, string $dari, string $sampai): array
{
    ibadah_ensure_migrated($userId);
    $cursor = mongo_collection('ibadah')->find(
        ['userId' => $userId, 'doc_type' => 'log', 'tanggal' => ['$gte' => $dari, '$lte' => $sampai]],
        IBADAH_ARRAY_MAP
    );

    $hasil = [];
    foreach ($cursor as $doc) {
        $hasil[$doc['tanggal']] = $doc;
    }

    return $hasil;
}

/**
 * Hitung progres satu hari. Saat mode haid, shalat & puasa dijeda (tidak dihitung).
 * $kustom adalah hasil ibadah_item_pada().
 */
function ibadah_hitung(array $log, bool $adaPuasa, int $targetTilawah, bool $modeHaid, array $kustom = []): array
{
    $selesai = $log['selesai'] ?? [];
    $halaman = (int) ($log['tilawah'] ?? 0);
    $grup = [];
    $total = 0;
    $totalSelesai = 0;

    foreach (IBADAH_KATEGORI as $kunciGrup => $label) {
        $item = (IBADAH_GRUP[$kunciGrup]['item'] ?? []) + ($kustom[$kunciGrup] ?? []);
        if (!$item) {
            continue;
        }
        $dijeda = $modeHaid && in_array($kunciGrup, ['wajib', 'sunnah', 'puasa'], true);
        $done = 0;
        foreach (array_keys($item) as $kunci) {
            $done += $kunci === 'tilawah' ? (int) ($halaman >= $targetTilawah) : (int) !empty($selesai[$kunci]);
        }
        $jumlah = $dijeda ? 0 : count($item);
        $done = $dijeda ? 0 : $done;
        $persen = $jumlah > 0 ? (int) round($done / $jumlah * 100) : 0;
        if ($kunciGrup === 'tilawah') {
            // Halaman yang belum mencapai target tetap terlihat sebagai progres
            $sebagian = $halaman < $targetTilawah ? $halaman / $targetTilawah : 0;
            $persen = (int) min(100, round(($done + $sebagian) / $jumlah * 100));
        }
        $grup[$kunciGrup] = ['label' => $label, 'item' => $item, 'selesai' => $done, 'total' => $jumlah, 'persen' => $persen, 'dijeda' => $dijeda];
        $total += $jumlah;
        $totalSelesai += $done;
    }

    // Puasa sunnah dari kalender hanya masuk hitungan pada hari puasa
    if ($adaPuasa && !$modeHaid) {
        $total++;
        $totalSelesai += (int) !empty($selesai['puasa']);

        // Jika ada target puasa buatan sendiri, baris kelompoknya ikut menghitung puasa hari ini
        if (isset($grup['puasa'])) {
            $grup['puasa']['total']++;
            $grup['puasa']['selesai'] += (int) !empty($selesai['puasa']);
            $grup['puasa']['persen'] = (int) round($grup['puasa']['selesai'] / $grup['puasa']['total'] * 100);
        }
    }

    return [
        'grup' => $grup,
        'total' => $total,
        'selesai' => $totalSelesai,
        'persen' => $total > 0 ? (int) round($totalSelesai / $total * 100) : 0,
    ];
}

/** Simpan satu perubahan checklist lalu perbarui ringkasan persen hari itu */
function ibadah_simpan(\MongoDB\BSON\ObjectId $userId, DateTimeImmutable $date, array $perubahan): void
{
    ibadah_ensure_migrated($userId);
    $modeHaid = cycle_is_haid($userId, $date);
    $col = mongo_collection('ibadah');
    $tanggal = $date->format('Y-m-d');
    $filter = ['userId' => $userId, 'doc_type' => 'log', 'tanggal' => $tanggal];

    $col->updateOne(
        $filter,
        ['$set' => $perubahan + ['updated_at' => mongo_now()], '$setOnInsert' => ['created_at' => mongo_now()]],
        ['upsert' => true]
    );

    $log = $col->findOne($filter, IBADAH_ARRAY_MAP);
    $hasil = ibadah_hitung(
        $log,
        ibadah_info_hari($date)['puasa'] !== '',
        ibadah_target_tilawah(ibadah_daftar_target($userId)),
        $modeHaid,
        ibadah_item_pada(ibadah_item_kustom($userId), $date)
    );

    $col->updateOne($filter, ['$set' => [
        'total_aktif' => $hasil['total'],
        'total_selesai' => $hasil['selesai'],
        'persen' => $hasil['persen'],
    ]]);
}

/** Dipanggil setelah catatan haid berubah agar persen harian & streak ikut menyesuaikan */
function ibadah_hitung_ulang(\MongoDB\BSON\ObjectId $userId): void
{
    $logs = ibadah_logs($userId, '2000-01-01', aladhan_jakarta_now()->format('Y-m-d'));
    foreach (array_keys($logs) as $tanggal) {
        ibadah_simpan($userId, cycle_date($tanggal), []);
    }
}

/** Capaian sebuah target pada kumpulan log (satu hari atau satu minggu) */
function ibadah_capaian_target(string $sumber, array $logs): int
{
    $jumlah = 0;
    foreach ($logs as $log) {
        $s = $log['selesai'] ?? [];
        if ($sumber === 'tilawah') {
            $jumlah += (int) ($log['tilawah'] ?? 0);
        } elseif ($sumber === 'dzikir') {
            $jumlah += (int) !empty($s['dzikir_pagi']) + (int) !empty($s['dzikir_petang']);
        } else {
            $jumlah += (int) !empty($s[$sumber]);
        }
    }

    return $jumlah;
}

/**
 * Streak dan konsistensi. Hari ini yang belum mencapai ambang tidak memutus streak,
 * karena harinya belum selesai.
 */
function ibadah_streak(\MongoDB\BSON\ObjectId $userId): array
{
    $today = aladhan_jakarta_now();
    $logs = ibadah_logs($userId, '2000-01-01', $today->format('Y-m-d'));
    $tercapai = static fn (DateTimeImmutable $d): bool =>
        (int) ($logs[$d->format('Y-m-d')]['persen'] ?? 0) >= IBADAH_AMBANG_STREAK;

    $sekarang = 0;
    $cek = $tercapai($today) ? $today : $today->modify('-1 day');
    while ($tercapai($cek)) {
        $sekarang++;
        $cek = $cek->modify('-1 day');
    }

    $terbaik = 0;
    $berjalan = 0;
    $sebelum = null;
    ksort($logs);
    foreach (array_keys($logs) as $tgl) {
        $d = new DateTimeImmutable($tgl, new DateTimeZone(NALAA_TIMEZONE));
        if (!$tercapai($d)) {
            continue;
        }
        $berjalan = ($sebelum === $d->modify('-1 day')->format('Y-m-d')) ? $berjalan + 1 : 1;
        $terbaik = max($terbaik, $berjalan);
        $sebelum = $tgl;
    }

    $titik = [];
    $aktif = 0;
    for ($i = 20; $i >= 0; $i--) {
        $d = $today->modify("-{$i} days");
        $aktif += (int) (($logs[$d->format('Y-m-d')]['total_selesai'] ?? 0) > 0);
        if ($i < 14) {
            $titik[] = ['tanggal' => $d->format('Y-m-d'), 'angka' => $d->format('j'), 'tercapai' => $tercapai($d), 'hari_ini' => $i === 0];
        }
    }

    return ['sekarang' => $sekarang, 'terbaik' => $terbaik, 'aktif' => $aktif, 'titik' => $titik];
}

/** Data grafik riwayat dari $dari sampai $sampai, beserta rata-rata hari yang sudah lewat */
function ibadah_riwayat(array $logs, DateTimeImmutable $dari, DateTimeImmutable $sampai): array
{
    $today = aladhan_jakarta_now();
    $data = [];
    $lewat = [];

    for ($d = $dari; $d <= $sampai; $d = $d->modify('+1 day')) {
        $persen = (int) ($logs[$d->format('Y-m-d')]['persen'] ?? 0);
        $data[] = ['date' => $d, 'persen' => $persen, 'depan' => $d > $today];
        if ($d <= $today) {
            $lewat[] = $persen;
        }
    }

    return ['data' => $data, 'rata' => $lewat ? (int) round(array_sum($lewat) / count($lewat)) : 0];
}

/** Ringkasan hari ini & 7 hari terakhir untuk kartu di Dashboard */
function ibadah_ringkasan_dashboard(\MongoDB\BSON\ObjectId $userId): array
{
    $today = aladhan_jakarta_now();
    $dari = $today->modify('-6 days');
    $logs = ibadah_logs($userId, $dari->format('Y-m-d'), $today->format('Y-m-d'));

    $hari = ibadah_hitung(
        $logs[$today->format('Y-m-d')] ?? [],
        ibadah_info_hari($today)['puasa'] !== '',
        ibadah_target_tilawah(ibadah_daftar_target($userId)),
        cycle_is_haid($userId, $today),
        ibadah_item_pada(ibadah_item_kustom($userId), $today)
    );

    return ['hari' => $hari, 'minggu' => ibadah_riwayat($logs, $dari, $today)];
}
