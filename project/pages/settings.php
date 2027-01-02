<?php
/**
 * Halaman Settings Nalaa
 * Mengelola pengaturan akun (nama, email, kota, password), koreksi tanggal Hijriah,
 * metode jadwal shalat, serta preferensi notifikasi/pengingat pengguna.
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/services/aladhan.php';

require_login();

$userId = current_user_object_id();
$sessionUser = current_user();
$flash = get_flash();
$todayLabel = format_tanggal_indonesia(aladhan_jakarta_now()->format('Y-m-d'));

// Nilai default preferensi
$account = [
    'name' => $sessionUser['name'],
    'email' => $sessionUser['email'],
    'kota' => 'Jakarta',
];

$prefs = [
    'hijri_offset' => 0,
    'prayer_method' => 20,
    'language' => 'id',
    'notif_ibadah_harian' => true,
    'notif_ramadan' => true,
    'notif_puasa_sunnah' => true,
    'notif_siklus' => true,
];

$dbError = false;

try {
    $usersCol = mongo_collection('users');
    $userDoc = $usersCol->findOne(['_id' => $userId]);
    if ($userDoc !== null) {
        $account['name'] = (string) ($userDoc['name'] ?? $sessionUser['name']);
        $account['email'] = (string) ($userDoc['email'] ?? $sessionUser['email']);
        $account['kota'] = (string) ($userDoc['kota'] ?? '');

        $foto = basename((string) ($userDoc['foto'] ?? ''));
        $fotoPath = dirname(__DIR__) . '/assets/uploads/avatars/' . $foto;
        $_SESSION['user_foto'] = ($foto !== '' && is_file($fotoPath)) ? $foto : '';

        $userSettings = $userDoc['settings'] ?? null;

        // Migrasi aman satu kali dari collection lama `user_settings` jika `users.settings` belum ada
        if ($userSettings === null) {
            $legacyDoc = mongo_collection('user_settings')->findOne(['userId' => $userId]);
            if ($legacyDoc !== null) {
                $userSettings = [
                    'hijri_offset' => max(-2, min(2, (int) ($legacyDoc['hijri_offset'] ?? 0))),
                    'prayer_method' => (int) ($legacyDoc['prayer_method'] ?? 20),
                    'language' => (string) ($legacyDoc['language'] ?? 'id'),
                    'notif_ibadah_harian' => (bool) ($legacyDoc['notif_ibadah_harian'] ?? true),
                    'notif_ramadan' => (bool) ($legacyDoc['notif_ramadan'] ?? true),
                    'notif_puasa_sunnah' => (bool) ($legacyDoc['notif_puasa_sunnah'] ?? true),
                    'notif_siklus' => (bool) ($legacyDoc['notif_siklus'] ?? true),
                ];

                // Hanya tulis jika `settings` belum ada agar tidak menimpa data baru
                $usersCol->updateOne(
                    ['_id' => $userId, 'settings' => ['$exists' => false]],
                    ['$set' => ['settings' => $userSettings, 'updated_at' => mongo_now()]]
                );
            }
        }

        if ($userSettings !== null) {
            $prefs['hijri_offset'] = max(-2, min(2, (int) ($userSettings['hijri_offset'] ?? 0)));
            $prefs['prayer_method'] = (int) ($userSettings['prayer_method'] ?? 20);
            $prefs['language'] = (string) ($userSettings['language'] ?? 'id');
            $prefs['notif_ibadah_harian'] = (bool) ($userSettings['notif_ibadah_harian'] ?? true);
            $prefs['notif_ramadan'] = (bool) ($userSettings['notif_ramadan'] ?? true);
            $prefs['notif_puasa_sunnah'] = (bool) ($userSettings['notif_puasa_sunnah'] ?? true);
            $prefs['notif_siklus'] = (bool) ($userSettings['notif_siklus'] ?? true);
        }
    }
} catch (\Throwable $e) {
    error_log('Settings page DB error: ' . $e->getMessage());
    $dbError = true;
}

// Pratinjau tanggal Hijriah dengan koreksi hari dari Aladhan API
$previewHijri = aladhan_get_today_hijri($prefs['hijri_offset']);
$methodLabels = [
    20 => 'Kemenag RI',
    3 => 'Muslim World League (MWL)',
    2 => 'ISNA',
];

$methodMeta = [
    20 => [
        'label' => 'Kemenag RI',
        'sub' => 'Standar resmi Indonesia',
        'class' => 'is-gold',
        'icon' => '<path d="M21 12.79A9 9 0 1 1 11.21 3a7 7 0 0 0 9.79 9.79z"/>',
    ],
    3 => [
        'label' => 'Muslim World League (MWL)',
        'sub' => 'Standar internasional',
        'class' => 'is-blue',
        'icon' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
    ],
    2 => [
        'label' => 'ISNA',
        'sub' => 'Islamic Society of North America',
        'class' => 'is-sage',
        'icon' => '<circle cx="12" cy="12" r="9"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/>',
    ],
];
$activeMethod = $methodMeta[$prefs['prayer_method']] ?? $methodMeta[20];

$activeMenu = 'settings';
$pageTitle = 'Settings';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= e(app_url('assets/images/nalaa-logo.png')) ?>?v=1">
  <link rel="apple-touch-icon" sizes="180x180" href="<?= e(app_url('assets/images/nalaa-logo.png')) ?>?v=1">
  <title>Settings — Nalaa</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/style.css')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/components.css')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/components.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/animations.css')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/animations.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/dashboard.css')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/dashboard.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/notif.css')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/notif.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/settings.css')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/settings.css')) ?>">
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
            Pengaturan dari MongoDB sedang tidak dapat dimuat. Pastikan layanan MongoDB aktif.
          </div>
        <?php endif; ?>

        <div class="set-layout">
          <!-- Kolom Utama Kiri -->
          <div class="set-col-main">
            <!-- 1. Pengaturan Akun -->
            <section class="dash-card set-card">
              <div class="dash-card-head">
                <h2 class="dash-card-title">Pengaturan akun</h2>
                <span class="card-icon-badge" aria-hidden="true">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="8" r="4"/>
                    <path d="M4 20a8 8 0 0 1 16 0"/>
                  </svg>
                </span>
              </div>
              <p class="set-card-sub">Kelola informasi dasar akun yang digunakan di seluruh aplikasi Nalaa.</p>

              <?php $settingsAvatarUrl = current_user_avatar_url(); ?>
              <div class="set-account-head">
                <div class="set-avatar">
                  <?php if ($settingsAvatarUrl !== null): ?>
                    <img src="<?= e($settingsAvatarUrl) ?>" alt="Foto profil <?= e($account['name']) ?>">
                  <?php else: ?>
                    <?= e(get_initial($account['name'])) ?>
                  <?php endif; ?>
                </div>
                <div>
                  <div class="set-account-name"><?= e($account['name']) ?></div>
                  <div class="set-account-email"><?= e($account['email']) ?></div>
                </div>
              </div>

              <form action="<?= e(app_url('actions/settings.php')) ?>" method="POST" novalidate data-settings-form>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_account">

                <div class="set-form-grid">
                  <div class="form-group">
                    <label for="setName" class="form-label">Nama lengkap</label>
                    <input type="text" id="setName" name="name" class="form-control" value="<?= e($account['name']) ?>" maxlength="80" required>
                  </div>

                  <div class="form-group">
                    <label for="setEmail" class="form-label">Email</label>
                    <input type="email" id="setEmail" name="email" class="form-control" value="<?= e($account['email']) ?>" required>
                  </div>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                  <label for="setKota" class="form-label">Kota</label>
                  <input type="text" id="setKota" name="kota" class="form-control" value="<?= e($account['kota']) ?>" placeholder="Contoh: Jakarta" maxlength="60">
                </div>

                <div class="set-form-actions">
                  <button type="submit" class="btn-app-primary">Simpan akun</button>
                </div>
              </form>
            </section>

            <!-- 2. Koreksi Tanggal Hijriyah & Preferensi Kalender -->
            <section class="dash-card set-card">
              <div class="dash-card-head">
                <h2 class="dash-card-title">Koreksi tanggal Hijriyah</h2>
                <span class="card-icon-badge is-gold" aria-hidden="true">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 12.79A9 9 0 1 1 11.21 3a7 7 0 0 0 9.79 9.79z"/>
                  </svg>
                </span>
              </div>
              <p class="set-card-sub">
                <?= $prefs['hijri_offset'] === 0 ? 'Tanpa koreksi.' : 'Selisih aktif: ' . e(($prefs['hijri_offset'] > 0 ? '+' : '') . $prefs['hijri_offset']) . ' hari.' ?>
                Jika di daerahmu berbeda satu atau dua hari, atur selisihnya di sini.
              </p>

              <form action="<?= e(app_url('actions/settings.php')) ?>" method="POST" data-settings-form>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_calendar_prefs">

                <div class="form-label" style="margin-bottom:6px;">Selisih hari</div>
                <div class="set-offset-group" role="radiogroup" aria-label="Koreksi selisih hari Hijriah">
                  <?php foreach ([-2, -1, 0, 1, 2] as $val): ?>
                    <?php $label = $val > 0 ? "+{$val}" : (string) $val; ?>
                    <label class="set-offset-pill <?= $prefs['hijri_offset'] === $val ? 'is-active' : '' ?>">
                      <input type="radio" name="hijri_offset" value="<?= e((string) $val) ?>" <?= $prefs['hijri_offset'] === $val ? 'checked' : '' ?>>
                      <span><?= e($label) ?></span>
                    </label>
                  <?php endforeach; ?>
                </div>

                <div class="set-preview-box">
                  <div class="set-preview-kicker">Pratinjau &middot; <?= e($todayLabel) ?></div>
                  <?php if ($previewHijri !== null): ?>
                    <div class="set-preview-date"><?= e($previewHijri['hijri_label']) ?></div>
                  <?php else: ?>
                    <div class="set-preview-date">Tanggal Hijriah belum tersedia</div>
                  <?php endif; ?>
                  <div class="set-preview-sub">Pratinjau diambil dari Aladhan API sesuai koreksi tersimpan.</div>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                  <span class="form-label">Metode jadwal shalat</span>
                  <div class="set-select" id="setMethodSelect" data-set-select>
                    <input type="hidden" name="prayer_method" value="<?= e((string) $prefs['prayer_method']) ?>" data-set-select-input>
                    <button
                      type="button"
                      class="set-select-trigger"
                      id="setMethodTrigger"
                      aria-haspopup="listbox"
                      aria-expanded="false"
                      aria-controls="setMethodMenu"
                      aria-label="Pilih metode jadwal shalat"
                    >
                      <span class="set-select-value" data-set-select-value>
                        <span class="set-method-badge <?= e($activeMethod['class']) ?>" aria-hidden="true">
                          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?= $activeMethod['icon'] ?></svg>
                        </span>
                        <span class="set-select-text">
                          <span class="set-select-label"><?= e($activeMethod['label']) ?></span>
                          <span class="set-select-sub"><?= e($activeMethod['sub']) ?></span>
                        </span>
                      </span>
                      <svg class="set-select-chevron" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M6 9l6 6 6-6"/>
                      </svg>
                    </button>

                    <ul class="set-select-menu" id="setMethodMenu" role="listbox" tabindex="-1" aria-labelledby="setMethodTrigger">
                      <?php foreach ($methodMeta as $mVal => $mInfo): ?>
                        <?php $isSelected = ($prefs['prayer_method'] === $mVal); ?>
                        <li
                          class="set-select-option <?= $isSelected ? 'is-selected' : '' ?>"
                          role="option"
                          aria-selected="<?= $isSelected ? 'true' : 'false' ?>"
                          tabindex="-1"
                          data-value="<?= e((string) $mVal) ?>"
                        >
                          <span class="set-method-badge <?= e($mInfo['class']) ?>" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?= $mInfo['icon'] ?></svg>
                          </span>
                          <span class="set-select-text">
                            <span class="set-select-label"><?= e($mInfo['label']) ?></span>
                            <span class="set-select-sub"><?= e($mInfo['sub']) ?></span>
                          </span>
                          <svg class="set-select-check" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M20 6L9 17l-5-5"/>
                          </svg>
                        </li>
                      <?php endforeach; ?>
                    </ul>
                  </div>
                </div>

                <div class="set-form-actions">
                  <button type="submit" class="btn-app-primary">Simpan koreksi</button>
                  <button type="button" class="set-btn-reset" id="setResetOffset">Kembalikan ke 0</button>
                </div>
              </form>
            </section>

            <!-- 3. Ubah Password -->
            <section class="dash-card set-card">
              <div class="dash-card-head">
                <h2 class="dash-card-title">Keamanan &amp; ubah password</h2>
                <span class="card-icon-badge" aria-hidden="true">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="4" y="11" width="16" height="10" rx="2"/>
                    <path d="M8 11V7a4 4 0 0 1 8 0v4"/>
                  </svg>
                </span>
              </div>
              <p class="set-card-sub">Masukkan password lama untuk verifikasi sebelum membuat password baru.</p>

              <form action="<?= e(app_url('actions/settings.php')) ?>" method="POST" novalidate data-settings-form>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="change_password">

                <div class="form-group">
                  <label for="current_password" class="form-label">Password lama</label>
                  <input type="password" id="current_password" name="current_password" class="form-control" placeholder="Masukkan password lama" required>
                </div>

                <div class="set-form-grid">
                  <div class="form-group" style="margin-bottom:0;">
                    <label for="new_password" class="form-label">Password baru</label>
                    <input type="password" id="new_password" name="new_password" class="form-control" placeholder="Minimal 8 karakter" minlength="8" required>
                  </div>

                  <div class="form-group" style="margin-bottom:0;">
                    <label for="confirm_password" class="form-label">Konfirmasi password baru</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="Ulangi password baru" minlength="8" required>
                  </div>
                </div>

                <div class="set-form-actions">
                  <button type="submit" class="btn-app-primary">Ubah password</button>
                </div>
              </form>
            </section>
          </div>

          <!-- Kolom Kanan -->
          <div class="set-col-side">
            <!-- Notifikasi & Pengingat -->
            <section class="dash-card set-card">
              <div class="dash-card-head">
                <h2 class="dash-card-title">Notifikasi</h2>
                <span class="card-icon-badge is-gold" aria-hidden="true">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/>
                    <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                  </svg>
                </span>
              </div>

              <form action="<?= e(app_url('actions/settings.php')) ?>" method="POST" data-settings-form>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_notifications">

                <div class="set-toggle-list">
                  <div class="set-toggle-row">
                    <div>
                      <div class="set-toggle-title">Pengingat ibadah harian</div>
                      <div class="set-toggle-sub">Ringkasan target ibadah tiap malam</div>
                    </div>
                    <label class="set-switch" aria-label="Pengingat ibadah harian">
                      <input type="checkbox" name="notif_ibadah_harian" <?= $prefs['notif_ibadah_harian'] ? 'checked' : '' ?>>
                      <span class="set-slider"></span>
                    </label>
                  </div>

                  <div class="set-toggle-row">
                    <div>
                      <div class="set-toggle-title">Pengingat Ramadan</div>
                      <div class="set-toggle-sub">Hitung mundur &amp; agenda Ramadan</div>
                    </div>
                    <label class="set-switch" aria-label="Pengingat Ramadan">
                      <input type="checkbox" name="notif_ramadan" <?= $prefs['notif_ramadan'] ? 'checked' : '' ?>>
                      <span class="set-slider"></span>
                    </label>
                  </div>

                  <div class="set-toggle-row">
                    <div>
                      <div class="set-toggle-title">Pengingat puasa sunnah</div>
                      <div class="set-toggle-sub">Senin/Kamis, Ayyamul Bidh, Arafah, Asyura</div>
                    </div>
                    <label class="set-switch" aria-label="Pengingat puasa sunnah">
                      <input type="checkbox" name="notif_puasa_sunnah" <?= $prefs['notif_puasa_sunnah'] ? 'checked' : '' ?>>
                      <span class="set-slider"></span>
                    </label>
                  </div>

                  <div class="set-toggle-row">
                    <div>
                      <div class="set-toggle-title">Ajakan mencatat haid</div>
                      <div class="set-toggle-sub">Saat perkiraan awal haid terlewat</div>
                    </div>
                    <label class="set-switch" aria-label="Ajakan mencatat haid">
                      <input type="checkbox" name="notif_siklus" <?= $prefs['notif_siklus'] ? 'checked' : '' ?>>
                      <span class="set-slider"></span>
                    </label>
                  </div>
                </div>

                <button type="submit" class="btn-app-primary btn-app-block" style="min-height:40px; margin-bottom:10px;">Simpan notifikasi</button>
              </form>

              <a href="<?= e(app_url('pages/ramadan.php')) ?>" class="btn-app-secondary btn-app-block" style="min-height:40px;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/>
                  <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                </svg>
                Pengingat Ramadan
              </a>
            </section>

            <!-- Lokasi & Bahasa -->
            <section class="dash-card set-card">
              <div class="dash-card-head">
                <h2 class="dash-card-title">Lokasi &amp; bahasa</h2>
              </div>

              <div class="set-info-list">
                <div class="set-info-row">
                  <div>
                    <div class="set-info-label">Kota</div>
                    <div class="set-info-val"><?= $account['kota'] !== '' ? e($account['kota']) : 'Belum diatur' ?></div>
                  </div>
                  <a href="<?= e(app_url('pages/profile.php')) ?>" class="dash-card-link">Profile &rsaquo;</a>
                </div>

                <div class="set-info-row">
                  <div>
                    <div class="set-info-label">Metode jadwal shalat</div>
                    <div class="set-info-val"><?= e($methodLabels[$prefs['prayer_method']] ?? 'Kemenag RI') ?></div>
                  </div>
                  <span class="chip chip-neutral">Standar</span>
                </div>

                <div class="set-info-row">
                  <div>
                    <div class="set-info-label">Bahasa</div>
                    <div class="set-info-val">Bahasa Indonesia</div>
                  </div>
                  <span class="chip chip-blue">ID</span>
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
  <script src="<?= e(app_url('assets/js/settings.js')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/js/settings.js')) ?>" defer></script>
</body>
</html>
