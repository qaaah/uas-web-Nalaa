<?php
/**
 * Halaman Ramadan Reminder
 * Menggunakan kembali service Aladhan API (services/aladhan.php) dan MongoDB
 * (collections: ramadan_plans & ramadan_fasting_logs).
 * Seluruh data terpisah per pengguna (userId ObjectId).
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/services/aladhan.php';

require_login();

$userId = current_user_object_id();
$flash = get_flash();
$today = aladhan_jakarta_now();
$todayYmd = $today->format('Y-m-d');
$todayLabel = format_tanggal_indonesia($todayYmd);

$userSettings = current_user_settings();
$hijriOffset = $userSettings['hijri_offset'];
$prayerMethod = $userSettings['prayer_method'];

// Ambil informasi tanggal Hijriah & countdown Ramadan dari Aladhan API (dengan koreksi Settings)
$todayHijri = aladhan_get_today_hijri($hijriOffset);
$countdown = aladhan_get_ramadan_countdown($hijriOffset);
$isRamadanNow = ($countdown !== null && !empty($countdown['is_ramadan']))
    || ($todayHijri !== null && $todayHijri['hijri_month'] === 9);

$ramadanYear = $countdown['hijri_year'] ?? ($todayHijri['hijri_year'] ?? (int) $today->format('Y'));
$currentRamadanDay = ($isRamadanNow && $todayHijri !== null) ? (int) $todayHijri['hijri_day'] : 1;

// Ambil rencana Ramadan & riwayat catatan dari MongoDB (khusus milik user login)
$defaultPlan = [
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

$plan = $defaultPlan;
$logs = [];
$dbError = false;

try {
    $usersCol = mongo_collection('users');
    $ramadanCol = mongo_collection('ramadan');

    // Migrasi aman satu kali dari `ramadan_plans` dan `ramadan_fasting_logs` (tahan gagal sebagian)
    if ($usersCol->countDocuments(['_id' => $userId, 'migrated_modules.ramadan' => true], ['limit' => 1]) === 0) {
        foreach (mongo_collection('ramadan_plans')->find(['userId' => $userId]) as $legacyPlan) {
            $arr = json_decode(json_encode($legacyPlan), true) ?: [];
            $id = $legacyPlan['_id'];
            unset($arr['_id']);
            $arr['userId'] = $userId;
            $arr['doc_type'] = 'plan';
            $ramadanCol->updateOne(['_id' => $id], ['$setOnInsert' => $arr], ['upsert' => true]);
        }
        foreach (mongo_collection('ramadan_fasting_logs')->find(['userId' => $userId]) as $legacyLog) {
            $arr = json_decode(json_encode($legacyLog), true) ?: [];
            $id = $legacyLog['_id'];
            unset($arr['_id']);
            $arr['userId'] = $userId;
            $arr['doc_type'] = 'log';
            $ramadanCol->updateOne(['_id' => $id], ['$setOnInsert' => $arr], ['upsert' => true]);
        }
        $usersCol->updateOne(['_id' => $userId], ['$set' => ['migrated_modules.ramadan' => true]]);
    }

    $planDoc = $ramadanCol->findOne([
        'userId' => $userId,
        'doc_type' => 'plan',
        'ramadan_year' => $ramadanYear,
    ]);

    if ($planDoc !== null) {
        $docArr = json_decode(json_encode($planDoc), true) ?: [];
        $plan = [
            'city' => (string) ($docArr['city'] ?? 'Jakarta'),
            'tilawah_target_juz' => (float) ($docArr['tilawah_target_juz'] ?? 1.0),
            'sahur_offset_min' => (int) ($docArr['sahur_offset_min'] ?? 40),
            'buka_offset_min' => (int) ($docArr['buka_offset_min'] ?? 10),
            'targets' => is_array($docArr['targets'] ?? null) ? $docArr['targets'] : [],
            'reminders' => array_merge(
                $defaultPlan['reminders'],
                is_array($docArr['reminders'] ?? null) ? $docArr['reminders'] : []
            ),
        ];
    }

    $cursor = $ramadanCol->find(
        [
            'userId' => $userId,
            'doc_type' => 'log',
            'ramadan_year' => $ramadanYear,
            '$or' => [['deleted_at' => null], ['deleted_at' => ['$exists' => false]]],
        ],
        ['sort' => ['day_number' => -1]]
    );

    foreach ($cursor as $doc) {
        $logs[] = [
            'id' => (string) $doc['_id'],
            'day_number' => (int) ($doc['day_number'] ?? 0),
            'date' => (string) ($doc['date'] ?? ''),
            'fasting_status' => (string) ($doc['fasting_status'] ?? 'puasa'),
            'completed_targets' => array_values(
                (array) ($doc['completed_targets'] ?? [])
            ),
            'notes' => (string) ($doc['notes'] ?? ''),
        ];
    }
} catch (\Throwable $e) {
    error_log('Ramadan page DB error: ' . $e->getMessage());
    $dbError = true;
}

// Peta status per hari (1..30)
$logsByDay = [];
$puasaCount = 0;
$haidCount = 0;
$tidakCount = 0;
$totalCompletedChecks = 0;

foreach ($logs as $log) {
    $logsByDay[$log['day_number']] = $log;
    if ($log['fasting_status'] === 'puasa') {
        $puasaCount++;
    } elseif ($log['fasting_status'] === 'haid') {
        $haidCount++;
    } else {
        $tidakCount++;
    }
    $totalCompletedChecks += count($log['completed_targets']);
}

$totalTargets = count($plan['targets']);
$fastingProgressPercent = (int) round(($puasaCount / 30) * 100);
$ibadahDenominator = $totalTargets > 0 ? ($totalTargets * max(1, count($logs))) : 0;
$ibadahProgressPercent = $ibadahDenominator > 0
    ? min(100, (int) round(($totalCompletedChecks / $ibadahDenominator) * 100))
    : 0;

// Jadwal Imsak & Maghrib (Sahur & Buka) dari Aladhan API sesuai metode di Settings
$prayerTimes = null;
$sahurReminderTime = null;
$bukaReminderTime = null;
$timingsUrl = sprintf(
    'https://api.aladhan.com/v1/timingsByCity?city=%s&country=Indonesia&method=%d',
    rawurlencode($plan['city']),
    $prayerMethod
);
$timingsData = aladhan_fetch_json($timingsUrl, 5);

if (is_array($timingsData) && !empty($timingsData['timings'])) {
    $rawImsak = substr((string) ($timingsData['timings']['Imsak'] ?? ''), 0, 5);
    $rawMaghrib = substr((string) ($timingsData['timings']['Maghrib'] ?? ''), 0, 5);

    if ($rawImsak !== '' && $rawMaghrib !== '') {
        $prayerTimes = [
            'imsak' => $rawImsak,
            'maghrib' => $rawMaghrib,
        ];

        $imsakDt = DateTimeImmutable::createFromFormat('H:i', $rawImsak, new DateTimeZone(NALAA_TIMEZONE));
        if ($imsakDt) {
            $sahurReminderTime = $imsakDt->modify('-' . $plan['sahur_offset_min'] . ' minutes')->format('H:i');
        }

        $maghribDt = DateTimeImmutable::createFromFormat('H:i', $rawMaghrib, new DateTimeZone(NALAA_TIMEZONE));
        if ($maghribDt) {
            $bukaReminderTime = $maghribDt->modify('-' . $plan['buka_offset_min'] . ' minutes')->format('H:i');
        }
    }
}

$tilawahPages = (int) round($plan['tilawah_target_juz'] * 20);
$tilawahDays = max(1, (int) round(30 / max(0.5, $plan['tilawah_target_juz'])));

$reminderItems = [
    ['key' => 'sahur', 'title' => 'Sahur', 'sub' => ($sahurReminderTime ? $sahurReminderTime . ' · ' : '') . $plan['sahur_offset_min'] . ' mnt sebelum Imsak'],
    ['key' => 'buka', 'title' => 'Buka puasa', 'sub' => ($bukaReminderTime ? $bukaReminderTime . ' · ' : '') . $plan['buka_offset_min'] . ' mnt sebelum Maghrib'],
    ['key' => 'tarawih', 'title' => 'Tarawih', 'sub' => 'Pengingat shalat malam setelah Isya'],
    ['key' => 'tilawah', 'title' => 'Tilawah harian', 'sub' => "Target {$tilawahPages} halaman per hari"],
    ['key' => 'qadha_mingguan', 'title' => 'Qadha mingguan', 'sub' => 'Pengingat pelunasan utang puasa'],
    ['key' => 'countdown', 'title' => 'Hitung mundur', 'sub' => 'Pengingat H-30, H-7, dan H-1'],
];

// Metadata ikon & aksen warna lembut untuk setiap kategori target ibadah
$categoryMeta = [
    'Tilawah' => [
        'class' => 'cat-tilawah',
        'icon' => '<path d="M2 5.5A2.5 2.5 0 0 1 4.5 3H12v16H4.5A2.5 2.5 0 0 0 2 21V5.5z"/><path d="M22 5.5A2.5 2.5 0 0 0 19.5 3H12v16h7.5a2.5 2.5 0 0 1 2.5 2V5.5z"/>',
    ],
    'Shalat' => [
        'class' => 'cat-shalat',
        'icon' => '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3z"/>',
    ],
    'Dzikir' => [
        'class' => 'cat-dzikir',
        'icon' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/>',
    ],
    'Sedekah' => [
        'class' => 'cat-sedekah',
        'icon' => '<path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>',
    ],
    'Puasa' => [
        'class' => 'cat-puasa',
        'icon' => '<path d="M21 12.79A9 9 0 1 1 11.21 3a7 7 0 0 0 9.79 9.79z"/>',
    ],
    'Umum' => [
        'class' => 'cat-umum',
        'icon' => '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>',
    ],
];

$getCatMeta = static function (string $cat) use ($categoryMeta): array {
    return $categoryMeta[$cat] ?? $categoryMeta['Umum'];
};

$activeMenu = 'ramadan';
$pageTitle = 'Ramadan Reminder';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= e(app_url('assets/images/nalaa-logo.png')) ?>?v=1">
  <link rel="apple-touch-icon" sizes="180x180" href="<?= e(app_url('assets/images/nalaa-logo.png')) ?>?v=1">
  <title>Ramadan Reminder — Nalaa</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/style.css')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/components.css')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/components.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/animations.css')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/animations.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/dashboard.css')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/dashboard.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/notif.css')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/notif.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/ramadan.css')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/ramadan.css')) ?>">
</head>
<body class="app-body">
  <div class="app-shell">
    <?php include dirname(__DIR__) . '/includes/sidebar.php'; ?>

    <div class="app-main">
      <?php include dirname(__DIR__) . '/includes/topbar.php'; ?>

      <main class="app-content">
        <?php if ($flash !== null): ?>
          <div class="form-alert is-visible dash-alert <?= $flash['type'] === 'success' ? 'form-alert-success' : 'form-alert-error' ?>" role="alert">
            <?= e($flash['message']) ?>
          </div>
        <?php endif; ?>

        <?php if ($dbError): ?>
          <div class="form-alert is-visible dash-alert form-alert-error" role="alert">
            Data Ramadan dari MongoDB sedang tidak dapat dimuat. Pastikan layanan MongoDB berjalan.
          </div>
        <?php endif; ?>

        <div class="ram-layout">
          <!-- Kolom Utama Kiri -->
          <div class="ram-col-main">
            <!-- Hero Status / Countdown Ramadan -->
            <section class="dash-card ram-hero">
              <div class="ram-kicker">
                <?= $isRamadanNow ? 'Bulan Ramadan ' . e((string) $ramadanYear) . ' H sedang berlangsung' : 'Menuju Ramadan ' . e((string) $ramadanYear) . ' H' ?>
              </div>

              <?php if ($isRamadanNow): ?>
                <div class="ram-countdown-row">
                  <span class="ram-countdown-num">Hari ke-<?= e((string) $currentRamadanDay) ?></span>
                  <span class="ram-countdown-unit">Ramadan</span>
                </div>
              <?php elseif ($countdown !== null): ?>
                <div class="ram-countdown-row">
                  <span class="ram-countdown-num"><?= e((string) $countdown['days_until']) ?></span>
                  <span class="ram-countdown-unit">hari lagi</span>
                </div>
              <?php else: ?>
                <div class="ram-countdown-row">
                  <span class="ram-countdown-num">&mdash;</span>
                  <span class="ram-countdown-unit">Data API belum tersedia</span>
                </div>
              <?php endif; ?>

              <div class="dash-chips">
                <span class="chip chip-dark"><?= e($todayLabel) ?></span>
                <?php if ($todayHijri !== null): ?>
                  <span class="chip chip-gold"><?= e($todayHijri['hijri_label']) ?></span>
                <?php else: ?>
                  <span class="chip chip-neutral">Tanggal Hijriah belum tersedia</span>
                <?php endif; ?>
                <?php if (!$isRamadanNow && $countdown !== null): ?>
                  <span class="chip chip-blue">1 Ramadan &plusmn; <?= e($countdown['gregorian_label']) ?></span>
                <?php endif; ?>
              </div>

              <p class="ram-hero-note">
                <?= $isRamadanNow
                    ? 'Semoga Allah memudahkan puasa, tilawah, dan amal kebaikanmu sepanjang bulan Ramadan ini.'
                    : 'Tanggal awal Ramadan masih perkiraan berdasarkan kalender Hijriah Aladhan API dan dapat mengikuti penetapan resmi pemerintah.' ?>
              </p>

              <div class="ram-metrics">
                <div class="ram-metric-box">
                  <div class="ram-metric-label">Progress puasa</div>
                  <div class="ram-metric-value"><?= e((string) $puasaCount) ?> / 30 hari (<?= e((string) $fastingProgressPercent) ?>%)</div>
                  <div class="ram-progress-track">
                    <div class="ram-progress-fill" style="width: <?= e((string) $fastingProgressPercent) ?>%;"></div>
                  </div>
                </div>

                <div class="ram-metric-box">
                  <div class="ram-metric-label">Progress target ibadah</div>
                  <div class="ram-metric-value">
                    <?= $totalTargets > 0 ? e((string) $ibadahProgressPercent) . '% selesai' : 'Belum ada target' ?>
                  </div>
                  <div class="ram-progress-track">
                    <div class="ram-progress-fill is-gold" style="width: <?= e((string) $ibadahProgressPercent) ?>%;"></div>
                  </div>
                </div>
              </div>
            </section>

            <!-- Baris Tengah: Target Ibadah & Checklist Harian -->
            <div class="ram-subgrid">
              <!-- Target Ibadah Selama Ramadan -->
              <section class="dash-card">
                <div class="dash-card-head">
                  <h3 class="dash-card-title">Target ibadah Ramadan</h3>
                  <span class="chip chip-blue"><?= e((string) $totalTargets) ?> target</span>
                </div>

                <?php if (!empty($plan['targets'])): ?>
                  <div class="ram-target-list">
                    <?php foreach ($plan['targets'] as $target): ?>
                      <?php
                        $tCat = (string) ($target['category'] ?? 'Umum');
                        $tMeta = $getCatMeta($tCat);
                      ?>
                      <div class="ram-target-item">
                        <div class="ram-target-left">
                          <span class="ram-cat-badge <?= e($tMeta['class']) ?>" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><?= $tMeta['icon'] ?></svg>
                          </span>
                          <div class="ram-target-info">
                            <div class="ram-target-name"><?= e($target['title'] ?? '') ?></div>
                            <div class="ram-target-cat"><?= e($tCat) ?></div>
                          </div>
                        </div>
                        <form action="<?= e(app_url('actions/ramadan.php')) ?>" method="POST" data-confirm="Hapus target ini?">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="delete_target">
                          <input type="hidden" name="ramadan_year" value="<?= e((string) $ramadanYear) ?>">
                          <input type="hidden" name="target_id" value="<?= e($target['id'] ?? '') ?>">
                          <button type="submit" class="ram-btn-del" title="Hapus target" aria-label="Hapus target">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                              <path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/>
                            </svg>
                          </button>
                        </form>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php else: ?>
                  <div class="empty-state" style="margin-bottom:12px;">
                    <p class="empty-state-title">Belum ada target Ramadan</p>
                    <p class="empty-state-text">Tambahkan target ibadahmu seperti tilawah, tarawih, dzikir, atau sedekah.</p>
                  </div>
                <?php endif; ?>

                <form action="<?= e(app_url('actions/ramadan.php')) ?>" method="POST">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="add_target">
                  <input type="hidden" name="ramadan_year" value="<?= e((string) $ramadanYear) ?>">

                  <div class="form-group" style="margin-bottom:8px;">
                    <label for="target_title" class="form-label">Tambah target baru</label>
                    <input type="text" id="target_title" name="target_title" class="form-control ram-input-sm" placeholder="Contoh: Shalat Tarawih" maxlength="80" required>
                  </div>

                  <div class="ram-inline-form">
                    <!-- Custom Dropdown Kategori Ibadah -->
                    <div class="ram-select" id="ramCategorySelect" data-custom-select>
                      <input type="hidden" name="target_category" value="Tilawah" data-select-input>
                      <button
                        type="button"
                        class="ram-select-trigger"
                        id="ramCategoryTrigger"
                        aria-haspopup="listbox"
                        aria-expanded="false"
                        aria-controls="ramCategoryMenu"
                        aria-label="Pilih kategori target ibadah"
                      >
                        <span class="ram-select-value" data-select-value>
                          <span class="ram-cat-badge sm <?= e($categoryMeta['Tilawah']['class']) ?>" aria-hidden="true">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?= $categoryMeta['Tilawah']['icon'] ?></svg>
                          </span>
                          <span class="ram-select-label">Tilawah</span>
                        </span>
                        <svg class="ram-select-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                          <path d="M6 9l6 6 6-6"/>
                        </svg>
                      </button>

                      <ul class="ram-select-menu" id="ramCategoryMenu" role="listbox" tabindex="-1" aria-labelledby="ramCategoryTrigger">
                        <?php foreach ($categoryMeta as $catName => $meta): ?>
                          <?php $isSelected = ($catName === 'Tilawah'); ?>
                          <li
                            class="ram-select-option <?= $isSelected ? 'is-selected' : '' ?>"
                            role="option"
                            aria-selected="<?= $isSelected ? 'true' : 'false' ?>"
                            tabindex="-1"
                            data-value="<?= e($catName) ?>"
                            data-class="<?= e($meta['class']) ?>"
                          >
                            <span class="ram-cat-badge sm <?= e($meta['class']) ?>" aria-hidden="true">
                              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?= $meta['icon'] ?></svg>
                            </span>
                            <span class="ram-select-opt-label"><?= e($catName) ?></span>
                            <svg class="ram-select-check" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                              <path d="M20 6L9 17l-5-5"/>
                            </svg>
                          </li>
                        <?php endforeach; ?>
                      </ul>
                    </div>

                    <button type="submit" class="btn-app-primary" style="min-height:42px; padding:0 16px;">+ Tambah</button>
                  </div>
                </form>
              </section>

              <!-- Checklist Ibadah Harian Ramadan -->
              <section class="dash-card" id="ramChecklistCard">
                <div class="dash-card-head">
                  <h3 class="dash-card-title">Checklist harian</h3>
                  <span class="chip chip-gold">Hari 1&ndash;30</span>
                </div>

                <form action="<?= e(app_url('actions/ramadan.php')) ?>" method="POST">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="save_daily_log">
                  <input type="hidden" name="ramadan_year" value="<?= e((string) $ramadanYear) ?>">

                  <div class="ram-form-row" style="margin-bottom:12px;">
                    <div>
                      <label for="ramDayNumber" class="form-label">Hari ke-</label>
                      <input type="number" id="ramDayNumber" name="day_number" class="form-control ram-input-sm" min="1" max="30" value="<?= e((string) $currentRamadanDay) ?>" required>
                    </div>
                    <div>
                      <label for="ramLogDate" class="form-label">Tanggal</label>
                      <input type="date" id="ramLogDate" name="date" class="form-control ram-input-sm" value="<?= e($todayYmd) ?>" required>
                    </div>
                  </div>

                  <div class="form-group" style="margin-bottom:12px;">
                    <span class="form-label">Status puasa</span>
                    <div class="ram-status-group" role="radiogroup" aria-label="Status puasa">
                      <label class="ram-status-pill is-puasa is-active">
                        <input type="radio" name="fasting_status" value="puasa" checked>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                          <path d="M21 12.79A9 9 0 1 1 11.21 3a7 7 0 0 0 9.79 9.79z"/>
                        </svg>
                        <span>Puasa</span>
                      </label>
                      <label class="ram-status-pill is-tidak">
                        <input type="radio" name="fasting_status" value="tidak">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                          <circle cx="12" cy="12" r="9"/>
                          <path d="M8 12h8"/>
                        </svg>
                        <span>Tidak puasa</span>
                      </label>
                      <label class="ram-status-pill is-haid">
                        <input type="radio" name="fasting_status" value="haid">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                          <path d="M12 3s6.5 7 6.5 11.5a6.5 6.5 0 0 1-13 0C5.5 10 12 3 12 3z"/>
                        </svg>
                        <span>Haid</span>
                      </label>
                    </div>
                  </div>

                  <?php if (!empty($plan['targets'])): ?>
                    <div class="form-label" style="margin-bottom:6px;">Target selesai hari ini</div>
                    <div class="ram-check-grid">
                      <?php foreach ($plan['targets'] as $target): ?>
                        <?php
                          $cCat = (string) ($target['category'] ?? 'Umum');
                          $cMeta = $getCatMeta($cCat);
                        ?>
                        <label class="ram-check-card <?= e($cMeta['class']) ?>">
                          <input type="checkbox" name="completed_targets[]" value="<?= e($target['id']) ?>" class="ram-check-input">
                          <span class="ram-cat-badge sm <?= e($cMeta['class']) ?>" aria-hidden="true">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?= $cMeta['icon'] ?></svg>
                          </span>
                          <span class="ram-check-body">
                            <span class="ram-check-title"><?= e($target['title']) ?></span>
                            <span class="ram-check-cat"><?= e($cCat) ?></span>
                          </span>
                          <span class="ram-check-box" aria-hidden="true">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                              <path d="M20 6L9 17l-5-5"/>
                            </svg>
                          </span>
                        </label>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>

                  <div class="form-group" style="margin-bottom:12px;">
                    <label for="ramNotes" class="form-label">Catatan (opsional)</label>
                    <input type="text" id="ramNotes" name="notes" class="form-control ram-input-sm" maxlength="300" placeholder="Refleksi atau catatan singkat">
                  </div>

                  <button type="submit" class="btn-app-primary btn-app-block" style="min-height:40px;">Simpan catatan harian</button>
                </form>
              </section>
            </div>

            <!-- Tracker Puasa 30 Hari -->
            <section class="dash-card">
              <div class="dash-card-head">
                <h3 class="dash-card-title">Tracker puasa 30 hari</h3>
                <span class="chip <?= $isRamadanNow ? 'chip-gold' : 'chip-neutral' ?>">
                  <?= $isRamadanNow ? 'Aktif · Ramadan ' . e((string) $ramadanYear) . ' H' : 'Pratinjau / Persiapan' ?>
                </span>
              </div>

              <div class="ram-days-grid" role="list" aria-label="Tracker puasa 30 hari">
                <?php for ($d = 1; $d <= 30; $d++): ?>
                  <?php
                    $dayLog = $logsByDay[$d] ?? null;
                    $statusClass = '';
                    $titleAttr = "Hari ke-{$d}: belum dicatat";
                    if ($dayLog !== null) {
                        if ($dayLog['fasting_status'] === 'puasa') {
                            $statusClass = 'is-puasa';
                            $titleAttr = "Hari ke-{$d}: Puasa";
                        } elseif ($dayLog['fasting_status'] === 'haid') {
                            $statusClass = 'is-haid';
                            $titleAttr = "Hari ke-{$d}: Haid";
                        } else {
                            $statusClass = 'is-tidak';
                            $titleAttr = "Hari ke-{$d}: Tidak puasa";
                        }
                    }
                  ?>
                  <button
                    type="button"
                    class="ram-day-pill <?= e($statusClass) ?>"
                    data-day="<?= e((string) $d) ?>"
                    title="<?= e($titleAttr) ?>"
                  ><?= e((string) $d) ?></button>
                <?php endfor; ?>
              </div>

              <div class="ram-legend">
                <span class="ram-legend-item"><span class="ram-swatch"></span>Belum dicatat</span>
                <span class="ram-legend-item"><span class="ram-swatch is-puasa"></span>Puasa (<?= e((string) $puasaCount) ?>)</span>
                <span class="ram-legend-item"><span class="ram-swatch is-haid"></span>Haid (<?= e((string) $haidCount) ?>)</span>
                <span class="ram-legend-item"><span class="ram-swatch is-tidak"></span>Tidak puasa (<?= e((string) $tidakCount) ?>)</span>
              </div>
            </section>
          </div>

          <!-- Kolom Kanan -->
          <div class="ram-col-side">
            <!-- Jadwal Sahur & Berbuka + Target Tilawah -->
            <section class="dash-card">
              <div class="dash-card-head">
                <h3 class="dash-card-title">Sahur &amp; berbuka</h3>
                <span class="chip chip-gold"><?= e($plan['city']) ?></span>
              </div>

              <?php if ($prayerTimes !== null): ?>
                <div class="ram-schedule-grid">
                  <div class="ram-time-box">
                    <div class="ram-time-label">Imsak</div>
                    <div class="ram-time-val"><?= e($prayerTimes['imsak']) ?></div>
                    <?php if ($sahurReminderTime): ?>
                      <div class="ram-time-sub">Sahur: <?= e($sahurReminderTime) ?></div>
                    <?php endif; ?>
                  </div>
                  <div class="ram-time-box">
                    <div class="ram-time-label">Maghrib (Buka)</div>
                    <div class="ram-time-val"><?= e($prayerTimes['maghrib']) ?></div>
                    <?php if ($bukaReminderTime): ?>
                      <div class="ram-time-sub">Pengingat: <?= e($bukaReminderTime) ?></div>
                    <?php endif; ?>
                  </div>
                </div>
              <?php else: ?>
                <div class="empty-state" style="margin-bottom:12px;">
                  <p class="empty-state-title">Jadwal belum tersedia</p>
                  <p class="empty-state-text">Waktu Imsak &amp; Maghrib untuk kota <?= e($plan['city']) ?> belum dapat dimuat dari Aladhan API.</p>
                </div>
              <?php endif; ?>

              <form action="<?= e(app_url('actions/ramadan.php')) ?>" method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_plan">
                <input type="hidden" name="ramadan_year" value="<?= e((string) $ramadanYear) ?>">

                <div class="form-group" style="margin-bottom:10px;">
                  <label for="ramCity" class="form-label">Kota jadwal shalat</label>
                  <input type="text" id="ramCity" name="city" class="form-control ram-input-sm" value="<?= e($plan['city']) ?>" maxlength="60" required>
                </div>

                <div class="ram-form-row" style="margin-bottom:12px;">
                  <div>
                    <label for="sahurOffset" class="form-label">Sahur (mnt sblm Imsak)</label>
                    <input type="number" id="sahurOffset" name="sahur_offset_min" class="form-control ram-input-sm" min="15" max="120" value="<?= e((string) $plan['sahur_offset_min']) ?>">
                  </div>
                  <div>
                    <label for="bukaOffset" class="form-label">Buka (mnt sblm Maghrib)</label>
                    <input type="number" id="bukaOffset" name="buka_offset_min" class="form-control ram-input-sm" min="0" max="60" value="<?= e((string) $plan['buka_offset_min']) ?>">
                  </div>
                </div>

                <div class="form-label" style="margin-bottom:6px;">Target tilawah harian</div>
                <div class="ram-juz-group">
                  <?php foreach ([0.5 => '½ juz', 1.0 => '1 juz', 2.0 => '2 juz'] as $val => $label): ?>
                    <label class="ram-juz-option <?= (float) $plan['tilawah_target_juz'] === (float) $val ? 'is-active' : '' ?>">
                      <input type="radio" name="tilawah_target_juz" value="<?= e((string) $val) ?>" <?= (float) $plan['tilawah_target_juz'] === (float) $val ? 'checked' : '' ?>>
                      <span><?= e($label) ?></span>
                    </label>
                  <?php endforeach; ?>
                </div>

                <div class="ram-metric-box" style="margin-bottom:12px; padding:10px 12px;">
                  <div class="ram-metric-value" id="ramTilawahPages" style="margin-bottom:2px; font-size:1rem;">
                    <?= e((string) $tilawahPages) ?> halaman / hari
                  </div>
                  <div class="ram-metric-label" id="ramTilawahSummary" style="margin-bottom:0; font-weight:500;">
                    Perkiraan khatam 1x dalam <?= e((string) $tilawahDays) ?> hari.
                  </div>
                </div>

                <button type="submit" class="btn-app-secondary btn-app-block" style="min-height:40px;">Simpan pengaturan</button>
              </form>
            </section>

            <!-- Pengaturan Pengingat (Toggle) -->
            <section class="dash-card">
              <div class="dash-card-head">
                <h3 class="dash-card-title">Pengaturan pengingat</h3>
                <span class="card-icon-badge is-gold" aria-hidden="true">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/>
                    <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                  </svg>
                </span>
              </div>

              <div class="ram-reminder-list">
                <?php foreach ($reminderItems as $item): ?>
                  <?php $isChecked = !empty($plan['reminders'][$item['key']]); ?>
                  <form action="<?= e(app_url('actions/ramadan.php')) ?>" method="POST" class="ram-reminder-row">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_reminder">
                    <input type="hidden" name="ramadan_year" value="<?= e((string) $ramadanYear) ?>">
                    <input type="hidden" name="reminder_key" value="<?= e($item['key']) ?>">
                    <input type="hidden" name="reminder_value" value="<?= $isChecked ? '0' : '1' ?>">

                    <div>
                      <div class="ram-reminder-title"><?= e($item['title']) ?></div>
                      <div class="ram-reminder-sub"><?= e($item['sub']) ?></div>
                    </div>

                    <label class="ram-switch" aria-label="Aktifkan pengingat <?= e($item['title']) ?>">
                      <input type="checkbox" <?= $isChecked ? 'checked' : '' ?> data-reminder-toggle>
                      <span class="ram-slider"></span>
                    </label>
                  </form>
                <?php endforeach; ?>
              </div>
            </section>
          </div>
        </div>

        <!-- Riwayat Pencatatan Ibadah Ramadan -->
        <section class="dash-card" style="margin-top:20px;">
          <div class="dash-card-head">
            <h3 class="dash-card-title">Riwayat pencatatan ibadah Ramadan</h3>
            <span class="chip chip-neutral"><?= e((string) count($logs)) ?> catatan</span>
          </div>

          <?php if (!empty($logs)): ?>
            <div class="ram-table-wrap">
              <table class="ram-table">
                <thead>
                  <tr>
                    <th>Hari</th>
                    <th>Tanggal</th>
                    <th>Status puasa</th>
                    <th>Target selesai</th>
                    <th>Catatan</th>
                    <th style="width:48px;">Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($logs as $log): ?>
                    <?php
                      $badgeClass = 'chip-neutral';
                      $statusLabel = 'Tidak puasa';
                      if ($log['fasting_status'] === 'puasa') {
                          $badgeClass = 'chip-dark';
                          $statusLabel = 'Puasa';
                      } elseif ($log['fasting_status'] === 'haid') {
                          $badgeClass = 'chip-rose';
                          $statusLabel = 'Haid';
                      }
                    ?>
                    <tr>
                      <td><strong>Hari ke-<?= e((string) $log['day_number']) ?></strong></td>
                      <td><?= e(format_tanggal_indonesia($log['date'])) ?></td>
                      <td><span class="chip <?= e($badgeClass) ?>"><?= e($statusLabel) ?></span></td>
                      <td>
                        <?= $totalTargets > 0
                            ? e((string) count($log['completed_targets'])) . ' / ' . e((string) $totalTargets)
                            : e((string) count($log['completed_targets'])) ?>
                      </td>
                      <td><?= $log['notes'] !== '' ? e($log['notes']) : '<span class="text-caption">&mdash;</span>' ?></td>
                      <td>
                        <form action="<?= e(app_url('actions/ramadan.php')) ?>" method="POST" data-confirm="Hapus catatan hari ke-<?= e((string) $log['day_number']) ?>?">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="delete_daily_log">
                          <input type="hidden" name="ramadan_year" value="<?= e((string) $ramadanYear) ?>">
                          <input type="hidden" name="log_id" value="<?= e($log['id']) ?>">
                          <button type="submit" class="ram-btn-del" title="Hapus catatan" aria-label="Hapus catatan">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                              <path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/>
                            </svg>
                          </button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php else: ?>
            <div class="empty-state" style="margin-bottom:0;">
              <p class="empty-state-title">Belum ada riwayat catatan Ramadan</p>
              <p class="empty-state-text">Gunakan form Checklist Harian atau klik salah satu kotak hari (1&ndash;30) untuk mulai mencatat ibadahmu.</p>
            </div>
          <?php endif; ?>
        </section>
      </main>

      <?php include dirname(__DIR__) . '/includes/footer.php'; ?>
    </div>
  </div>

  <script src="<?= e(app_url('assets/js/app.js')) ?>" defer></script>
  <script>
  window.ramadanLogs = <?= json_encode($logsByDay, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  </script>
  <script src="<?= e(app_url('assets/js/ramadan.js')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/js/ramadan.js')) ?>" defer></script>
</body>
</html>
