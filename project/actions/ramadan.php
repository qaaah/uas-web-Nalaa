<?php
/**
 * Backend Handler Fitur Ramadan Reminder
 * Menggunakan MongoDB (collections: ramadan_plans & ramadan_fasting_logs).
 * Seluruh data terpisah per userId (MongoDB ObjectId) dengan proteksi CSRF.
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/services/aladhan.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('pages/ramadan.php');
}

if (!verify_csrf_token()) {
    set_flash('error', 'Token keamanan tidak valid atau sesi kedaluwarsa. Silakan coba lagi.');
    redirect_to('pages/ramadan.php');
}

$userId = current_user_object_id();
if ($userId === null) {
    redirect_to('pages/login.php');
}

$action = trim((string) ($_POST['action'] ?? ''));

// Tentukan tahun Ramadan acuan
$ramadanYear = filter_input(INPUT_POST, 'ramadan_year', FILTER_VALIDATE_INT);
if ($ramadanYear === false || $ramadanYear === null || $ramadanYear < 1400 || $ramadanYear > 1600) {
    $countdown = aladhan_get_ramadan_countdown();
    $todayHijri = aladhan_get_today_hijri();
    $ramadanYear = $countdown['hijri_year'] ?? ($todayHijri['hijri_year'] ?? 1448);
}

/**
 * Migrasi aman satu kali dari `ramadan_plans` dan `ramadan_fasting_logs` ke collection `ramadan`.
 * Tidak menimpa data baru jika user sudah memiliki dokumen di `ramadan`.
 */
function ramadan_ensure_migrated(\MongoDB\BSON\ObjectId $userId): void
{
    static $done = [];
    $key = (string) $userId;
    if (isset($done[$key])) {
        return;
    }
    $done[$key] = true;

    $usersCol = mongo_collection('users');
    if ($usersCol->countDocuments(['_id' => $userId, 'migrated_modules.ramadan' => true], ['limit' => 1]) > 0) {
        return;
    }

    $col = mongo_collection('ramadan');
    foreach (mongo_collection('ramadan_plans')->find(['userId' => $userId]) as $doc) {
        $arr = json_decode(json_encode($doc), true) ?: [];
        $id = $doc['_id'];
        unset($arr['_id']);
        $arr['userId'] = $userId;
        $arr['doc_type'] = 'plan';
        $col->updateOne(['_id' => $id], ['$setOnInsert' => $arr], ['upsert' => true]);
    }

    foreach (mongo_collection('ramadan_fasting_logs')->find(['userId' => $userId]) as $doc) {
        $arr = json_decode(json_encode($doc), true) ?: [];
        $id = $doc['_id'];
        unset($arr['_id']);
        $arr['userId'] = $userId;
        $arr['doc_type'] = 'log';
        $col->updateOne(['_id' => $id], ['$setOnInsert' => $arr], ['upsert' => true]);
    }

    $usersCol->updateOne(['_id' => $userId], ['$set' => ['migrated_modules.ramadan' => true]]);
}

/**
 * Ambil atau buat kerangka default dokumen ramadan (doc_type: plan) di memory.
 */
function ramadan_get_or_init_plan(\MongoDB\BSON\ObjectId $userId, int $ramadanYear): array
{
    ramadan_ensure_migrated($userId);
    $plans = mongo_collection('ramadan');
    $doc = $plans->findOne([
        'userId' => $userId,
        'doc_type' => 'plan',
        'ramadan_year' => $ramadanYear,
    ]);

    if ($doc !== null) {
        $docArray = json_decode(json_encode($doc), true) ?: [];
        return [
            'city' => (string) ($docArray['city'] ?? 'Jakarta'),
            'tilawah_target_juz' => (float) ($docArray['tilawah_target_juz'] ?? 1),
            'sahur_offset_min' => (int) ($docArray['sahur_offset_min'] ?? 40),
            'buka_offset_min' => (int) ($docArray['buka_offset_min'] ?? 10),
            'targets' => is_array($docArray['targets'] ?? null) ? $docArray['targets'] : [],
            'reminders' => array_merge([
                'sahur' => true,
                'buka' => true,
                'tarawih' => false,
                'tilawah' => true,
                'qadha_mingguan' => true,
                'countdown' => true,
            ], is_array($docArray['reminders'] ?? null) ? $docArray['reminders'] : []),
        ];
    }

    return [
        'city' => 'Jakarta',
        'tilawah_target_juz' => 1.0,
        'sahur_offset_min' => 40,
        'buka_offset_min' => 10,
        'targets' => [],
        'reminders' => [
            'sahur' => true,
            'buka' => true,
            'tarawih' => false,
            'tilawah' => true,
            'qadha_mingguan' => true,
            'countdown' => true,
        ],
    ];
}

try {
    ramadan_ensure_migrated($userId);
    $ramadanCol = mongo_collection('ramadan');
    $plansCol = $ramadanCol;
    $logsCol = $ramadanCol;

    switch ($action) {
        case 'save_plan':
            $city = trim((string) ($_POST['city'] ?? 'Jakarta'));
            $juzRaw = (float) ($_POST['tilawah_target_juz'] ?? 1);
            $allowedJuz = [0.5, 1.0, 2.0];
            $tilawahJuz = in_array($juzRaw, $allowedJuz, true) ? $juzRaw : 1.0;

            $sahurOffset = (int) ($_POST['sahur_offset_min'] ?? 40);
            $bukaOffset = (int) ($_POST['buka_offset_min'] ?? 10);

            if ($city === '' || mb_strlen($city, 'UTF-8') > 60) {
                set_flash('error', 'Nama kota wajib diisi (maksimal 60 karakter).');
                redirect_to('pages/ramadan.php');
            }

            $sahurOffset = max(15, min(120, $sahurOffset));
            $bukaOffset = max(0, min(60, $bukaOffset));

            $existing = ramadan_get_or_init_plan($userId, $ramadanYear);
            $plansCol->updateOne(
                ['userId' => $userId, 'doc_type' => 'plan', 'ramadan_year' => $ramadanYear],
                [
                    '$set' => [
                        'city' => $city,
                        'tilawah_target_juz' => $tilawahJuz,
                        'sahur_offset_min' => $sahurOffset,
                        'buka_offset_min' => $bukaOffset,
                        'targets' => $existing['targets'],
                        'reminders' => $existing['reminders'],
                        'updated_at' => mongo_now(),
                    ],
                    '$setOnInsert' => [
                        'created_at' => mongo_now(),
                    ],
                ],
                ['upsert' => true]
            );

            set_flash('success', 'Pengaturan lokasi dan target tilawah Ramadan berhasil disimpan.');
            break;

        case 'toggle_reminder':
            $allowedKeys = ['sahur', 'buka', 'tarawih', 'tilawah', 'qadha_mingguan', 'countdown'];
            $existing = ramadan_get_or_init_plan($userId, $ramadanYear);
            $reminders = $existing['reminders'];

            $singleKey = trim((string) ($_POST['reminder_key'] ?? ''));
            if ($singleKey !== '' && in_array($singleKey, $allowedKeys, true)) {
                $reminders[$singleKey] = !empty($_POST['reminder_value']);
            } else {
                foreach ($allowedKeys as $key) {
                    $reminders[$key] = isset($_POST['reminders'][$key]);
                }
            }

            $plansCol->updateOne(
                ['userId' => $userId, 'doc_type' => 'plan', 'ramadan_year' => $ramadanYear],
                [
                    '$set' => [
                        'city' => $existing['city'],
                        'tilawah_target_juz' => $existing['tilawah_target_juz'],
                        'sahur_offset_min' => $existing['sahur_offset_min'],
                        'buka_offset_min' => $existing['buka_offset_min'],
                        'targets' => $existing['targets'],
                        'reminders' => $reminders,
                        'updated_at' => mongo_now(),
                    ],
                    '$setOnInsert' => [
                        'created_at' => mongo_now(),
                    ],
                ],
                ['upsert' => true]
            );

            set_flash('success', 'Preferensi pengingat Ramadan berhasil diperbarui.');
            break;

        case 'add_target':
            $title = trim((string) ($_POST['target_title'] ?? ''));
            $category = trim((string) ($_POST['target_category'] ?? 'Umum'));
            $allowedCategories = ['Tilawah', 'Shalat', 'Dzikir', 'Sedekah', 'Puasa', 'Umum'];
            if (!in_array($category, $allowedCategories, true)) {
                $category = 'Umum';
            }

            if ($title === '' || mb_strlen($title, 'UTF-8') > 80) {
                set_flash('error', 'Nama target ibadah wajib diisi (maksimal 80 karakter).');
                redirect_to('pages/ramadan.php');
            }

            $existing = ramadan_get_or_init_plan($userId, $ramadanYear);
            $targets = $existing['targets'];
            $targets[] = [
                'id' => bin2hex(random_bytes(6)),
                'title' => $title,
                'category' => $category,
            ];

            $plansCol->updateOne(
                ['userId' => $userId, 'doc_type' => 'plan', 'ramadan_year' => $ramadanYear],
                [
                    '$set' => [
                        'city' => $existing['city'],
                        'tilawah_target_juz' => $existing['tilawah_target_juz'],
                        'sahur_offset_min' => $existing['sahur_offset_min'],
                        'buka_offset_min' => $existing['buka_offset_min'],
                        'targets' => array_values($targets),
                        'reminders' => $existing['reminders'],
                        'updated_at' => mongo_now(),
                    ],
                    '$setOnInsert' => [
                        'created_at' => mongo_now(),
                    ],
                ],
                ['upsert' => true]
            );

            set_flash('success', 'Target ibadah Ramadan berhasil ditambahkan.');
            break;

        case 'delete_target':
            $targetId = trim((string) ($_POST['target_id'] ?? ''));
            if ($targetId === '') {
                set_flash('error', 'Target yang akan dihapus tidak valid.');
                redirect_to('pages/ramadan.php');
            }

            $existing = ramadan_get_or_init_plan($userId, $ramadanYear);
            $filtered = array_values(array_filter(
                $existing['targets'],
                static fn (array $item): bool => ($item['id'] ?? '') !== $targetId
            ));

            $plansCol->updateOne(
                [
                    'userId' => $userId,
                    'doc_type' => 'plan',
                    'ramadan_year' => $ramadanYear,
                ],
                [
                    '$set' => [
                        'targets' => $filtered,
                        'updated_at' => mongo_now(),
                    ],
                ]
            );

            // Hapus target juga dari checklist hari-hari sebelumnya
            $logsCol->updateMany(
                [
                    'userId' => $userId,
                    'doc_type' => 'log',
                    'ramadan_year' => $ramadanYear,
                    '$or' => [
                        ['deleted_at' => null],
                        ['deleted_at' => ['$exists' => false]],
                    ],
                ],
                [
                    '$pull' => [
                        'completed_targets' => $targetId,
                    ],
                ]
            );

            set_flash('success', 'Target ibadah Ramadan berhasil dihapus.');
            break;

        case 'save_daily_log':
            $dayNumber = filter_input(INPUT_POST, 'day_number', FILTER_VALIDATE_INT);
            $dateStr = trim((string) ($_POST['date'] ?? aladhan_jakarta_now()->format('Y-m-d')));
            $fastingStatus = trim((string) ($_POST['fasting_status'] ?? 'puasa'));
            $notes = trim((string) ($_POST['notes'] ?? ''));
            $completedRaw = $_POST['completed_targets'] ?? [];

            if ($dayNumber === false || $dayNumber === null || $dayNumber < 1 || $dayNumber > 30) {
                set_flash('error', 'Hari Ramadan harus di antara hari ke-1 sampai ke-30.');
                redirect_to('pages/ramadan.php');
            }

            $dt = DateTimeImmutable::createFromFormat('Y-m-d', $dateStr, new DateTimeZone(NALAA_TIMEZONE));
            if (!$dt || $dt->format('Y-m-d') !== $dateStr) {
                set_flash('error', 'Format tanggal catatan tidak valid.');
                redirect_to('pages/ramadan.php');
            }

            $allowedStatuses = ['puasa', 'tidak', 'haid'];
            if (!in_array($fastingStatus, $allowedStatuses, true)) {
                set_flash('error', 'Status puasa tidak valid.');
                redirect_to('pages/ramadan.php');
            }

            if (mb_strlen($notes, 'UTF-8') > 300) {
                $notes = mb_substr($notes, 0, 300, 'UTF-8');
            }

            $existingPlan = ramadan_get_or_init_plan($userId, $ramadanYear);
            $validTargetIds = array_column($existingPlan['targets'], 'id');
            $completedTargets = [];
            if (is_array($completedRaw)) {
                foreach ($completedRaw as $tid) {
                    $tidStr = trim((string) $tid);
                    if (in_array($tidStr, $validTargetIds, true)) {
                        $completedTargets[] = $tidStr;
                    }
                }
            }

            $logsCol->updateOne(
                [
                    'userId' => $userId,
                    'doc_type' => 'log',
                    'ramadan_year' => $ramadanYear,
                    'day_number' => $dayNumber,
                ],
                [
                    '$set' => [
                        'date' => $dateStr,
                        'fasting_status' => $fastingStatus,
                        'completed_targets' => array_values(array_unique($completedTargets)),
                        'notes' => $notes,
                        'deleted_at' => null,
                        'updated_at' => mongo_now(),
                    ],
                    '$setOnInsert' => [
                        'created_at' => mongo_now(),
                    ],
                ],
                ['upsert' => true]
            );

            set_flash('success', "Checklist ibadah Ramadan hari ke-{$dayNumber} berhasil disimpan.");
            break;

        case 'delete_daily_log':
            $logId = mongo_object_id((string) ($_POST['log_id'] ?? '') ?: '-');
            if ($logId === null) {
                set_flash('error', 'ID catatan tidak valid.');
                redirect_to('pages/ramadan.php');
            }

            $result = $logsCol->updateOne(
                [
                    '_id' => $logId,
                    'userId' => $userId,
                    'doc_type' => 'log',
                    '$or' => [['deleted_at' => null], ['deleted_at' => ['$exists' => false]]],
                ],
                [
                    '$set' => [
                        'deleted_at' => mongo_now(),
                        'updated_at' => mongo_now(),
                    ],
                ]
            );

            if ($result->getModifiedCount() > 0) {
                set_flash('success', 'Catatan ibadah Ramadan berhasil dihapus.');
            } else {
                set_flash('error', 'Catatan tidak ditemukan atau bukan milik akun Anda.');
            }
            break;

        default:
            set_flash('error', 'Aksi Ramadan Reminder tidak dikenali.');
            break;
    }
} catch (\Throwable $e) {
    error_log('Ramadan action error: ' . $e->getMessage());
    set_flash('error', 'Terjadi kendala saat menyimpan data Ramadan. Pastikan layanan MongoDB aktif.');
}

redirect_to('pages/ramadan.php');
