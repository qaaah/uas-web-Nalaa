<?php
/**
 * Halaman Dashboard — Tahap 1 (Fondasi Layout & Reusable Components)
 * Menggunakan acuan wireframe-nalaa.pdf tanpa data palsu (empty state sementara).
 * Integrasi Aladhan API akan dikerjakan di Tahap 2 melalui project/services/aladhan.php.
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';

require_login();

$user = current_user();
$flash = get_flash();
$todayLabel = format_tanggal_indonesia(date('Y-m-d'));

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
                <span class="chip chip-gold">Tanggal Hijriah segera hadir</span>
              </div>

              <p class="dash-hero-desc">
                Selamat datang di ruang perencana ibadahmu. Ringkasan target harian, pengingat puasa sunnah, dan kalender Hijriah akan tampil di sini pada tahap integrasi berikutnya.
              </p>

              <div class="dash-hero-actions">
                <a href="#" class="btn-app-primary" aria-disabled="true">Buka kalender</a>
                <a href="#" class="btn-app-secondary" aria-disabled="true">Catat ibadah</a>
              </div>

              <div class="week-strip-label">Minggu Ini &middot; Masehi &amp; Hijriyah</div>
              <div class="week-strip-empty">
                Strip kalender 7 hari Masehi &amp; Hijriyah akan terhubung dengan Aladhan API (<code>services/aladhan.php</code>) pada Tahap 2.
              </div>
            </section>

            <!-- Baris 2: Status Siklus & Sisa Utang Puasa -->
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

            <!-- Baris 3: Upcoming Islamic Events & Pengingat Penting -->
            <div class="dash-subgrid">
              <section class="dash-card">
                <div class="dash-card-head">
                  <h3 class="dash-card-title">Upcoming Islamic Events</h3>
                  <a href="#" class="dash-card-link" aria-disabled="true">Kalender &rsaquo;</a>
                </div>

                <div class="empty-state" style="margin-bottom:0;">
                  <div class="empty-state-icon is-gold" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                      <path d="M21 12.79A9 9 0 1 1 11.21 3a7 7 0 0 0 9.79 9.79z"/>
                    </svg>
                  </div>
                  <p class="empty-state-title">Event Islami belum dimuat</p>
                  <p class="empty-state-text">Daftar puasa sunnah dan hari besar Islam akan tampil pada tahap integrasi Aladhan API.</p>
                </div>
              </section>

              <section class="dash-card">
                <div class="dash-card-head">
                  <h3 class="dash-card-title">Pengingat penting</h3>
                  <a href="#" class="dash-card-link" aria-disabled="true">Semua &rsaquo;</a>
                </div>

                <div class="empty-state" style="margin-bottom:0;">
                  <div class="empty-state-icon is-gold" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                      <path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/>
                      <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                    </svg>
                  </div>
                  <p class="empty-state-title">Belum ada pengingat</p>
                  <p class="empty-state-text">Pengingat puasa sunnah, qadha, dan estimasi siklus akan muncul di sini.</p>
                </div>
              </section>
            </div>
          </div>

          <!-- Kolom Kanan -->
          <div class="dash-col-side">
            <!-- Ibadah Hari Ini -->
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

            <!-- Konsistensi 7 Hari -->
            <section class="dash-card">
              <div class="dash-card-head">
                <h3 class="dash-card-title">Konsistensi 7 hari</h3>
                <span class="chip chip-blue">Belum ada data</span>
              </div>

              <div class="empty-state" style="margin-bottom:12px;">
                <p class="empty-state-title">Grafik belum tersedia</p>
                <p class="empty-state-text">Rata-rata konsistensi 7 hari terakhir akan tampil otomatis dari catatan Ibadah Tracker.</p>
              </div>

              <div class="empty-state" style="margin-bottom:0; padding:12px 14px; flex-direction:row; gap:10px; text-align:left; justify-content:flex-start;">
                <span class="card-icon-badge is-gold" aria-hidden="true">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 12.79A9 9 0 1 1 11.21 3a7 7 0 0 0 9.79 9.79z"/>
                  </svg>
                </span>
                <div>
                  <div class="empty-state-title" style="margin-bottom:2px; font-size:0.82rem;">Hitung mundur Ramadan</div>
                  <div class="empty-state-text" style="font-size:0.76rem;">Akan dihitung pada tahap integrasi kalender.</div>
                </div>
              </div>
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
