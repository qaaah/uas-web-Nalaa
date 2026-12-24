<?php
/**
 * Halaman Dashboard Sementara (Verifikasi Autentikasi & Logout)
 * Halaman ini memastikan navigasi setelah login mengarah ke halaman yang tersedia.
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';

require_login();

$user = current_user();
$flash = get_flash();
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
  <link rel="stylesheet" href="<?= e(app_url('assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/components.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/animations.css')) ?>">
</head>
<body>
  <main style="min-height:100dvh; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:24px;">
    <img src="<?= e(app_url('assets/images/logo-nalaa.png')) ?>" alt="Logo Nalaa" class="auth-logo">

    <section class="auth-card" style="max-width:480px; text-align:center;">
      <?php if ($flash !== null): ?>
        <div class="form-alert is-visible <?= $flash['type'] === 'success' ? 'form-alert-success' : 'form-alert-error' ?>" role="alert">
          <?= e($flash['message']) ?>
        </div>
      <?php endif; ?>

      <div style="width:52px; height:52px; border-radius:50%; margin:0 auto 14px; display:flex; align-items:center; justify-content:center; background:linear-gradient(135deg, var(--deep-blue), var(--dusty-blue)); color:#fff; font-family:var(--font-display); font-size:1.35rem; font-weight:600;">
        <?= e(get_initial($user['name'])) ?>
      </div>

      <h1 class="text-title" style="margin-bottom:6px;">Assalamu'alaikum, <?= e($user['name']) ?></h1>
      <p class="text-caption" style="margin-bottom:18px;">
        Anda berhasil masuk ke Nalaa menggunakan akun MongoDB.
      </p>

      <div style="text-align:left; padding:14px 16px; border-radius:12px; background:rgba(255,255,255,0.65); border:1px solid rgba(111,140,166,0.2); margin-bottom:20px; font-size:0.875rem; color:var(--text-main);">
        <div style="margin-bottom:6px;"><strong>Nama:</strong> <?= e($user['name']) ?></div>
        <div style="margin-bottom:6px;"><strong>Email:</strong> <?= e($user['email']) ?></div>
        <div style="word-break:break-all;"><strong>User ID (ObjectId):</strong> <code><?= e($user['id']) ?></code></div>
      </div>

      <form action="<?= e(app_url('actions/auth.php')) ?>" method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="logout">
        <button type="submit" class="btn btn-primary" style="width:100%;">Keluar (Logout)</button>
      </form>
    </section>
  </main>

  <script src="<?= e(app_url('assets/js/app.js')) ?>" defer></script>
</body>
</html>
