<?php
/**
 * Halaman Dashboard — Tahap 2 (Integrasi Aladhan API)
 * Menampilkan tanggal Hijriah, kalender 7 hari, event Islam terdekat,
 * pengingat puasa sunnah, dan countdown Ramadan dari Aladhan API.
 * Modul anggota lain (Ibadah, Siklus, Qadha) tetap menggunakan empty state sementara.
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/services/aladhan.php';

require_login();

$user = current_user();
$flash = get_flash();

$todayDate = aladhan_jakarta_now();
$todayLabel = format_tanggal_indonesia($todayDate->format('Y-m-d'));

// Ambil data kalender Hijriah dari Aladhan API (zona waktu Asia/Jakarta)
$todayHijri = aladhan_get_today_hijri();
$weekDays = aladhan_get_week_hijri();
$upcomingEvents = aladhan_get_upcoming_events(3);
$fastingReminders = aladhan_get_fasting_reminders(14, 3);
$ramadanCountdown = aladhan_get_ramadan_countdown();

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
  <title>Dashboard — Nalaa</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/style.css')) ?>?v=<?= e(filemtime(dirname(__DIR__) . '/assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/components.css')) ?>?v=<?= e(filemtime(dirname(__DIR__) . '/assets/css/components.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/animations.css')) ?>?v=<?= e(filemtime(dirname(__DIR__) . '/assets/css/animations.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/dashboard.css')) ?>?v=<?= e(filemtime(dirname(__DIR__) . '/assets/css/dashboard.css')) ?>">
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
                <a href="#" class="btn-app-primary" aria-disabled="true">Buka kalender</a>
                <a href="#" class="btn-app-secondary" aria-disabled="true">Catat ibadah</a>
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

                <div class="empty-state">
                  <div class="empty-state-icon is-rose" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                      <path d="M12 3s6.5 7 6.5 11.5a6.5 6.5 0 0 1-13 0C5.5 10 12 3 12 3z"/>
                    </svg>
                  </div>
                  <p class="empty-state-title">Belum ada catatan siklus</p>
                  <p class="empty-state-text">Ringkasan siklus dan estimasi haid akan tampil setelah terhubung dengan modul Menstrual Cycle.</p>
                </div>

                <button type="button" class="btn-app-rose" disabled aria-disabled="true">Catat haid</button>
              </section>

              <section class="dash-card">
                <div class="dash-card-head">
                  <h3 class="dash-card-title">Sisa utang puasa</h3>
                  <a href="#" class="dash-card-link" aria-disabled="true">Detail &rsaquo;</a>
                </div>

                <div class="empty-state">
                  <div class="empty-state-icon" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                      <path d="M21 12a9 9 0 1 1-2.6-6.36L21 8"/>
                      <path d="M21 3v5h-5"/>
                    </svg>
                  </div>
                  <p class="empty-state-title">Belum ada catatan qadha</p>
                  <p class="empty-state-text">Sisa hari dan progres pelunasan puasa akan tampil setelah terhubung dengan modul Qadha Tracker.</p>
                </div>

                <button type="button" class="btn-app-primary btn-app-block" disabled aria-disabled="true">+ Catat qadha</button>
              </section>
            </div>

            <!-- Baris 3: Upcoming Islamic Events & Pengingat Puasa Sunnah -->
            <div class="dash-subgrid">
              <section class="dash-card">
                <div class="dash-card-head">
                  <h3 class="dash-card-title">Upcoming Islamic Events</h3>
                  <a href="#" class="dash-card-link" aria-disabled="true">Kalender &rsaquo;</a>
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
            <!-- Ibadah Hari Ini (Empty State Modul Anggota Lain) -->
            <section class="dash-card">
              <div class="dash-card-head">
                <h3 class="dash-card-title">Ibadah hari ini</h3>
                <a href="#" class="dash-card-link" aria-disabled="true">Buka tracker &rsaquo;</a>
              </div>

              <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/>
                  </svg>
                </div>
                <p class="empty-state-title">Belum ada target ibadah</p>
                <p class="empty-state-text">Progres harian, streak, dan daftar target akan tampil setelah terhubung dengan modul Ibadah Tracker.</p>
              </div>

              <button type="button" class="btn-app-secondary btn-app-block" disabled aria-disabled="true">+ Tambah target</button>
            </section>

            <!-- Konsistensi 7 Hari + Countdown Ramadan -->
            <section class="dash-card">
              <div class="dash-card-head">
                <h3 class="dash-card-title">Konsistensi 7 hari</h3>
                <span class="chip chip-blue">Belum ada data</span>
              </div>

              <div class="empty-state" style="margin-bottom:12px;">
                <p class="empty-state-title">Grafik belum tersedia</p>
                <p class="empty-state-text">Rata-rata konsistensi 7 hari terakhir akan tampil otomatis dari catatan Ibadah Tracker.</p>
              </div>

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
