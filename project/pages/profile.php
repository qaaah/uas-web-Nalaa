<?php
/**
 * Halaman Profile
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/services/ibadah.php';
require_once dirname(__DIR__) . '/services/qadha.php';

require_login();

$userId = current_user_object_id();
$flash = get_flash();
$user = mongo_collection('users')->findOne(['_id' => $userId], CYCLE_ARRAY_MAP) ?? [];

$nama = (string) ($user['name'] ?? current_user()['name']);
$email = (string) ($user['email'] ?? current_user()['email']);
$kota = (string) ($user['kota'] ?? '');
$foto = basename((string) ($user['foto'] ?? ''));
$fotoPath = dirname(__DIR__) . '/assets/uploads/avatars/' . $foto;
$adaFoto = $foto !== '' && is_file($fotoPath);
$fotoUrl = $adaFoto ? app_url('assets/uploads/avatars/' . $foto) . '?v=' . filemtime($fotoPath) : null;
// Sinkronkan cache session agar sidebar dan topbar selalu sesuai dengan MongoDB
$_SESSION['user_foto'] = $adaFoto ? $foto : '';

$tanggalDari = static function ($value): ?DateTimeImmutable {
    return $value instanceof \MongoDB\BSON\UTCDateTime
        ? DateTimeImmutable::createFromMutable($value->toDateTime())->setTimezone(new DateTimeZone(NALAA_TIMEZONE))
        : null;
};
$bergabung = $tanggalDari($user['created_at'] ?? null);
$ubahPassword = $tanggalDari($user['password_updated_at'] ?? null);

cycle_sync_qadha($userId);
$streak = ibadah_streak($userId);
$qadha = qadha_summary(qadha_debts($userId), qadha_logs($userId));
$cycles = cycle_all($userId);
$siklus = cycle_summary($cycles);
$pengingat = qadha_pengingat_aktif($userId);

// Perangkat yang sedang dipakai, dibaca dari user agent
$ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
$cocok = static function (array $daftar, string $lain) use ($ua): string {
    foreach ($daftar as $kata => $label) {
        if (stripos($ua, $kata) !== false) {
            return $label;
        }
    }

    return $lain;
};
$browser = $cocok(['Edg' => 'Edge', 'OPR' => 'Opera', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari'], 'Browser');
$sistem = $cocok(['Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Windows' => 'Windows', 'Mac OS' => 'macOS', 'Linux' => 'Linux'], 'perangkat lain');

$hidden = static function (string $action): string {
    return csrf_field() . '<input type="hidden" name="action" value="' . e($action) . '">';
};
$css = ['style', 'components', 'animations', 'dashboard', 'ibadah', 'profile'];

$activeMenu = 'profile';
$pageTitle = 'Profile';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Profile — Nalaa</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <?php foreach ($css as $file): ?>
  <link rel="stylesheet" href="<?= e(app_url("assets/css/{$file}.css")) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . "/assets/css/{$file}.css")) ?>">
  <?php endforeach; ?>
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

        <section class="dash-card dash-hero pf-hero">
          <div class="pf-identity">
            <?php if ($adaFoto): ?>
              <img class="pf-avatar" src="<?= e($fotoUrl) ?>" alt="Foto profil">
            <?php else: ?>
              <div class="pf-avatar" aria-hidden="true"><?= e(get_initial($nama)) ?></div>
            <?php endif; ?>
            <div class="ib-grow">
              <h2 class="pf-name"><?= e($nama) ?></h2>
              <div class="ib-sub"><?= e($email) ?></div>
              <div class="dash-chips pf-chips">
                <?php if ($bergabung): ?>
                  <span class="chip chip-dark">Bergabung <?= e(mb_substr(explode(' ', format_tanggal_indonesia($bergabung->format('Y-m-d')))[2], 0, 3) . ' ' . $bergabung->format('Y')) ?></span>
                <?php endif; ?>
                <span class="chip chip-gold"><?= $streak['sekarang'] ?> hari berturut</span>
              </div>
            </div>
            <button type="button" class="btn-app-primary pf-upload-btn" data-modal-open="modalFoto">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/>
                <circle cx="12" cy="13" r="4"/>
              </svg>
              Ganti Foto Profil
            </button>
          </div>

          <div class="pf-stats">
            <div class="ib-stat">
              <span>Streak ibadah</span>
              <strong><?= $streak['sekarang'] ?> hari</strong>
              <span>Terbaik <?= $streak['terbaik'] ?> hari</span>
            </div>
            <div class="ib-stat">
              <span>Qadha lunas</span>
              <strong><?= $qadha['bayar'] ?>/<?= $qadha['total'] ?></strong>
              <span>Sisa <?= $qadha['sisa'] ?> hari</span>
            </div>
            <div class="ib-stat">
              <span>Siklus tercatat</span>
              <strong><?= count($cycles) ?></strong>
              <span><?= $siklus['rata_siklus'] ? 'Rata-rata ' . $siklus['rata_siklus'] . ' hari' : 'Rata-rata belum ada' ?></span>
            </div>
          </div>
        </section>

        <div class="dash-grid">
          <!-- Kolom Kiri -->
          <div class="dash-col-main">
            <section class="dash-card">
              <h3 class="dash-card-title">Data diri</h3>
              <div class="ib-sub">Dipakai untuk sapaan di aplikasi</div>

              <form method="post" action="<?= e(app_url('actions/profile.php')) ?>" class="pf-form" id="formDataDiri">
                <?= $hidden('data_diri') ?>
                <label class="form-label">Nama lengkap
                  <input class="form-control" type="text" name="name" value="<?= e($nama) ?>" maxlength="80" required data-editable>
                </label>
                <label class="form-label">Email
                  <input class="form-control" type="email" name="email" value="<?= e($email) ?>" required data-editable>
                </label>
                <label class="form-label">Kota
                  <input class="form-control" type="text" name="kota" value="<?= e($kota) ?>" maxlength="60" placeholder="Jakarta (contoh)" data-editable>
                </label>
                <label class="form-label">Zona waktu
                  <input class="form-control" type="text" value="WIB · UTC+7 (otomatis)" readonly>
                </label>
                <div class="pf-actions">
                  <button type="button" class="btn-app-secondary btn-app-block" data-edit hidden>Ubah data diri</button>
                  <button type="button" class="btn-app-secondary" data-cancel hidden>Batal</button>
                  <button type="submit" class="btn-app-primary pf-grow" data-save>Simpan perubahan</button>
                </div>
              </form>
            </section>

            <section class="dash-card">
              <h3 class="dash-card-title">Keamanan</h3>
              <div class="pf-row">
                <div class="ib-grow">
                  <div class="ib-name">Password</div>
                  <div class="ib-sub"><?= $ubahPassword ? 'Terakhir diubah ' . e(aladhan_short_gregorian_id($ubahPassword->format('Y-m-d')) . ' ' . $ubahPassword->format('Y')) : 'Belum pernah diubah' ?></div>
                </div>
                <button type="button" class="btn-app-secondary" data-modal-open="modalPassword">Ubah password</button>
              </div>
              <div class="pf-row">
                <div class="ib-grow">
                  <div class="ib-name">Perangkat ini</div>
                  <div class="ib-sub"><?= e("{$browser} · {$sistem}") ?> · sesi aktif</div>
                </div>
                <span class="chip chip-blue">Aktif</span>
              </div>
            </section>
          </div>

          <!-- Kolom Kanan: kartu Akun langsung di bawah Pengaturan terkait -->
          <div class="dash-col-side">
            <section class="dash-card">
              <div class="dash-card-head">
                <h3 class="dash-card-title">Pengaturan terkait</h3>
              </div>
              <div class="pf-row">
                <span class="card-icon-badge" aria-hidden="true">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="17" rx="3"/><path d="M16 2v4M8 2v4M3 9.5h18"/></svg>
                </span>
                <div class="ib-grow">
                  <div class="ib-name">Koreksi tanggal Hijriyah</div>
                  <div class="ib-sub">Selisih 0 hari</div>
                </div>
              </div>
              <a class="pf-row" href="<?= e(app_url('pages/menstrual.php')) ?>">
                <span class="card-icon-badge is-rose" aria-hidden="true">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3s6.5 7 6.5 11.5a6.5 6.5 0 0 1-13 0C5.5 10 12 3 12 3z"/></svg>
                </span>
                <div class="ib-grow">
                  <div class="ib-name">Preferensi siklus</div>
                  <div class="ib-sub">Siklus <?= $siklus['rata_siklus'] ? $siklus['rata_siklus'] . ' hari' : '—' ?> · haid <?= $siklus['rata_haid'] ? $siklus['rata_haid'] . ' hari' : '—' ?></div>
                </div>
              </a>
              <a class="pf-row" href="<?= e(app_url('pages/qadha.php')) ?>">
                <span class="card-icon-badge is-gold" aria-hidden="true">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                </span>
                <div class="ib-grow">
                  <div class="ib-name">Notifikasi</div>
                  <div class="ib-sub">Pengingat qadha <?= $pengingat ? 'aktif' : 'nonaktif' ?></div>
                </div>
              </a>
              <a class="btn-app-secondary btn-app-block pf-settings-link" href="<?= e(app_url('pages/settings.php')) ?>">
                Buka Settings
              </a>
            </section>

            <section class="dash-card">
              <h3 class="dash-card-title">Akun</h3>
              <form method="post" action="<?= e(app_url('actions/auth.php')) ?>" class="pf-form">
                <?= $hidden('logout') ?>
                <button type="submit" class="btn-app-secondary btn-app-block">Keluar</button>
              </form>
              <button type="button" class="btn-app-secondary btn-app-block pf-danger" data-modal-open="modalHapus">Hapus akun</button>
            </section>
          </div>
        </div>
      </main>
    </div>
  </div>

  <dialog class="ib-modal pf-modal" id="modalFoto" aria-labelledby="modalFotoTitle">
    <form method="post" action="<?= e(app_url('actions/profile.php')) ?>" enctype="multipart/form-data" id="formFoto">
      <?= $hidden('foto') ?>
      <div class="pf-modal-head">
        <h3 class="ib-title" id="modalFotoTitle">Editor Foto Profil</h3>
        <p class="ib-sub">Pilih gambar, lalu atur posisi dan zoom di dalam lingkaran.</p>
      </div>

      <!-- Input file tersembunyi (diganti tombol custom modern) -->
      <input class="pf-file" type="file" id="inputFoto" accept="image/jpeg,image/png,image/webp">

      <label class="pf-pick" for="inputFoto" id="pickFotoLabel">
        <span class="pf-pick-button">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
            <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/>
            <circle cx="12" cy="13" r="4"/>
          </svg>
          <strong data-pick-text>Ganti Foto Profil</strong>
        </span>
        <span class="pf-pick-format">JPG, PNG, atau WEBP</span>
        <span class="pf-pick-size">Maksimal 2 MB</span>
      </label>

      <p class="pf-crop-error" data-crop-error role="alert" hidden></p>

      <div class="pf-crop" data-crop hidden>
        <div class="pf-crop-frame">
          <canvas id="cropCanvas" width="512" height="512" tabindex="0" aria-label="Pratinjau foto profil. Geser dengan mouse, sentuhan, atau tombol panah untuk mengatur posisi."></canvas>
        </div>
        <p class="pf-crop-hint">Geser foto dengan mouse atau sentuhan untuk memposisikan wajah.</p>

        <div class="pf-crop-tools">
          <label class="pf-zoom-label" for="zoomFoto">Zoom</label>
          <input type="range" class="pf-zoom-slider" id="zoomFoto" min="1" max="3" step="0.01" value="1">
          <span class="pf-zoom-val" data-zoom-val>100%</span>
        </div>

        <div class="pf-crop-subactions">
          <label class="pf-change-link" for="inputFoto">Pilih foto lain</label>
          <button type="button" class="pf-reset-btn" data-crop-reset>Reset</button>
        </div>
      </div>

      <div class="ib-modal-actions pf-modal-actions">
        <button type="button" class="btn-app-secondary" data-modal-close>Batal</button>
        <button type="submit" class="btn-app-primary" data-save-foto disabled>Simpan Foto</button>
      </div>
    </form>
  </dialog>

  <dialog class="ib-modal" id="modalPassword">
    <form method="post" action="<?= e(app_url('actions/profile.php')) ?>">
      <?= $hidden('password') ?>
      <h3 class="ib-title">Ubah password</h3>
      <label class="form-label">Password lama
        <input class="form-control" type="password" name="password_lama" autocomplete="current-password" required>
      </label>
      <label class="form-label">Password baru (minimal 8 karakter)
        <input class="form-control" type="password" name="password_baru" autocomplete="new-password" minlength="8" required>
      </label>
      <label class="form-label">Ulangi password baru
        <input class="form-control" type="password" name="password_konfirmasi" autocomplete="new-password" minlength="8" required>
      </label>
      <div class="ib-modal-actions">
        <button type="button" class="btn-app-secondary" data-modal-close>Batal</button>
        <button type="submit" class="btn-app-primary">Simpan password</button>
      </div>
    </form>
  </dialog>

  <dialog class="ib-modal" id="modalHapus">
    <form method="post" action="<?= e(app_url('actions/profile.php')) ?>">
      <?= $hidden('hapus_akun') ?>
      <h3 class="ib-title">Hapus akun</h3>
      <p class="ib-sub">Akun beserta catatan ibadah, haid, dan qadha akan dihapus permanen dan tidak bisa dikembalikan.</p>
      <label class="form-label">Masukkan password untuk konfirmasi
        <input class="form-control" type="password" name="password" autocomplete="current-password" required>
      </label>
      <div class="ib-modal-actions">
        <button type="button" class="btn-app-secondary" data-modal-close>Batal</button>
        <button type="submit" class="btn-app-rose">Hapus permanen</button>
      </div>
    </form>
  </dialog>

  <script src="<?= e(app_url('assets/js/profile.js')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/js/profile.js')) ?>"></script>
</body>
</html>
