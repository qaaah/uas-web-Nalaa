<?php
/**
 * Komponen Reusable Sidebar (Desktop 264px, Tablet Rail 76px)
 * & Bottom Navigation Bar (Mobile < 768px).
 *
 * Variabel opsional dari halaman pemanggil:
 * - $activeMenu (string): 'dashboard' | 'calendar' | 'ibadah' | 'cycle' | 'qadha' | 'ramadan' | 'profile' | 'settings'
 */
require_once dirname(__DIR__) . '/services/qadha.php';

$activeMenu = $activeMenu ?? 'dashboard';
$qadhaBadge = current_user_object_id() ? qadha_sisa(current_user_object_id()) : 0;
$sidebarUser = current_user();
$sidebarInitial = get_initial($sidebarUser['name']);
$sidebarAvatarUrl = current_user_avatar_url();
?>
<!-- Sidebar Desktop & Tablet -->
<aside class="app-sidebar" aria-label="Navigasi Utama">
  <div class="sidebar-brand">
    <a href="<?= e(app_url('pages/dashboard.php')) ?>" aria-label="Nalaa Dashboard">
      <img src="<?= e(app_url('assets/images/logo-nalaa.png')) ?>" alt="Logo Nalaa" class="sidebar-logo">
    </a>
  </div>

  <nav class="sidebar-nav">
    <div class="nav-group">
      <div class="nav-group-label">Main</div>

      <a href="<?= e(app_url('pages/dashboard.php')) ?>" class="nav-item <?= $activeMenu === 'dashboard' ? 'is-active' : '' ?>" title="Dashboard">
        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M3 10.5L12 3l9 7.5V20a1 1 0 0 1-1 1h-5.5v-6.5h-5V21H4a1 1 0 0 1-1-1z"/>
        </svg>
        <span class="nav-label">Dashboard</span>
      </a>

      <a href="<?= e(app_url('pages/calendar.php')) ?>" class="nav-item <?= $activeMenu === 'calendar' ? 'is-active' : '' ?>" title="Islamic Calendar">
        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <rect x="3" y="4" width="18" height="17" rx="3"/>
          <path d="M16 2v4M8 2v4M3 9.5h18"/>
        </svg>
        <span class="nav-label">Islamic Calendar</span>
      </a>

      <a href="<?= e(app_url('pages/ibadah.php')) ?>" class="nav-item <?= $activeMenu === 'ibadah' ? 'is-active' : '' ?>" title="Ibadah Tracker">
        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/>
        </svg>
        <span class="nav-label">Ibadah Tracker</span>
      </a>
    </div>

    <div class="nav-group">
      <div class="nav-group-label">Personal Tracker</div>

      <a href="<?= e(app_url('pages/menstrual.php')) ?>" class="nav-item <?= $activeMenu === 'cycle' ? 'is-active' : '' ?>" title="Menstrual Cycle">
        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M12 3s6.5 7 6.5 11.5a6.5 6.5 0 0 1-13 0C5.5 10 12 3 12 3z"/>
        </svg>
        <span class="nav-label">Menstrual Cycle</span>
      </a>

      <a href="<?= e(app_url('pages/qadha.php')) ?>" class="nav-item <?= $activeMenu === 'qadha' ? 'is-active' : '' ?>" title="Qadha Tracker">
        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M21 12a9 9 0 1 1-2.6-6.36L21 8"/>
          <path d="M21 3v5h-5"/>
        </svg>
        <span class="nav-label">Qadha Tracker</span>
        <?php if ($qadhaBadge > 0): ?><span class="nav-badge"><?= $qadhaBadge ?></span><?php endif; ?>
      </a>
    </div>

    <div class="nav-group">
      <div class="nav-group-label">Reminders</div>

      <a href="<?= e(app_url('pages/ramadan.php')) ?>" class="nav-item <?= $activeMenu === 'ramadan' ? 'is-active' : '' ?>" title="Ramadan Reminder">
        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/>
          <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
        </svg>
        <span class="nav-label">Ramadan Reminder</span>
      </a>
    </div>

    <div class="nav-group">
      <div class="nav-group-label">Account</div>

      <a href="<?= e(app_url('pages/profile.php')) ?>" class="nav-item <?= $activeMenu === 'profile' ? 'is-active' : '' ?>" title="Profile">
        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <circle cx="12" cy="8" r="4"/>
          <path d="M4 20a8 8 0 0 1 16 0"/>
        </svg>
        <span class="nav-label">Profile</span>
      </a>

      <a href="<?= e(app_url('pages/settings.php')) ?>" class="nav-item <?= $activeMenu === 'settings' ? 'is-active' : '' ?>" title="Settings">
        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/>
        </svg>
        <span class="nav-label">Settings</span>
      </a>
    </div>
  </nav>

  <!-- Kartu Ringkas Pengguna & Logout -->
  <div class="sidebar-user">
    <div class="sidebar-user-avatar" title="<?= e($sidebarUser['name']) ?>">
      <?php if ($sidebarAvatarUrl !== null): ?>
        <img src="<?= e($sidebarAvatarUrl) ?>" alt="Foto profil <?= e($sidebarUser['name']) ?>">
      <?php else: ?>
        <?= e($sidebarInitial) ?>
      <?php endif; ?>
    </div>
    <div class="sidebar-user-info">
      <div class="sidebar-user-name"><?= e($sidebarUser['name']) ?></div>
      <form action="<?= e(app_url('actions/auth.php')) ?>" method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="logout">
        <button type="submit" class="sidebar-logout-btn">Keluar</button>
      </form>
    </div>
  </div>
</aside>

<!-- Bottom Navigation Bar (Mobile < 768px) -->
<nav class="app-bottom-nav" aria-label="Navigasi Mobile">
  <a href="<?= e(app_url('pages/dashboard.php')) ?>" class="bottom-nav-item <?= $activeMenu === 'dashboard' ? 'is-active' : '' ?>">
    <svg class="bottom-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M3 10.5L12 3l9 7.5V20a1 1 0 0 1-1 1h-5.5v-6.5h-5V21H4a1 1 0 0 1-1-1z"/>
    </svg>
    <span>Home</span>
  </a>

  <a href="<?= e(app_url('pages/calendar.php')) ?>" class="bottom-nav-item <?= $activeMenu === 'calendar' ? 'is-active' : '' ?>">
    <svg class="bottom-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <rect x="3" y="4" width="18" height="17" rx="3"/>
      <path d="M16 2v4M8 2v4M3 9.5h18"/>
    </svg>
    <span>Kalender</span>
  </a>

  <a href="<?= e(app_url('pages/ibadah.php')) ?>" class="bottom-nav-item <?= $activeMenu === 'ibadah' ? 'is-active' : '' ?>">
    <svg class="bottom-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/>
    </svg>
    <span>Ibadah</span>
  </a>

  <a href="<?= e(app_url('pages/ramadan.php')) ?>" class="bottom-nav-item <?= $activeMenu === 'ramadan' ? 'is-active' : '' ?>">
    <svg class="bottom-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/>
      <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
    </svg>
    <span>Ramadan</span>
  </a>

  <form action="<?= e(app_url('actions/auth.php')) ?>" method="POST" style="margin:0;">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="logout">
    <button type="submit" class="bottom-nav-item" style="width:100%;">
      <svg class="bottom-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
        <path d="M16 17l5-5-5-5M21 12H9"/>
      </svg>
      <span>Keluar</span>
    </button>
  </form>
</nav>
