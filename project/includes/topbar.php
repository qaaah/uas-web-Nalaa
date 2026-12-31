<?php
/**
 * Komponen Reusable Topbar Aplikasi
 *
 * Variabel opsional dari halaman pemanggil:
 * - $pageTitle (string): judul halaman di sisi kiri topbar
 */
$pageTitle = $pageTitle ?? 'Dashboard';
$topbarUser = current_user();
$topbarInitial = get_initial($topbarUser['name']);
$topbarAvatarUrl = current_user_avatar_url();
?>
<!-- Notifikasi melayang & dialog konfirmasi, dipakai semua halaman aplikasi -->
<link rel="stylesheet" href="<?= e(app_url('assets/css/notif.css')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/css/notif.css')) ?>">
<script src="<?= e(app_url('assets/js/notif.js')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/js/notif.js')) ?>" defer></script>
<header class="app-topbar">
  <h1 class="topbar-title"><?= e($pageTitle) ?></h1>

  <div class="topbar-actions">
    <div class="topbar-search">
      <svg class="topbar-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <circle cx="11" cy="11" r="7"/>
        <path d="M21 21l-4.35-4.35"/>
      </svg>
      <input
        type="search"
        class="topbar-search-input"
        placeholder="Cari tanggal, event, catatan"
        aria-label="Cari tanggal, event, atau catatan"
      >
    </div>

    <button type="button" class="topbar-icon-btn" title="Notifikasi" aria-label="Notifikasi">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/>
        <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
      </svg>
    </button>

    <a class="topbar-avatar" href="<?= e(app_url('pages/profile.php')) ?>" title="<?= e($topbarUser['name']) ?>" aria-label="Buka Profile">
      <?php if ($topbarAvatarUrl !== null): ?>
        <img src="<?= e($topbarAvatarUrl) ?>" alt="Foto profil <?= e($topbarUser['name']) ?>">
      <?php else: ?>
        <?= e($topbarInitial) ?>
      <?php endif; ?>
    </a>
  </div>
</header>
