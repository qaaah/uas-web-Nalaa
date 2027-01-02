<?php
/**
 * Halaman Dashboard — Tahap 2 (Integrasi Aladhan API)
 * Menampilkan tanggal Hijriah, kalender 7 hari, event Islam terdekat,
 * pengingat puasa sunnah, dan countdown Ramadan dari Aladhan API.
 * Kartu ibadah terhubung ke Ibadah Tracker; kartu siklus ke Menstrual Cycle; ke Qadha Tracker.
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/services/aladhan.php';
require_once dirname(__DIR__) . '/services/ibadah.php';
require_once dirname(__DIR__) . '/services/cycle.php';
require_once dirname(__DIR__) . '/services/qadha.php';

require_login();

$user = current_user();
$flash = get_flash();

$todayDate = aladhan_jakarta_now();
$todayLabel = format_tanggal_indonesia($todayDate->format('Y-m-d'));

$userSettings = current_user_settings();
$hijriOffset = $userSettings['hijri_offset'];

// Ambil data kalender Hijriah dari Aladhan API (zona waktu Asia/Jakarta + koreksi Settings)
$todayHijri = aladhan_get_today_hijri($hijriOffset);
$weekDays = aladhan_get_week_hijri($hijriOffset);
$upcomingEvents = aladhan_get_upcoming_events(3, $hijriOffset);
$fastingReminders = aladhan_get_fasting_reminders(14, 3, $hijriOffset);
$ramadanCountdown = aladhan_get_ramadan_countdown($hijriOffset);

// Ringkasan dari modul Ibadah Tracker (null jika database bermasalah)
$ibadah = null;
try {
    $ibadah = ibadah_ringkasan_dashboard(current_user_object_id());
} catch (\Throwable $e) {
    error_log('Dashboard ibadah: ' . $e->getMessage());
}

// Ringkasan dari modul Menstrual Cycle
$siklus = null;
try {
    $siklus = cycle_summary(cycle_all(current_user_object_id()));
} catch (\Throwable $e) {
    error_log('Dashboard siklus: ' . $e->getMessage());
}

// Ringkasan dari modul Qadha Tracker
$qadha = null;
try {
    cycle_sync_qadha(current_user_object_id());
    $qadha = qadha_summary(qadha_debts(current_user_object_id()), qadha_logs(current_user_object_id()));
} catch (\Throwable $e) {
    error_log('Dashboard qadha: ' . $e->getMessage());
}

// Susun ringkasan sapaan hero secara dinamis
$heroSummary = 'Selamat datang di ruang perencana ibadahmu.';
if (!empty($fastingReminders)) {
    $firstFasting = $fastingReminders[0];
    if ($firstFasting['days_until'] === 0) {
        $heroSummary = 'Hari ini terdapat ' . $firstFasting['title'] . '. Semoga ibadahmu lancar dan penuh keberkahan.';
    } elseif ($firstFasting['days_until'] === 1) {
        $heroSummary = 'Besok ada ' . $firstFasting['title'] . ', jangan lupa siapkan niat dan sahur.';
    } else {
        $heroSummary = 'Pengingat terdekat: ' . $firstFasting['title'] . ' (' . $firstFasting['date_short'] . ').';
    }
} elseif ($todayHijri === null) {
    $heroSummary = 'Data kalender Hijriah sedang tidak dapat dimuat. Silakan coba muat ulang beberapa saat lagi.';
}

// Variabel untuk komponen reusable sidebar & topbar
$activeMenu = 'dashboard';
$pageTitle = 'Dashboard';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= e(app_url('assets/images/nalaa-logo.png')) ?>?v=1">
  <link rel="apple-touch-icon" sizes="180x180" href="<?= e(app_url('assets/images/nalaa-logo.png')) ?>?v=1">
  <title>Dashboard — Nalaa</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/style.css')) ?>?v=<?= e(filemtime(dirname(__DIR__) . '/assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/components.css')) ?>?v=<?= e(filemtime(dirname(__DIR__) . '/assets/css/components.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/animations.css')) ?>?v=<?= e(filemtime(dirname(__DIR__) . '/assets/css/animations.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/dashboard.css')) ?>?v=<?= e(filemtime(dirname(__DIR__) . '/assets/css/dashboard.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/notif.css')) ?>?v=<?= e(filemtime(dirname(__DIR__) . '/assets/css/notif.css')) ?>">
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

        <div class="dash-grid">
          <!-- Kolom Kiri & Tengah -->
          <div class="dash-col-main">
            <!-- Hero Greeting Card -->
            <section class="dash-card dash-hero">
              <h2 class="dash-hero-title">Assalamu'alaikum, <?= e($user['name']) ?></h2>

              <div class="dash-chips">
                <span class="chip chip-dark"><?= e($todayLabel) ?></span>
                <?php if ($todayHijri !== null): ?>
                  <span class="chip chip-gold"><?= e($todayHijri['hijri_label']) ?></span>
                <?php else: ?>
                  <span class="chip chip-neutral">Tanggal Hijriah belum tersedia</span>
                <?php endif; ?>
              </div>

              <p class="dash-hero-desc">
                <?= e($heroSummary) ?>
              </p>

              <div class="dash-hero-actions">
                <a href="<?= e(app_url('pages/calendar.php')) ?>" class="btn-app-primary">Buka kalender</a>
                <a href="<?= e(app_url('pages/ibadah.php')) ?>" class="btn-app-secondary">Catat ibadah</a>
              </div>

              <div class="week-strip-label">Minggu Ini &middot; Masehi &amp; Hijriyah</div>

              <?php if (is_array($weekDays) && !empty($weekDays)): ?>
                <div class="week-strip" role="list" aria-label="Kalender 7 hari minggu berjalan">
                  <?php foreach ($weekDays as $day): ?>
                    <?php
                      $hasFasting = !empty($day['fasting']);
                      $hasMajorEvent = !empty($day['major_event']);
                      $titleParts = [$day['date'], $day['hijri_label']];
                      if ($hasMajorEvent) {
                          $titleParts[] = $day['major_event'];
                      }
                      if ($hasFasting) {
                          $titleParts[] = implode(', ', array_column($day['fasting'], 'label'));
                      }
                    ?>
                    <div
                      class="week-day <?= $day['is_today'] ? 'is-today' : '' ?>"
                      role="listitem"
                      title="<?= e(implode(' · ', $titleParts)) ?>"
                    >
                      <div class="week-day-top">
                        <span class="week-day-name"><?= e($day['day_short']) ?></span>
                        <span class="week-day-hijri"><?= e((string) $day['hijri_day']) ?> H</span>
                      </div>
                      <span class="week-day-num"><?= e((string) $day['day_num']) ?></span>
                      <span class="week-day-dots" aria-hidden="true">
                        <?php if ($hasMajorEvent): ?>
                          <span class="week-dot is-gold"></span>
                        <?php endif; ?>
                        <?php if ($hasFasting): ?>
                          <span class="week-dot"></span>
                        <?php endif; ?>
                      </span>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php else: ?>
                <div class="week-strip-empty">
                  Kalender 7 hari Masehi &amp; Hijriyah sedang tidak dapat dimuat dari Aladhan API. Periksa koneksi internet lalu muat ulang halaman.
                </div>
              <?php endif; ?>
            </section>

            <!-- Baris 2: Status Siklus & Sisa Utang Puasa (Empty State Modul Anggota Lain) -->
            <div class="dash-subgrid">
              <section class="dash-card">
                <div class="dash-card-head">
                  <h3 class="dash-card-title">Status siklus</h3>
                  <span class="card-icon-badge is-rose" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                      <path d="M12 3s6.5 7 6.5 11.5a6.5 6.5 0 0 1-13 0C5.5 10 12 3 12 3z"/>
                    </svg>
                  </span>
                </div>

                <?php if ($siklus !== null && $siklus['terakhir'] !== null): ?>
                  <p class="event-title">Hari ke-<?= $siklus['hari_ke'] ?> <?= $siklus['sedang_haid'] ? '· sedang haid' : 'dalam siklus' ?></p>
                  <p class="event-meta" style="margin-bottom:12px;">
                    <?= $siklus['berikutnya'] ? 'Perkiraan haid berikutnya ± ' . e(aladhan_short_gregorian_id($siklus['berikutnya'])) : 'Estimasi muncul setelah minimal ' . CYCLE_MIN_CATATAN . ' haid tercatat.' ?>
                  </p>
                <?php else: ?>
                  <div class="empty-state">
                    <p class="empty-state-title">Belum ada catatan siklus</p>
                    <p class="empty-state-text">Catat haid pertamamu di Menstrual Cycle.</p>
                  </div>
                <?php endif; ?>

                <a href="<?= e(app_url('pages/menstrual.php')) ?>" class="btn-app-rose btn-app-block">Catat haid</a>
              </section>

              <section class="dash-card">
                <div class="dash-card-head">
                  <h3 class="dash-card-title">Sisa utang puasa</h3>
                  <a href="<?= e(app_url('pages/qadha.php')) ?>" class="dash-card-link">Detail &rsaquo;</a>
                </div>

                <?php if ($qadha !== null && $qadha['total'] > 0): ?>
                  <p class="event-title"><?= $qadha['sisa'] ?> hari tersisa</p>
                  <p class="event-meta" style="margin-bottom:12px;"><?= $qadha['bayar'] ?> dari <?= $qadha['total'] ?> hari sudah diqadha (<?= $qadha['persen'] ?>%)</p>
                <?php else: ?>
                  <div class="empty-state">
                    <p class="empty-state-title">Belum ada catatan qadha</p>
                    <p class="empty-state-text">Catat utang puasamu di Qadha Tracker.</p>
                  </div>
                <?php endif; ?>

                <a href="<?= e(app_url('pages/qadha.php')) ?>" class="btn-app-primary btn-app-block">+ Catat qadha</a>
              </section>
            </div>

            <!-- Baris 3: Upcoming Islamic Events & Pengingat Puasa Sunnah -->
            <div class="dash-subgrid">
              <section class="dash-card">
                <div class="dash-card-head">
                  <h3 class="dash-card-title">Upcoming Islamic Events</h3>
                  <a href="<?= e(app_url('pages/calendar.php')) ?>" class="dash-card-link">Kalender &rsaquo;</a>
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

              <section class="dash-card">
                <div class="dash-card-head">
                  <h3 class="dash-card-title">Pengingat penting</h3>
                  <a href="#" class="dash-card-link" aria-disabled="true">Semua &rsaquo;</a>
                </div>

                <?php if (!empty($fastingReminders)): ?>
                  <div class="event-list">
                    <?php foreach ($fastingReminders as $reminder): ?>
                      <div class="event-item">
                        <span class="card-icon-badge is-gold" aria-hidden="true">
                          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/>
                            <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                          </svg>
                        </span>

                        <div class="event-body">
                          <div class="event-title"><?= e($reminder['title']) ?></div>
                          <div class="event-meta"><?= e($reminder['date_short']) ?> &middot; <?= e($reminder['note']) ?></div>
                        </div>

                        <span class="chip <?= $reminder['days_until'] <= 1 ? 'chip-gold' : 'chip-blue' ?>">
                          <?= e($reminder['countdown_label']) ?>
                        </span>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php else: ?>
                  <div class="empty-state" style="margin-bottom:0;">
                    <div class="empty-state-icon is-gold" aria-hidden="true">
                      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/>
                        <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                      </svg>
                    </div>
                    <p class="empty-state-title">Belum ada pengingat</p>
                    <p class="empty-state-text">Pengingat puasa sunnah (Senin/Kamis, Ayyamul Bidh, Arafah, Asyura) belum tersedia saat ini.</p>
                  </div>
                <?php endif; ?>
              </section>
            </div>
          </div>

          <!-- Kolom Kanan -->
          <div class="dash-col-side">
            <!-- Ibadah Hari Ini (dari Ibadah Tracker) -->
            <section class="dash-card">
              <div class="dash-card-head">
                <h3 class="dash-card-title">Ibadah hari ini</h3>
                <a href="<?= e(app_url('pages/ibadah.php')) ?>" class="dash-card-link">Buka tracker &rsaquo;</a>
              </div>

              <?php if ($ibadah !== null): ?>
                <p class="event-title"><?= $ibadah['hari']['persen'] ?>% selesai</p>
                <p class="event-meta"><?= $ibadah['hari']['selesai'] ?> dari <?= $ibadah['hari']['total'] ?> ibadah hari ini</p>
                <div class="event-list" style="margin:12px 0;">
                  <?php foreach ($ibadah['hari']['grup'] as $grup): ?>
                    <div class="event-item">
                      <div class="event-body"><div class="event-title"><?= e($grup['label']) ?></div></div>
                      <span class="chip chip-neutral"><?= $grup['dijeda'] ? 'Dijeda' : e($grup['selesai'] . '/' . $grup['total']) ?></span>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php else: ?>
                <div class="empty-state">
                  <p class="empty-state-title">Data ibadah belum dapat dimuat</p>
                  <p class="empty-state-text">Pastikan layanan MongoDB aktif, lalu muat ulang halaman.</p>
                </div>
              <?php endif; ?>

              <a href="<?= e(app_url('pages/ibadah.php')) ?>" class="btn-app-secondary btn-app-block">Catat ibadah</a>
            </section>

            <!-- Konsistensi 7 Hari + Countdown Ramadan -->
            <section class="dash-card">
              <div class="dash-card-head">
                <h3 class="dash-card-title">Konsistensi 7 hari</h3>
                <span class="chip chip-blue"><?= $ibadah !== null ? 'Rata-rata ' . $ibadah['minggu']['rata'] . '%' : 'Belum ada data' ?></span>
              </div>

              <?php if ($ibadah !== null): ?>
                <div style="display:flex; align-items:flex-end; gap:8px; margin-bottom:12px; text-align:center;">
                  <?php foreach ($ibadah['minggu']['data'] as $d): ?>
                    <div style="flex:1;" title="<?= $d['persen'] ?>%">
                      <div style="height:60px; display:flex; align-items:flex-end;">
                        <div style="width:100%; height:<?= max(4, $d['persen']) ?>%; border-radius:6px; background:var(--app-muted-blue);"></div>
                      </div>
                      <div class="event-meta"><?= e(aladhan_short_day_name_id($d['date'])) ?></div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>

              <?php if ($ramadanCountdown !== null): ?>
                <div class="ramadan-strip">
                  <span class="card-icon-badge is-gold" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                      <path d="M21 12.79A9 9 0 1 1 11.21 3a7 7 0 0 0 9.79 9.79z"/>
                    </svg>
                  </span>
                  <div>
                    <?php if ($ramadanCountdown['is_ramadan']): ?>
                      <div class="ramadan-strip-title">Sedang bulan Ramadan <?= e((string) $ramadanCountdown['hijri_year']) ?> H</div>
                      <div class="ramadan-strip-sub">Semoga ibadah puasamu diberi kelancaran dan keberkahan.</div>
                    <?php else: ?>
                      <div class="ramadan-strip-title">Ramadan <?= e((string) $ramadanCountdown['hijri_year']) ?> H &plusmn; <?= e((string) $ramadanCountdown['days_until']) ?> hari lagi</div>
                      <div class="ramadan-strip-sub">
                        Perkiraan <?= e($ramadanCountdown['gregorian_label']) ?>. Tanggal resmi mengikuti penetapan pemerintah.
                      </div>
                    <?php endif; ?>
                  </div>
                </div>
              <?php else: ?>
                <div class="empty-state" style="margin-bottom:0; padding:12px 14px; flex-direction:row; gap:10px; text-align:left; justify-content:flex-start;">
                  <span class="card-icon-badge is-gold" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                      <path d="M21 12.79A9 9 0 1 1 11.21 3a7 7 0 0 0 9.79 9.79z"/>
                    </svg>
                  </span>
                  <div>
                    <div class="empty-state-title" style="margin-bottom:2px; font-size:0.82rem;">Hitung mundur Ramadan</div>
                    <div class="empty-state-text" style="font-size:0.76rem;">Belum dapat dimuat dari Aladhan API saat ini.</div>
                  </div>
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
</body>
</html>
