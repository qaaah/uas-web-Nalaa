<?php
/**
 * Service Integrasi Aladhan API (Kalender Hijriah)
 *
 * Menyediakan fungsi reusable untuk:
 * - Tanggal Hijriah hari ini
 * - Kalender 7 hari minggu berjalan (Masehi & Hijriyah)
 * - Identifikasi puasa sunnah (Senin/Kamis, Ayyamul Bidh, Arafah, Asyura)
 * - Daftar hari besar Islam yang akan datang
 * - Perkiraan countdown menuju Ramadan berikutnya
 *
 * Semua perhitungan menggunakan zona waktu Asia/Jakarta.
 * Tidak menghasilkan tanggal Hijriah palsu jika API tidak dapat diakses.
 */

if (!defined('NALAA_TIMEZONE')) {
    define('NALAA_TIMEZONE', 'Asia/Jakarta');
}

/**
 * Mengembalikan objek DateTimeImmutable saat ini di zona waktu Asia/Jakarta.
 */
function aladhan_jakarta_now(): DateTimeImmutable
{
    return new DateTimeImmutable('today', new DateTimeZone(NALAA_TIMEZONE));
}

/**
 * Menentukan TTL cache persisten (detik) berdasarkan jenis endpoint Aladhan API.
 */
function aladhan_cache_ttl(string $url): int
{
    if (strpos($url, 'timingsByCity') !== false) {
        return 21600; // 6 jam untuk jadwal shalat harian
    }
    return 604800; // 7 hari untuk kalender Hijriah (gToHCalendar / hToG)
}

/**
 * Mengambil JSON dari endpoint Aladhan API dengan cache persisten, timeout, dan penanganan error aman.
 * Mengembalikan null jika request gagal atau respons tidak valid.
 */
function aladhan_fetch_json(string $url, int $timeoutSeconds = 4): ?array
{
    static $urlCache = [];

    if (array_key_exists($url, $urlCache)) {
        return $urlCache[$url];
    }

    // 1. Cek cache persisten (file JSON di direktori temp sistem)
    $cacheDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'nalaa_aladhan_cache';
    $cacheFile = $cacheDir . DIRECTORY_SEPARATOR . md5($url) . '.json';
    $ttl = aladhan_cache_ttl($url);

    if (is_file($cacheFile)) {
        $age = time() - (int) @filemtime($cacheFile);
        $rawCached = @file_get_contents($cacheFile);
        if (is_string($rawCached) && $rawCached !== '') {
            $cached = json_decode($rawCached, true);
            if (is_array($cached)) {
                // Negative cache singkat (120 detik) jika API sebelumnya gagal/offline
                if (!empty($cached['__error']) && $age < 120) {
                    $urlCache[$url] = null;
                    return null;
                }
                if (empty($cached['__error']) && isset($cached['data']) && $age < $ttl) {
                    $urlCache[$url] = $cached['data'];
                    return $urlCache[$url];
                }
            }
        }
    }

    $rawBody = false;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => min(2, $timeoutSeconds),
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_USERAGENT => 'Nalaa-Islamic-Planner/1.0',
        ]);

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_errno($ch);
        curl_close($ch);

        if ($curlErr === 0 && $httpCode >= 200 && $httpCode < 300 && is_string($response)) {
            $rawBody = $response;
        }
    }

    // Fallback ke file_get_contents jika cURL tidak tersedia
    if ($rawBody === false && ini_get('allow_url_fopen')) {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => $timeoutSeconds,
                'header' => "Accept: application/json\r\nUser-Agent: Nalaa-Islamic-Planner/1.0\r\n",
                'ignore_errors' => true,
            ],
        ]);

        $response = @file_get_contents($url, false, $context);
        if (is_string($response) && $response !== '') {
            $rawBody = $response;
        }
    }

    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }

    if (!is_string($rawBody) || $rawBody === '') {
        @file_put_contents($cacheFile, json_encode(['__error' => true]), LOCK_EX);
        $urlCache[$url] = null;
        return null;
    }

    $decoded = json_decode($rawBody, true);
    if (!is_array($decoded) || !isset($decoded['code']) || (int) $decoded['code'] !== 200 || !isset($decoded['data'])) {
        @file_put_contents($cacheFile, json_encode(['__error' => true]), LOCK_EX);
        $urlCache[$url] = null;
        return null;
    }

    @file_put_contents($cacheFile, json_encode(['data' => $decoded['data']], JSON_UNESCAPED_UNICODE), LOCK_EX);
    $urlCache[$url] = $decoded['data'];
    return $urlCache[$url];
}

/**
 * Nama bulan Hijriah dalam Bahasa Indonesia.
 */
function aladhan_hijri_month_name_id(int $monthNumber): string
{
    $months = [
        1 => 'Muharram',
        2 => 'Safar',
        3 => 'Rabiul Awal',
        4 => 'Rabiul Akhir',
        5 => 'Jumadil Awal',
        6 => 'Jumadil Akhir',
        7 => 'Rajab',
        8 => "Sya'ban",
        9 => 'Ramadan',
        10 => 'Syawal',
        11 => 'Dzulqaidah',
        12 => 'Dzulhijjah',
    ];

    return $months[$monthNumber] ?? 'Bulan Hijriah';
}

/**
 * Nama hari singkat Bahasa Indonesia berdasarkan DateTimeInterface.
 */
function aladhan_short_day_name_id(DateTimeInterface $date): string
{
    $days = [
        1 => 'Sen',
        2 => 'Sel',
        3 => 'Rab',
        4 => 'Kam',
        5 => 'Jum',
        6 => 'Sab',
        7 => 'Min',
    ];

    return $days[(int) $date->format('N')] ?? $date->format('D');
}

/**
 * Format label tanggal Hijriah ringkas (contoh: 16 Rajab 1448 H).
 */
function aladhan_format_hijri_label(int $day, int $month, int $year): string
{
    $monthName = aladhan_hijri_month_name_id($month);
    return "{$day} {$monthName} {$year} H";
}

/**
 * Mengambil peta tanggal Hijriah untuk satu bulan Masehi dari Aladhan API.
 * Format hasil: ['YYYY-MM-DD' => [...data hari...], ...]
 */
function aladhan_get_month_calendar(int $month, int $year): ?array
{
    static $monthCache = [];
    $key = sprintf('%04d-%02d', $year, $month);

    if (array_key_exists($key, $monthCache)) {
        return $monthCache[$key];
    }

    $url = sprintf('https://api.aladhan.com/v1/gToHCalendar/%d/%d', $month, $year);
    $data = aladhan_fetch_json($url, 5);

    if (!is_array($data)) {
        $monthCache[$key] = null;
        return null;
    }

    $mapped = [];
    foreach ($data as $item) {
        $gDateStr = $item['gregorian']['date'] ?? '';
        $hijri = $item['hijri'] ?? null;

        if ($gDateStr === '' || !is_array($hijri)) {
            continue;
        }

        // Aladhan mengembalikan format DD-MM-YYYY
        $dt = DateTimeImmutable::createFromFormat('d-m-Y', $gDateStr, new DateTimeZone(NALAA_TIMEZONE));
        if (!$dt) {
            continue;
        }

        $ymd = $dt->format('Y-m-d');
        $hDay = (int) ($hijri['day'] ?? 0);
        $hMonth = (int) ($hijri['month']['number'] ?? 0);
        $hYear = (int) ($hijri['year'] ?? 0);

        if ($hDay <= 0 || $hMonth <= 0 || $hYear <= 0) {
            continue;
        }

        $mapped[$ymd] = [
            'gregorian_date' => $ymd,
            'hijri_day' => $hDay,
            'hijri_month' => $hMonth,
            'hijri_month_name' => aladhan_hijri_month_name_id($hMonth),
            'hijri_year' => $hYear,
            'hijri_label' => aladhan_format_hijri_label($hDay, $hMonth, $hYear),
            'holidays' => is_array($hijri['holidays'] ?? null) ? $hijri['holidays'] : [],
        ];
    }

    $monthCache[$key] = empty($mapped) ? null : $mapped;
    return $monthCache[$key];
}

/**
 * Mengambil data Hijriah untuk satu tanggal Masehi tertentu (mendukung koreksi hari).
 */
function aladhan_get_date_hijri(DateTimeImmutable $date, int $offsetDays = 0): ?array
{
    $lookupDate = $offsetDays !== 0 ? $date->modify(sprintf('%+d days', $offsetDays)) : $date;
    $monthMap = aladhan_get_month_calendar((int) $lookupDate->format('n'), (int) $lookupDate->format('Y'));

    if (!is_array($monthMap)) {
        return null;
    }

    $key = $lookupDate->format('Y-m-d');
    if (!isset($monthMap[$key])) {
        return null;
    }

    $info = $monthMap[$key];
    $info['gregorian_date'] = $date->format('Y-m-d');
    $info['fasting'] = aladhan_identify_sunnah_fasting(
        $date->format('Y-m-d'),
        $info['hijri_day'],
        $info['hijri_month']
    );

    return $info;
}

/**
 * Mengambil tanggal Hijriah hari ini (zona waktu Asia/Jakarta).
 */
function aladhan_get_today_hijri(int $offsetDays = 0): ?array
{
    return aladhan_get_date_hijri(aladhan_jakarta_now(), $offsetDays);
}

/**
 * Mengidentifikasi apakah suatu tanggal termasuk puasa sunnah:
 * - Senin & Kamis
 * - Ayyamul Bidh (13, 14, 15 Hijriah, kecuali 13 Dzulhijjah)
 * - Arafah (9 Dzulhijjah)
 * - Asyura (10 Muharram)
 *
 * Mengabaikan bulan Ramadan (puasa wajib) serta hari yang diharamkan berpuasa
 * (1 Syawal, 10–13 Dzulhijjah).
 */
function aladhan_identify_sunnah_fasting(string $gregorianYmd, int $hijriDay, int $hijriMonth): array
{
    // Bulan Ramadan adalah puasa wajib, bukan sunnah
    if ($hijriMonth === 9) {
        return [];
    }

    // Hari raya Idul Fitri (1 Syawal), Idul Adha (10 Dzulhijjah), dan Tasyriq (11–13 Dzulhijjah)
    if (($hijriMonth === 10 && $hijriDay === 1) || ($hijriMonth === 12 && $hijriDay >= 10 && $hijriDay <= 13)) {
        return [];
    }

    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $gregorianYmd, new DateTimeZone(NALAA_TIMEZONE));
    if (!$dt) {
        return [];
    }

    $items = [];
    $dayOfWeek = (int) $dt->format('N'); // 1=Senin ... 4=Kamis ... 7=Minggu

    if ($hijriMonth === 12 && $hijriDay === 9) {
        $items[] = [
            'key' => 'arafah',
            'label' => 'Puasa Arafah',
            'priority' => 1,
        ];
    }

    if ($hijriMonth === 1 && $hijriDay === 10) {
        $items[] = [
            'key' => 'asyura',
            'label' => 'Puasa Asyura',
            'priority' => 1,
        ];
    }

    if (in_array($hijriDay, [13, 14, 15], true)) {
        $items[] = [
            'key' => 'ayyamul_bidh',
            'label' => 'Ayyamul Bidh',
            'priority' => 2,
        ];
    }

    if ($dayOfWeek === 1) {
        $items[] = [
            'key' => 'senin',
            'label' => 'Puasa Senin',
            'priority' => 3,
        ];
    } elseif ($dayOfWeek === 4) {
        $items[] = [
            'key' => 'kamis',
            'label' => 'Puasa Kamis',
            'priority' => 3,
        ];
    }

    return $items;
}

/**
 * Mengembalikan nama hari besar Islam berdasarkan tanggal Hijriah, jika ada.
 */
function aladhan_major_event_name(int $hijriDay, int $hijriMonth): ?string
{
    $events = [
        '1-1' => 'Tahun Baru Islam',
        '1-10' => 'Hari Asyura',
        '3-12' => 'Maulid Nabi Muhammad SAW',
        '7-27' => "Isra Mi'raj",
        '9-1' => 'Awal Ramadan',
        '9-17' => "Nuzulul Qur'an",
        '10-1' => 'Idul Fitri',
        '12-9' => 'Hari Arafah',
        '12-10' => 'Idul Adha',
    ];

    $key = "{$hijriMonth}-{$hijriDay}";
    return $events[$key] ?? null;
}

/**
 * Mengambil data 7 hari (Senin – Minggu) untuk minggu berjalan.
 * Mengembalikan null jika data kalender API tidak tersedia.
 */
function aladhan_get_week_hijri(int $offsetDays = 0): ?array
{
    $today = aladhan_jakarta_now();
    $dayOfWeek = (int) $today->format('N'); // 1=Senin
    $monday = $today->modify('-' . ($dayOfWeek - 1) . ' days');

    $days = [];
    for ($i = 0; $i < 7; $i++) {
        $current = $monday->modify("+{$i} days");
        $hijriInfo = aladhan_get_date_hijri($current, $offsetDays);

        if ($hijriInfo === null) {
            return null;
        }

        $majorEvent = aladhan_major_event_name($hijriInfo['hijri_day'], $hijriInfo['hijri_month']);

        $days[] = [
            'date' => $current->format('Y-m-d'),
            'day_short' => aladhan_short_day_name_id($current),
            'day_num' => (int) $current->format('j'),
            'hijri_day' => $hijriInfo['hijri_day'],
            'hijri_month' => $hijriInfo['hijri_month'],
            'hijri_month_name' => $hijriInfo['hijri_month_name'],
            'hijri_year' => $hijriInfo['hijri_year'],
            'hijri_label' => $hijriInfo['hijri_label'],
            'is_today' => $current->format('Y-m-d') === $today->format('Y-m-d'),
            'fasting' => $hijriInfo['fasting'],
            'major_event' => $majorEvent,
        ];
    }

    return $days;
}

/**
 * Format label hitung mundur hari.
 */
function aladhan_countdown_label(int $daysUntil): string
{
    if ($daysUntil <= 0) {
        return 'Hari ini';
    }
    if ($daysUntil === 1) {
        return 'Besok';
    }
    return "{$daysUntil} hari";
}

/**
 * Format tanggal Masehi singkat Bahasa Indonesia (contoh: 10 Des).
 */
function aladhan_short_gregorian_id(string $ymd): string
{
    $months = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $ymd, new DateTimeZone(NALAA_TIMEZONE));
    if (!$dt) {
        return $ymd;
    }

    return $dt->format('j') . ' ' . ($months[(int) $dt->format('n')] ?? $dt->format('M'));
}

/**
 * Mengambil daftar hari besar Islam yang akan datang dari rentang 3 bulan Masehi ke depan.
 * Tidak menampilkan event yang sudah berlalu.
 */
function aladhan_get_upcoming_events(int $limit = 4, int $offsetDays = 0): array
{
    $today = aladhan_jakarta_now();
    $todayYmd = $today->format('Y-m-d');
    $events = [];

    for ($mOffset = 0; $mOffset < 3; $mOffset++) {
        $targetMonth = $today->modify("first day of +{$mOffset} month");
        $monthMap = aladhan_get_month_calendar((int) $targetMonth->format('n'), (int) $targetMonth->format('Y'));

        if (!is_array($monthMap)) {
            continue;
        }

        foreach ($monthMap as $ymd => $info) {
            // Terapkan koreksi hari jika ada
            $eventDate = $offsetDays !== 0
                ? DateTimeImmutable::createFromFormat('Y-m-d', $ymd, new DateTimeZone(NALAA_TIMEZONE))->modify(sprintf('%+d days', -$offsetDays))
                : DateTimeImmutable::createFromFormat('Y-m-d', $ymd, new DateTimeZone(NALAA_TIMEZONE));

            if (!$eventDate) {
                continue;
            }

            $displayYmd = $eventDate->format('Y-m-d');
            if ($displayYmd < $todayYmd) {
                continue;
            }

            $title = aladhan_major_event_name($info['hijri_day'], $info['hijri_month']);
            $category = 'major';

            // Jika bukan hari besar utama, tampilkan awal bulan Hijriah (1 ... )
            if ($title === null && $info['hijri_day'] === 1) {
                $title = 'Awal ' . $info['hijri_month_name'] . ' ' . $info['hijri_year'];
                $category = 'month_start';
            }

            if ($title === null) {
                continue;
            }

            $daysUntil = (int) $today->diff($eventDate)->days;

            $events[] = [
                'title' => $title,
                'category' => $category,
                'date' => $displayYmd,
                'date_short' => aladhan_short_gregorian_id($displayYmd),
                'hijri_label' => $info['hijri_label'],
                'days_until' => $daysUntil,
                'countdown_label' => aladhan_countdown_label($daysUntil),
            ];
        }
    }

    usort($events, static function (array $a, array $b): int {
        return strcmp($a['date'], $b['date']);
    });

    return array_slice($events, 0, $limit);
}

/**
 * Mengambil pengingat puasa sunnah terdekat (Senin/Kamis, Ayyamul Bidh, Arafah, Asyura)
 * untuk rentang beberapa hari ke depan.
 */
function aladhan_get_fasting_reminders(int $daysAhead = 14, int $limit = 3, int $offsetDays = 0): array
{
    $today = aladhan_jakarta_now();
    $reminders = [];

    for ($i = 0; $i <= $daysAhead; $i++) {
        $date = $today->modify("+{$i} days");
        $info = aladhan_get_date_hijri($date, $offsetDays);

        if ($info === null || empty($info['fasting'])) {
            continue;
        }

        $labels = array_column($info['fasting'], 'label');
        $primaryKey = $info['fasting'][0]['key'] ?? 'sunnah';

        $reminders[] = [
            'title' => implode(' & ', $labels),
            'key' => $primaryKey,
            'date' => $date->format('Y-m-d'),
            'date_short' => aladhan_short_gregorian_id($date->format('Y-m-d')),
            'hijri_label' => $info['hijri_label'],
            'days_until' => $i,
            'countdown_label' => aladhan_countdown_label($i),
            'note' => $i === 0 ? 'Hari ini · jaga niat puasamu' : ($i === 1 ? 'Besok · siapkan niat & sahur' : 'Rencanakan niat & sahur'),
        ];

        if (count($reminders) >= $limit) {
            break;
        }
    }

    return $reminders;
}

/**
 * Menghitung perkiraan countdown menuju 1 Ramadan berikutnya menggunakan Aladhan API.
 * Mengembalikan null jika data API tidak dapat diakses.
 */
function aladhan_get_ramadan_countdown(int $offsetDays = 0): ?array
{
    $todayHijri = aladhan_get_today_hijri($offsetDays);
    if ($todayHijri === null) {
        return null;
    }

    $today = aladhan_jakarta_now();
    $hMonth = $todayHijri['hijri_month'];
    $hYear = $todayHijri['hijri_year'];

    // Jika sedang di bulan Ramadan
    if ($hMonth === 9) {
        return [
            'hijri_year' => $hYear,
            'is_ramadan' => true,
            'days_until' => 0,
            'gregorian_date' => $today->format('Y-m-d'),
            'gregorian_label' => aladhan_short_gregorian_id($today->format('Y-m-d')) . ' ' . $today->format('Y'),
            'disclaimer' => 'Perkiraan mengikuti kalender Hijriah; tanggal resmi dapat berbeda sesuai penetapan.',
        ];
    }

    $targetHijriYear = $hMonth < 9 ? $hYear : ($hYear + 1);
    $url = sprintf('https://api.aladhan.com/v1/hToG/01-09-%d', $targetHijriYear);
    $data = aladhan_fetch_json($url, 5);

    if (!is_array($data) || empty($data['gregorian']['date'])) {
        return null;
    }

    $ramadanDate = DateTimeImmutable::createFromFormat(
        'd-m-Y',
        (string) $data['gregorian']['date'],
        new DateTimeZone(NALAA_TIMEZONE)
    );

    if (!$ramadanDate) {
        return null;
    }

    // Sesuaikan jika ada koreksi hari Hijriah
    if ($offsetDays !== 0) {
        $ramadanDate = $ramadanDate->modify(sprintf('%+d days', -$offsetDays));
    }

    $daysUntil = (int) $today->diff($ramadanDate)->format('%r%a');
    if ($daysUntil < 0) {
        $daysUntil = 0;
    }

    return [
        'hijri_year' => $targetHijriYear,
        'is_ramadan' => false,
        'days_until' => $daysUntil,
        'gregorian_date' => $ramadanDate->format('Y-m-d'),
        'gregorian_label' => aladhan_short_gregorian_id($ramadanDate->format('Y-m-d')) . ' ' . $ramadanDate->format('Y'),
        'disclaimer' => 'Perkiraan kalender Hijriah; tanggal resmi mengikuti penetapan pemerintah.',
    ];
}
