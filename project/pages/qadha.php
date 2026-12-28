<?php
/**
 * Halaman Qadha Tracker
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/services/qadha.php';

require_login();

$userId = current_user_object_id();
$flash = get_flash();
$today = aladhan_jakarta_now();
$todayYmd = $today->format('Y-m-d');
$tabUtang = ($_GET['tab'] ?? '') === 'utang';
$semua = isset($_GET['semua']);

cycle_sync_qadha($userId);
$debts = qadha_debts($userId);
$logs = qadha_logs($userId);
$ringkas = qadha_summary($debts, $logs);
$cycles = cycle_all($userId);
$siklus = cycle_summary($cycles);
$rekomendasi = qadha_rekomendasi($cycles, $siklus, $logs);
$ramadan = aladhan_get_ramadan_countdown();
$lunas = qadha_perkiraan_lunas($ringkas['sisa']);
$pengingat = qadha_pengingat_aktif($userId);
$manual = array_filter($debts, static fn (array $d): bool => ($d['sumber_pencatatan'] ?? '') === 'manual');

$sumberAwal = 'Haid';
foreach ($ringkas['per'] as $nama => $p) {
    if ($p['sisa'] > 0) {
        $sumberAwal = $nama;
        break;
    }
}

$labelTanggal = static fn (string $ymd): string => aladhan_short_day_name_id(cycle_date($ymd)) . ', ' . aladhan_short_gregorian_id($ymd) . ' ' . substr($ymd, 0, 4);
$warnaChip = ['Haid' => 'chip-rose', 'Sakit' => 'chip-blue', 'Musafir' => 'chip-neutral'];
$hidden = static function (string $action): string {
    return csrf_field() . '<input type="hidden" name="action" value="' . e($action) . '">';
};
$css = ['style', 'components', 'animations', 'dashboard', 'ibadah', 'cycle', 'qadha'];

$activeMenu = 'qadha';
$pageTitle = 'Qadha Tracker';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Qadha Tracker — Nalaa</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <?php foreach ($css as $file): ?>
  <link rel="stylesheet" href="<?= e(app_url('assets/css/menstrual.css')) ?>?v=<?= e(filemtime(dirname(__DIR__) . '/assets/css/menstrual.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/ibadah.css')) ?>?v=<?= e(filemtime(dirname(__DIR__) . '/assets/css/ibadah.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/qadha.css')) ?>?v=<?= e(filemtime(dirname(__DIR__) . '/assets/css/qadha.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/notif.css')) ?>?v=<?= e(filemtime(dirname(__DIR__) . '/assets/css/notif.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/profile.css')) ?>?v=<?= e(filemtime(dirname(__DIR__) . '/assets/css/profile.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/style.css')) ?>?v=<?= e(filemtime(dirname(__DIR__) . '/assets/css/style.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/components.css')) ?>?v=<?= e(filemtime(dirname(__DIR__) . '/assets/css/components.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/animations.css')) ?>?v=<?= e(filemtime(dirname(__DIR__) . '/assets/css/animations.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/dashboard.css')) ?>?v=<?= e(filemtime(dirname(__DIR__) . '/assets/css/dashboard.css')) ?>">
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

        <?php if ($pengingat && $ringkas['sisa'] > 0 && $today->format('N') === '6'): ?>
          <div class="form-alert is-visible dash-alert form-alert-success" role="status">Hari ini Sabtu, jadwal qadha mingguanmu.</div>
        <?php endif; ?>

        <div class="dash-grid">
          <!-- Kolom Kiri -->
          <div class="dash-col-main">
            <section class="dash-card dash-hero qd-hero">
              <div class="ib-ring" style="--p: <?= $ringkas['persen'] ?>" role="img" aria-label="<?= $ringkas['persen'] ?> persen selesai">
                <div><strong><?= $ringkas['persen'] ?>%</strong><span>selesai</span></div>
              </div>
              <div class="ib-grow">
                <div class="cy-label">Utang puasa<?= $ramadan !== null ? ' · sebelum Ramadan ' . (int) $ramadan['hijri_year'] . ' H' : '' ?></div>
                <div class="qd-big"><strong><?= $ringkas['sisa'] ?> hari</strong> <span class="ib-sub">tersisa dari <?= $ringkas['total'] ?> hari</span></div>
                <div class="ib-bar"><span style="width: <?= $ringkas['persen'] ?>%"></span></div>
                <div class="dash-chips qd-chips">
                  <span class="chip chip-dark"><?= $ringkas['bayar'] ?> hari sudah diqadha</span>
                  <?php if ($ringkas['total'] > 0 && $ringkas['sisa'] === 0): ?>
                    <span class="chip chip-blue">Lunas, alhamdulillah</span>
                  <?php elseif ($ringkas['sisa'] > 0 && $ramadan !== null && !$ramadan['is_ramadan']): ?>
                    <?php $cukup = $lunas !== null && $lunas->format('Y-m-d') < $ramadan['gregorian_date']; ?>
                    <span class="chip <?= $cukup ? 'chip-blue' : 'chip-gold' ?>"><?= $cukup ? 'Cukup waktu sebelum Ramadan' : 'Perlu lebih dari 1 hari per minggu' ?></span>
                  <?php endif; ?>
                </div>
              </div>
              <div class="qd-estimates">
                <div class="ib-stat">
                  <span>Perkiraan lunas</span>
                  <b><?= $lunas ? 'Selesai ± ' . e($labelTanggal($lunas->format('Y-m-d'))) . ' jika 1 hari per minggu' : 'Tidak ada sisa utang' ?></b>
                </div>
                <div class="ib-stat">
                  <span><?= $ramadan !== null ? 'Ramadan ' . (int) $ramadan['hijri_year'] . ' H' : 'Ramadan berikutnya' ?></span>
                  <b><?= $ramadan !== null ? '± ' . e($ramadan['gregorian_label']) : 'Belum tersedia' ?></b>
                </div>
              </div>
            </section>

            <div class="dash-subgrid">
              <section class="dash-card">
                <div class="dash-card-head">
                  <h3 class="dash-card-title">Rincian utang</h3>
                  <span class="ib-sub">per sumber</span>
                </div>
                <?php foreach ($ringkas['per'] as $nama => $p): ?>
                  <div class="qd-source">
                    <div class="cy-history-top">
                      <span class="chip <?= $warnaChip[$nama] ?>"><?= e($nama) ?></span>
                      <span class="ib-sub"><?= $p['bayar'] ?> dari <?= $p['utang'] ?> hari · Sisa <?= $p['sisa'] ?></span>
                    </div>
                    <div class="ib-bar<?= $nama === 'Haid' ? ' cy-bar' : '' ?>"><span style="width: <?= $p['utang'] > 0 ? (int) round($p['bayar'] / $p['utang'] * 100) : 0 ?>%"></span></div>
                  </div>
                <?php endforeach; ?>
              </section>

              <section class="dash-card">
                <div class="dash-card-head">
                  <h3 class="dash-card-title">Hari yang cocok untuk qadha</h3>
                </div>
                <?php foreach ($rekomendasi as $r): ?>
                  <div class="qd-day">
                    <div class="qd-date"><small><?= e(aladhan_short_day_name_id($r['date'])) ?></small><strong><?= e($r['date']->format('j')) ?></strong></div>
                    <div class="ib-grow">
                      <div class="ib-name"><?= e($r['judul']) ?></div>
                      <div class="ib-sub"><?= e($r['hijri']) ?></div>
                    </div>
                    <span class="chip <?= in_array($r['tag'], ['Besok', 'Penting'], true) ? 'chip-gold' : 'chip-blue' ?>"><?= e($r['tag']) ?></span>
                  </div>
                <?php endforeach; ?>
                <p class="ib-sub">
                  <?= $siklus['berikutnya']
                      ? 'Haid berikutnya ± ' . e(aladhan_short_gregorian_id($siklus['berikutnya'])) . ', tanggal di atas sudah di luar perkiraan itu.'
                      : 'Perkiraan haid belum ada, jadi belum ikut diperhitungkan.' ?>
                </p>
              </section>
            </div>

            <section class="dash-card">
              <div class="dash-card-head">
                <div>
                  <h3 class="dash-card-title">Riwayat qadha</h3>
                  <div class="ib-sub">Catatan terbaru, paling atas yang terakhir</div>
                </div>
                <?php if (count($logs) > 5): ?>
                  <a class="dash-card-link" href="<?= e(app_url('pages/qadha.php')) . ($semua ? '' : '?semua=1') ?>"><?= $semua ? 'Ringkas' : 'Semua riwayat &rsaquo;' ?></a>
                <?php endif; ?>
              </div>
              <?php if (!$logs): ?>
                <p class="ib-sub">Belum ada catatan qadha.</p>
              <?php endif; ?>
              <?php foreach ($semua ? $logs : array_slice($logs, 0, 5) as $l): ?>
                <div class="cy-history" data-searchable="<?= e(mb_strtolower($labelTanggal($l['tanggal']) . ' ' . $l['sumber'])) ?>">
                  <form method="post" action="<?= e(app_url('actions/qadha.php')) ?>" data-confirm="Batalkan catatan qadha ini?">
                    <?= $hidden('batal') ?>
                    <input type="hidden" name="id" value="<?= e((string) $l['_id']) ?>">
                    <button type="submit" class="ib-check is-checked" aria-label="Batalkan qadha <?= e($labelTanggal($l['tanggal'])) ?>">
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                    </button>
                  </form>
                  <div class="ib-grow qd-log">
                    <div class="ib-name"><?= e($labelTanggal($l['tanggal'])) ?></div>
                    <div class="ib-sub">Puasa qadha <?= (int) $l['jumlah_hari'] ?> hari</div>
                  </div>
                  <span class="chip <?= $warnaChip[$l['sumber']] ?? 'chip-neutral' ?>"><?= e($l['sumber']) ?></span>
                </div>
              <?php endforeach; ?>
            </section>
          </div>

          <!-- Kolom Kanan: catat qadha lalu pengingat -->
          <div class="dash-col-side">
            <section class="dash-card">
              <h3 class="dash-card-title">Catat qadha</h3>
              <div class="ib-switch qd-tabs">
                <button type="button" data-tab="catat" class="<?= $tabUtang ? '' : 'is-active' ?>">Catat qadha</button>
                <button type="button" data-tab="utang" class="<?= $tabUtang ? 'is-active' : '' ?>">Tambah utang</button>
              </div>

              <form method="post" action="<?= e(app_url('actions/qadha.php')) ?>" class="cy-form" data-panel="catat" <?= $tabUtang ? 'hidden' : '' ?>>
                <?= $hidden('catat') ?>
                <div class="cy-label">Sumber utang</div>
                <div class="cy-options">
                  <?php foreach (QADHA_SUMBER as $s): ?>
                    <label><input type="radio" name="sumber" value="<?= e($s) ?>" <?= $s === $sumberAwal ? 'checked' : '' ?>><span><?= e($s) ?></span></label>
                  <?php endforeach; ?>
                </div>
                <label class="form-label">Tanggal puasa qadha
                  <input class="form-control" type="date" name="tanggal" max="<?= e($todayYmd) ?>" value="<?= e($todayYmd) ?>" required>
                </label>
                <button type="submit" class="btn-app-primary btn-app-block" <?= $ringkas['sisa'] === 0 ? 'disabled' : '' ?>>&#10003; Catat qadha</button>
                <p class="cy-note">Utang dari haid yang bertepatan dengan Ramadan masuk otomatis dari <a href="<?= e(app_url('pages/menstrual.php')) ?>"><u>Menstrual Cycle</u></a>.</p>
              </form>

              <div data-panel="utang" <?= $tabUtang ? '' : 'hidden' ?>>
                <form method="post" action="<?= e(app_url('actions/qadha.php')) ?>" class="cy-form">
                  <?= $hidden('tambah_utang') ?>
                  <label class="form-label">Sumber utang
                    <select class="form-control" name="sumber">
                      <?php foreach (QADHA_SUMBER as $s): ?>
                        <option value="<?= e($s) ?>"><?= e($s) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </label>
                  <label class="form-label">Jumlah hari utang
                    <input class="form-control" type="number" name="jumlah" min="1" max="60" value="1" required>
                  </label>
                  <label class="form-label">Tanggal catatan
                    <input class="form-control" type="date" name="tanggal" max="<?= e($todayYmd) ?>" value="<?= e($todayYmd) ?>" required>
                  </label>
                  <button type="submit" class="btn-app-primary btn-app-block">+ Simpan utang puasa</button>
                </form>
                <?php foreach ($manual as $d): ?>
                  <div class="cy-history">
                    <div class="ib-grow ib-sub"><?= e($d['sumber']) ?> · <?= (int) $d['jumlah_hari'] ?> hari · <?= e($labelTanggal($d['tanggal_acuan'])) ?></div>
                    <form method="post" action="<?= e(app_url('actions/qadha.php')) ?>" data-confirm="Hapus utang ini?">
                      <?= $hidden('hapus_utang') ?>
                      <input type="hidden" name="id" value="<?= e((string) $d['_id']) ?>">
                      <button type="submit" class="ib-icon is-danger" aria-label="Hapus utang">&times;</button>
                    </form>
                  </div>
                <?php endforeach; ?>
              </div>
            </section>

            <section class="dash-card">
              <div class="dash-card-head">
                <h3 class="dash-card-title">Pengingat qadha</h3>
                <span class="card-icon-badge is-gold" aria-hidden="true">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                </span>
              </div>
              <form method="post" action="<?= e(app_url('actions/qadha.php')) ?>" class="qd-reminder">
                <?= $hidden('pengingat') ?>
                <div class="ib-grow">
                  <div class="ib-name">Ingatkan tiap Sabtu</div>
                  <div class="ib-sub">Target 1 hari per minggu</div>
                </div>
                <button type="submit" class="qd-switch<?= $pengingat ? ' is-on' : '' ?>" role="switch" aria-checked="<?= $pengingat ? 'true' : 'false' ?>" aria-label="Ingatkan tiap Sabtu"></button>
              </form>
              <p class="ib-sub qd-reminder-note">Pengingat tampil di halaman ini setiap hari Sabtu selama masih ada utang.</p>
              <button type="button" class="btn-app-secondary btn-app-block" disabled title="Segera hadir">Buka Ramadan Reminder</button>
            </section>
          </div>
        </div>
      </main>

      <?php include dirname(__DIR__) . '/includes/footer.php'; ?>
    </div>
  </div>

  <script src="<?= e(app_url('assets/js/app.js')) ?>" defer></script>
  <script src="<?= e(app_url('assets/js/qadha.js')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/js/qadha.js')) ?>" defer></script>
</body>
</html>
