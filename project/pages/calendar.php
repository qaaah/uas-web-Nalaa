<?php
/**
 * Halaman Islamic Calendar (Kalender Hijriah & Masehi)
 * Menggunakan kembali service Aladhan API dari services/aladhan.php.
 * Tidak membuat data Hijriah palsu apabila API gagal diakses.
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/services/aladhan.php';

require_login();

$tz = new DateTimeZone(NALAA_TIMEZONE);
$today = aladhan_jakarta_now();
$todayYmd = $today->format('Y-m-d');

// Ambil & validasi parameter bulan/tahun dari URL
$reqMonth = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT);
$reqYear = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT);

$month = ($reqMonth !== false && $reqMonth !== null && $reqMonth >= 1 && $reqMonth <= 12)
    ? $reqMonth
    : (int) $today->format('n');

$year = ($reqYear !== false && $reqYear !== null && $reqYear >= 1900 && $reqYear <= 2100)
    ? $reqYear
    : (int) $today->format('Y');

$firstDayOfMonth = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), $tz);
$daysInMonth = (int) $firstDayOfMonth->format('t');
// 0 = Minggu ... 6 = Sabtu (sesuai wireframe MIN–SAB)
$startWeekday = (int) $firstDayOfMonth->format('w');

// Navigasi bulan sebelumnya & berikutnya (aman melewati batas tahun)
$prevDate = $firstDayOfMonth->modify('-1 month');
$nextDate = $firstDayOfMonth->modify('+1 month');
$prevUrl = app_url('pages/calendar.php?month=' . $prevDate->format('n') . '&year=' . $prevDate->format('Y'));
$nextUrl = app_url('pages/calendar.php?month=' . $nextDate->format('n') . '&year=' . $nextDate->format('Y'));
$todayUrl = app_url('pages/calendar.php');

$namaBulanMasehi = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
];
$monthTitle = ($namaBulanMasehi[$month] ?? $firstDayOfMonth->format('F')) . ' ' . $year;

$userSettings = current_user_settings();
$hijriOffset = $userSettings['hijri_offset'];

// Ambil data kalender Hijriah bulanan dari Aladhan API (dengan koreksi Settings)
$monthMap = aladhan_get_month_calendar($month, $year);
$apiAvailable = is_array($monthMap) && !empty($monthMap);

// Susun rentang bulan Hijriah (contoh: Rajab – Sya'ban 1448 H)
$hijriRangeLabel = '';
if ($apiAvailable) {
    $firstHijri = aladhan_get_date_hijri($firstDayOfMonth, $hijriOffset);
    $lastHijri = aladhan_get_date_hijri($firstDayOfMonth->modify('last day of this month'), $hijriOffset);

    if ($firstHijri && $lastHijri) {
        if ($firstHijri['hijri_month'] === $lastHijri['hijri_month'] && $firstHijri['hijri_year'] === $lastHijri['hijri_year']) {
            $hijriRangeLabel = $firstHijri['hijri_month_name'] . ' ' . $firstHijri['hijri_year'] . ' H';
        } elseif ($firstHijri['hijri_year'] === $lastHijri['hijri_year']) {
            $hijriRangeLabel = $firstHijri['hijri_month_name'] . ' – ' . $lastHijri['hijri_month_name'] . ' ' . $firstHijri['hijri_year'] . ' H';
        } else {
            $hijriRangeLabel = $firstHijri['hijri_month_name'] . ' ' . $firstHijri['hijri_year']
                . ' – ' . $lastHijri['hijri_month_name'] . ' ' . $lastHijri['hijri_year'] . ' H';
        }
    }
}

// Tanggal terpilih default: hari ini jika sedang di bulan berjalan, atau tanggal 1
$defaultSelectedYmd = ($month === (int) $today->format('n') && $year === (int) $today->format('Y'))
    ? $todayYmd
    : $firstDayOfMonth->format('Y-m-d');

// Ambil event Islami mendatang (dari service yang sudah ada + koreksi Settings)
$upcomingEvents = aladhan_get_upcoming_events(4, $hijriOffset);

// Data hari untuk panel detail awal
$selectedDayData = null;
$calendarCells = [];

for ($dayNum = 1; $dayNum <= $daysInMonth; $dayNum++) {
    $ymd = sprintf('%04d-%02d-%02d', $year, $month, $dayNum);
    $dayDt = new DateTimeImmutable($ymd, $tz);
    $hijriInfo = $apiAvailable ? aladhan_get_date_hijri($dayDt, $hijriOffset) : null;

    $fasting = [];
    $majorEvent = null;
    $hijriDay = null;
    $hijriLabel = '';
    $isMonthStart = false;

    if ($hijriInfo !== null) {
        $hijriDay = $hijriInfo['hijri_day'];
        $hijriLabel = $hijriInfo['hijri_label'];
        $isMonthStart = ($hijriDay === 1);
        $fasting = aladhan_identify_sunnah_fasting($ymd, $hijriInfo['hijri_day'], $hijriInfo['hijri_month']);
        $majorEvent = aladhan_major_event_name($hijriInfo['hijri_day'], $hijriInfo['hijri_month']);
    }

    // Siapkan deskripsi ringkas Bahasa Indonesia
    $notes = [];
    if ($majorEvent !== null) {
        $notes[] = 'Hari besar Islam: ' . $majorEvent . '.';
    }
    if ($isMonthStart && $hijriInfo !== null) {
        $notes[] = 'Awal bulan ' . $hijriInfo['hijri_month_name'] . ' ' . $hijriInfo['hijri_year'] . ' H.';
    }
    if (!empty($fasting)) {
        $fastingLabels = array_column($fasting, 'label');
        if (count($fastingLabels) > 1) {
            $notes[] = 'Bertepatan dengan ' . implode(' dan ', $fastingLabels) . '.';
        } else {
            $notes[] = 'Dianjurkan untuk melaksanakan ' . $fastingLabels[0] . '.';
        }
    }
    if ($hijriInfo !== null && $hijriInfo['hijri_month'] === 9) {
        $notes[] = 'Bulan Ramadan — puasa wajib bagi muslimah yang tidak berhalangan.';
    }
    $noteText = !empty($notes)
        ? implode(' ', $notes)
        : ($apiAvailable ? 'Tidak ada penanda puasa sunnah atau hari besar khusus pada tanggal ini.' : 'Detail Hijriah belum tersedia karena Aladhan API tidak dapat diakses.');

    $cellData = [
        'date' => $ymd,
        'day_num' => $dayNum,
        'label_id' => format_tanggal_indonesia($ymd),
        'is_today' => $ymd === $todayYmd,
        'is_selected' => $ymd === $defaultSelectedYmd,
        'hijri_day' => $hijriDay,
        'hijri_label' => $hijriLabel,
        'is_month_start' => $isMonthStart,
        'major_event' => $majorEvent,
        'fasting' => $fasting,
        'note' => $noteText,
    ];

    $calendarCells[] = $cellData;
    if ($cellData['is_selected']) {
        $selectedDayData = $cellData;
    }
}

$activeMenu = 'calendar';
$pageTitle = 'Islamic Calendar';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= e(app_url('assets/images/nalaa-logo.png')) ?>?v=1">
  <link rel="apple-touch-icon" sizes="180x180" href="<?= e(app_url('assets/images/nalaa-logo.png')) ?>?v=1">
  <title>Islamic Calendar — Nalaa</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/style.css')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/components.css')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/components.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/animations.css')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/animations.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/dashboard.css')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/dashboard.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/notif.css')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/notif.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/calendar.css')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/calendar.css')) ?>">
</head>
<body class="app-body">
  <div class="app-shell">
    <?php include dirname(__DIR__) . '/includes/sidebar.php'; ?>

    <div class="app-main">
      <?php include dirname(__DIR__) . '/includes/topbar.php'; ?>

      <main class="app-content">
        <div class="cal-layout">
          <!-- Kolom Kiri: Kalender Bulanan -->
          <section class="dash-card cal-card" aria-label="Kalender Hijriah dan Masehi">
            <!-- Overlay Loading saat berpindah bulan -->
            <div class="cal-loading" id="calLoading" aria-hidden="true">
              <div class="cal-spinner"></div>
              <span>Memuat kalender Hijriah&hellip;</span>
            </div>

            <!-- Header Navigasi Bulan -->
            <div class="cal-header">
              <div>
                <h2 class="cal-month-title"><?= e($monthTitle) ?></h2>
                <p class="cal-hijri-range">
                  <?= $hijriRangeLabel !== '' ? e($hijriRangeLabel) : 'Data Hijriah belum tersedia' ?>
                </p>
              </div>

              <div class="cal-nav-controls">
                <a href="<?= e($todayUrl) ?>" class="btn-app-secondary cal-btn-today" data-cal-nav>Hari ini</a>
                <a href="<?= e($prevUrl) ?>" class="cal-nav-btn" aria-label="Bulan sebelumnya" title="Bulan sebelumnya" data-cal-nav>
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M15 18l-6-6 6-6"/>
                  </svg>
                </a>
                <a href="<?= e($nextUrl) ?>" class="cal-nav-btn" aria-label="Bulan berikutnya" title="Bulan berikutnya" data-cal-nav>
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M9 18l6-6-6-6"/>
                  </svg>
                </a>
              </div>
            </div>

            <!-- Legenda Warna Kalender -->
            <div class="cal-legend" aria-label="Legenda penanda kalender">
              <span class="cal-legend-item"><span class="cal-dot is-gold"></span>Hari besar Islam</span>
              <span class="cal-legend-item"><span class="cal-dot is-special"></span>Arafah / Asyura</span>
              <span class="cal-legend-item"><span class="cal-dot is-ayyamul"></span>Ayyamul Bidh</span>
              <span class="cal-legend-item"><span class="cal-dot is-sunnah-ring"></span>Senin / Kamis</span>
              <span class="cal-legend-item"><span class="cal-dot is-today-badge"></span>Hari ini</span>
            </div>

            <?php if (!$apiAvailable): ?>
              <!-- Error State jika API gagal (tanpa tanggal Hijriah palsu) -->
              <div class="cal-error-banner" role="alert">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <circle cx="12" cy="12" r="9"/>
                  <path d="M12 8v4M12 16h.01"/>
                </svg>
                <div class="cal-error-text">
                  <strong>Data Hijriah belum dapat dimuat dari Aladhan API.</strong>
                  <span>Kalender Masehi tetap ditampilkan tanpa tanggal Hijriah agar tidak menampilkan data yang tidak valid.</span>
                </div>
                <a href="<?= e(app_url('pages/calendar.php?month=' . $month . '&year=' . $year)) ?>" class="btn-app-secondary cal-retry-btn" data-cal-nav>Coba lagi</a>
              </div>
            <?php endif; ?>

            <!-- Header Nama Hari -->
            <div class="cal-weekdays" aria-hidden="true">
              <span>Min</span>
              <span>Sen</span>
              <span>Sel</span>
              <span>Rab</span>
              <span>Kam</span>
              <span>Jum</span>
              <span>Sab</span>
            </div>

            <!-- Grid Tanggal -->
            <div class="cal-grid" role="grid" aria-label="Tanggal <?= e($monthTitle) ?>">
              <?php for ($empty = 0; $empty < $startWeekday; $empty++): ?>
                <div class="cal-cell is-empty" aria-hidden="true"></div>
              <?php endfor; ?>

              <?php foreach ($calendarCells as $cell): ?>
                <?php
                  $fastingKeys = array_column($cell['fasting'], 'key');
                  $hasMajor = $cell['major_event'] !== null;
                  $hasSpecial = in_array('arafah', $fastingKeys, true) || in_array('asyura', $fastingKeys, true);
                  $hasAyyamul = in_array('ayyamul_bidh', $fastingKeys, true);
                  $hasSeninKamis = in_array('senin', $fastingKeys, true) || in_array('kamis', $fastingKeys, true);

                  $cellClasses = ['cal-cell'];
                  if ($cell['is_today']) {
                      $cellClasses[] = 'is-today';
                  }
                  if ($cell['is_selected']) {
                      $cellClasses[] = 'is-selected';
                  }
                  if ($hasMajor) {
                      $cellClasses[] = 'has-major';
                  }
                ?>
                <button
                  type="button"
                  class="<?= e(implode(' ', $cellClasses)) ?>"
                  aria-pressed="<?= $cell['is_selected'] ? 'true' : 'false' ?>"
                  data-date="<?= e($cell['date']) ?>"
                  data-label-id="<?= e($cell['label_id']) ?>"
                  data-hijri="<?= e($cell['hijri_label']) ?>"
                  data-major="<?= e($cell['major_event'] ?? '') ?>"
                  data-month-start="<?= $cell['is_month_start'] ? '1' : '0' ?>"
                  data-fasting="<?= e(json_encode($cell['fasting'], JSON_UNESCAPED_UNICODE)) ?>"
                  data-note="<?= e($cell['note']) ?>"
                  data-is-today="<?= $cell['is_today'] ? '1' : '0' ?>"
                >
                  <?php if ($cell['hijri_day'] !== null): ?>
                    <span class="cal-h-day"><?= e((string) $cell['hijri_day']) ?> H</span>
                  <?php endif; ?>

                  <span class="cal-g-day"><?= e((string) $cell['day_num']) ?></span>

                  <div class="cal-cell-bottom">
                    <div class="cal-dots" aria-hidden="true">
                      <?php if ($hasMajor): ?>
                        <span class="cal-dot is-gold"></span>
                      <?php endif; ?>
                      <?php if ($hasSpecial): ?>
                        <span class="cal-dot is-special"></span>
                      <?php endif; ?>
                      <?php if ($hasAyyamul): ?>
                        <span class="cal-dot is-ayyamul"></span>
                      <?php endif; ?>
                      <?php if ($hasSeninKamis): ?>
                        <span class="cal-dot is-sunnah-ring"></span>
                      <?php endif; ?>
                    </div>
                    <?php if ($cell['is_month_start']): ?>
                      <span class="cal-month-tag">Awal bulan</span>
                    <?php endif; ?>
                  </div>
                </button>
              <?php endforeach; ?>
            </div>

            <p class="cal-footnote">
              Tanggal Hijriah bersumber dari <strong>Aladhan API</strong> (zona waktu Asia/Jakarta). Tanggal resmi dapat berbeda mengikuti penetapan pemerintah.
            </p>
          </section>

          <!-- Kolom Kanan: Detail Tanggal Terpilih & Upcoming Events -->
          <div class="cal-side">
            <!-- Panel Detail Tanggal Terpilih -->
            <section class="dash-card cal-detail-card" aria-live="polite">
              <div class="cal-detail-kicker">Tanggal terpilih</div>
              <h3 class="cal-detail-title" id="calDetailDate">
                <?= e($selectedDayData['label_id'] ?? format_tanggal_indonesia($defaultSelectedYmd)) ?>
              </h3>

              <div class="dash-chips" id="calDetailChips">
                <?php if (!empty($selectedDayData['hijri_label'])): ?>
                  <span class="chip chip-gold"><?= e($selectedDayData['hijri_label']) ?></span>
                <?php else: ?>
                  <span class="chip chip-neutral">Tanggal Hijriah belum tersedia</span>
                <?php endif; ?>

                <?php if (!empty($selectedDayData['is_today'])): ?>
                  <span class="chip chip-dark">Hari ini</span>
                <?php endif; ?>

                <?php if (!empty($selectedDayData['major_event'])): ?>
                  <span class="chip chip-gold"><?= e($selectedDayData['major_event']) ?></span>
                <?php endif; ?>

                <?php if (!empty($selectedDayData['fasting'])): ?>
                  <?php foreach ($selectedDayData['fasting'] as $fItem): ?>
                    <span class="chip chip-blue"><?= e($fItem['label']) ?></span>
                  <?php endforeach; ?>
                <?php endif; ?>
              </div>

              <p class="cal-detail-note" id="calDetailNote">
                <?= e($selectedDayData['note'] ?? '') ?>
              </p>

              <div class="cal-detail-actions">
                <a href="<?= e(app_url('pages/ibadah.php')) ?>" class="btn-app-primary btn-app-block">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/>
                  </svg>
                  Buka Ibadah Tracker
                </a>
                <a href="<?= e(app_url('pages/menstrual.php')) ?>" class="btn-app-secondary btn-app-block">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 3s6.5 7 6.5 11.5a6.5 6.5 0 0 1-13 0C5.5 10 12 3 12 3z"/>
                  </svg>
                  Catat siklus di tanggal ini
                </a>
              </div>
            </section>

            <!-- Upcoming Islamic Events -->
            <section class="dash-card">
              <div class="dash-card-head">
                <h3 class="dash-card-title">Upcoming Islamic Events</h3>
              </div>

              <?php if (!empty($upcomingEvents)): ?>
                <div class="event-list">
                  <?php foreach ($upcomingEvents as $event): ?>
                    <?php $isMajor = $event['category'] === 'major'; ?>
                    <div class="event-item">
                      <span class="card-icon-badge <?= $isMajor ? 'is-gold' : '' ?>" aria-hidden="true">
                        <?php if ($isMajor): ?>
                          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 12.79A9 9 0 1 1 11.21 3a7 7 0 0 0 9.79 9.79z"/>
                          </svg>
                        <?php else: ?>
                          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="4" width="18" height="17" rx="3"/>
                            <path d="M16 2v4M8 2v4M3 9.5h18"/>
                          </svg>
                        <?php endif; ?>
                      </span>

                      <div class="event-body">
                        <div class="event-title"><?= e($event['title']) ?></div>
                        <div class="event-meta"><?= e($event['date_short']) ?> &middot; <?= e($event['hijri_label']) ?></div>
                      </div>

                      <span class="chip <?= $event['days_until'] <= 1 ? 'chip-gold' : 'chip-neutral' ?>">
                        <?= e($event['countdown_label']) ?>
                      </span>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php else: ?>
                <div class="empty-state" style="margin-bottom:0;">
                  <div class="empty-state-icon is-gold" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                      <path d="M21 12.79A9 9 0 1 1 11.21 3a7 7 0 0 0 9.79 9.79z"/>
                    </svg>
                  </div>
                  <p class="empty-state-title">Event Islami belum tersedia</p>
                  <p class="empty-state-text">Data hari besar Islam dari Aladhan API belum dapat dimuat saat ini.</p>
                </div>
              <?php endif; ?>
            </section>
          </div>
        </div>
      </main>

      <?php include dirname(__DIR__) . '/includes/footer.php'; ?>
    </div>
  </div>

  <script src="<?= e(app_url('assets/js/app.js')) ?>" defer></script>
  <script src="<?= e(app_url('assets/js/calendar.js')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/js/calendar.js')) ?>" defer></script>
</body>
</html>
