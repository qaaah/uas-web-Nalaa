<?php
/**
 * Halaman Login (Kerangka Layout Sesuai Mockup)
 * Catatan: Logika autentikasi akan dihubungkan pada Tahap 2.
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';

start_secure_session();

if (is_logged_in()) {
  redirect_to('pages/dashboard.php');
}

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= e(app_url('assets/images/nalaa-logo.png')) ?>?v=1">
  <link rel="apple-touch-icon" sizes="180x180" href="<?= e(app_url('assets/images/nalaa-logo.png')) ?>?v=1">
  <title>Masuk — Nalaa</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/components.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/animations.css')) ?>">
</head>
<body>
  <div class="auth-shell">
    <!-- Panel Kiri: Identitas & Sapaan -->
    <section class="auth-brand-panel">
      <div>
        <svg class="auth-moon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
          <path d="M21 12.79A9 9 0 1 1 11.21 3a7 7 0 0 0 9.79 9.79z"/>
        </svg>
      </div>
      <div class="auth-brand-copy">
        <h2>Senang melihatmu kembali!</h2>
        <p>Mari lanjutkan perjalanan baikmu bersama Nalaa. Setiap hari adalah kesempatan baru untuk menjadi lebih konsisten dalam beribadah.</p>
      </div>
    </section>

    <!-- Panel Kanan: Form Login -->
    <section class="auth-form-panel">
      <img src="<?= e(app_url('assets/images/logo-nalaa.png')) ?>" alt="Logo Nalaa" class="auth-logo">

      <div class="auth-card">
        <div style="text-align:center; margin-bottom:20px;">
          <h1 class="text-title" style="margin-bottom:4px;">Selamat Datang Kembali</h1>
          <p class="text-caption">Masuk untuk melanjutkan catatan ibadahmu</p>
        </div>

        <?php if ($flash !== null): ?>
          <div class="form-alert is-visible <?= $flash['type'] === 'success' ? 'form-alert-success' : 'form-alert-error' ?>" role="alert">
            <?= e($flash['message']) ?>
          </div>
        <?php endif; ?>

        <form action="<?= e(app_url('actions/auth.php')) ?>" method="POST" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="login">

          <div class="form-group">
            <label for="email" class="form-label">Email</label>
            <input type="email" id="email" name="email" class="form-control" placeholder="nama@gmail.com" required>
          </div>

          <div class="form-group">
            <label for="password" class="form-label">Password</label>
            <input type="password" id="password" name="password" class="form-control" placeholder="Masukkan password" required>
          </div>

          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:18px; font-size:13px;">
            <label style="display:flex; align-items:center; gap:6px; color:var(--text-muted);">
              <input type="checkbox" name="remember"> Ingat saya
            </label>
            <span class="text-caption">Lupa password?</span>
          </div>

          <button type="submit" class="btn btn-primary" style="width:100%;">Masuk</button>
        </form>

        <p class="text-caption" style="text-align:center; margin-top:16px;">
          Belum punya akun?
          <a href="<?= e(app_url('pages/register.php')) ?>" style="color:var(--deep-blue); font-weight:600;">Daftar</a>
        </p>
      </div>
    </section>
  </div>
  <script src="<?= e(app_url('assets/js/app.js')) ?>" defer></script>
</body>
</html>
