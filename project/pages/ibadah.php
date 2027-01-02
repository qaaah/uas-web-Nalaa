<?php
/**
 * Halaman Ibadah Tracker
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/services/ibadah.php';

require_login();

$userId = current_user_object_id();
$flash = get_flash();

$today = aladhan_jakarta_now();
$date = ibadah_tanggal($_GET['tanggal'] ?? null);
$tanggal = $date->format('Y-m-d');
$modeHaid = cycle_is_haid($userId, $date);
$isToday = $tanggal === $today->format('Y-m-d');
$info = ibadah_info_hari($date);
$mode = ($_GET['riwayat'] ?? '') === 'bulan' ? 'bulan' : 'minggu';

ibadah_seed_target($userId);
$targets = ibadah_daftar_target($userId);
$targetTilawah = ibadah_target_tilawah($targets);

$senin = $date->modify('-' . ((int) $date->format('N') - 1) . ' days');
$minggu = $senin->modify('+6 days');
$awalBulan = $date->modify('first day of this month');
$akhirBulan = $date->modify('last day of this month');
$logs = ibadah_logs(
    $userId,
    min($senin, $awalBulan)->format('Y-m-d'),
    max($minggu, $akhirBulan)->format('Y-m-d')
);

$log = $logs[$tanggal] ?? [];
$selesai = $log['selesai'] ?? [];
$halaman = (int) ($log['tilawah'] ?? 0);
$kustom = ibadah_item_pada(ibadah_item_kustom($userId), $date);
$hari = ibadah_hitung($log, $info['puasa'] !== '', $targetTilawah, $modeHaid, $kustom);
if (isset($logs[$tanggal])) {
    $logs[$tanggal]['persen'] = $hari['persen'];
}

$riwayat = $mode === 'bulan'
    ? ibadah_riwayat($logs, $awalBulan, $akhirBulan)
    : ibadah_riwayat($logs, $senin, $minggu);
$streak = ibadah_streak($userId);
$ramadan = aladhan_get_ramadan_countdown();

$logsMinggu = array_filter(
    $logs,
    static fn (string $t): bool => $t >= $senin->format('Y-m-d') && $t <= $minggu->format('Y-m-d'),
    ARRAY_FILTER_USE_KEY
);

$rentang = ($mode === 'bulan' ? $awalBulan : $senin);
$rentangAkhir = ($mode === 'bulan' ? $akhirBulan : $minggu);
$labelRentang = ($rentang->format('n') === $rentangAkhir->format('n')
        ? $rentang->format('j')
        : aladhan_short_gregorian_id($rentang->format('Y-m-d')))
    . '–' . aladhan_short_gregorian_id($rentangAkhir->format('Y-m-d')) . ' ' . $rentangAkhir->format('Y');

/** Ikon SVG dengan gaya yang sama seperti sidebar & dashboard */
$ikon = static function (string $nama): string {
    $path = [
        'bulan' => '<path d="M21 12.79A9 9 0 1 1 11.21 3a7 7 0 0 0 9.79 9.79z"/>',
        'api'   => '<path d="M12 3c1 4 6 5.5 6 11a6 6 0 0 1-12 0c0-2.5 1.5-4 2.5-5 0 2 1 3 2 3 1.5-2 .5-6 1.5-9z"/>',
        'edit'  => '<path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'hapus' => '<path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v5M14 11v5"/>',
    ][$nama];

    return '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
};

/** Field tersembunyi yang dipakai semua form di halaman ini */
$hidden = static function (string $action) use ($tanggal): string {
    return csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '">'
        . '<input type="hidden" name="tanggal" value="' . e($tanggal) . '">';
};

/** Tombol centang: mengirim nilai kebalikan dari status sekarang */
$centang = static function (string $kunci, string $label, bool $aktif) use ($hidden): string {
    return '<form method="post" action="' . e(app_url('actions/ibadah.php')) . '" class="ib-inline">'
        . $hidden('toggle')
        . '<input type="hidden" name="item" value="' . e($kunci) . '">'
        . '<input type="hidden" name="nilai" value="' . ($aktif ? '0' : '1') . '">'
        . '<button type="submit" class="ib-check' . ($aktif ? ' is-checked' : '') . '" aria-pressed="' . ($aktif ? 'true' : 'false') . '" aria-label="Tandai ' . e($label) . '">'
        . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>'
        . '</button></form>';
};

$link = static fn (string $tgl, string $m): string => app_url('pages/ibadah.php') . '?tanggal=' . $tgl . '&riwayat=' . $m;
$css = ['style', 'components', 'animations', 'dashboard', 'notif', 'ibadah'];

$activeMenu = 'ibadah';
$pageTitle = 'Ibadah Tracker';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= e(app_url('assets/images/nalaa-logo.png')) ?>?v=1">
  <link rel="apple-touch-icon" sizes="180x180" href="<?= e(app_url('assets/images/nalaa-logo.png')) ?>?v=1">
  <title>Ibadah Tracker — Nalaa</title>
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

        <div class="dash-grid">
          <div class="dash-col-main">
          <!-- Checklist harian -->
          <section class="dash-card ib-today">
            <div class="ib-head">
              <div>
                <h2 class="ib-title"><?= $isToday ? 'Ibadah hari ini' : 'Catatan ibadah' ?></h2>
                <div class="dash-chips ib-chips">
                  <span class="chip chip-dark"><?= e(format_tanggal_indonesia($tanggal)) ?></span>
                  <?php if ($info['hijri'] !== null): ?>
                    <span class="chip chip-gold">&#9679; <?= e($info['hijri']['hijri_label']) ?></span>
                  <?php else: ?>
                    <span class="chip chip-neutral">Tanggal Hijriah belum tersedia</span>
                  <?php endif; ?>
                  <?php if ($modeHaid): ?><span class="chip chip-rose">Mode haid aktif</span><?php endif; ?>
                </div>
              </div>
              <div class="ib-nav">
                <a class="ib-square" href="<?= e($link($date->modify('-1 day')->format('Y-m-d'), $mode)) ?>" aria-label="Hari sebelumnya">&#8249;</a>
                <?php if ($isToday): ?>
                  <span class="ib-square is-disabled" aria-disabled="true">&#8250;</span>
                <?php else: ?>
                  <a class="ib-square" href="<?= e($link($date->modify('+1 day')->format('Y-m-d'), $mode)) ?>" aria-label="Hari berikutnya">&#8250;</a>
                <?php endif; ?>
              </div>
            </div>

            <?php foreach ($hari['grup'] as $kunciGrup => $st): ?>
              <?php if ($kunciGrup === 'puasa') { continue; } // digabung dengan bagian Puasa sunnah di bawah ?>
              <div class="ib-group">
                <div class="ib-group-head">
                  <h3><?= e($st['label']) ?></h3>
                  <span class="chip chip-neutral ib-count"><?= $st['dijeda'] ? 'Dijeda' : e($st['selesai'] . '/' . $st['total']) ?></span>
                </div>
                <?php if (!$st['dijeda']): ?>
                  <?php foreach ($st['item'] as $kunci => $nama): ?>
                    <?php $done = $kunci === 'tilawah' ? $halaman >= $targetTilawah : !empty($selesai[$kunci]); ?>
                    <div class="ib-row" data-searchable="<?= e(mb_strtolower($nama . ' ' . $st['label'])) ?>">
                      <?= $centang($kunci, $nama, $done) ?>
                      <?php if ($kunci !== 'tilawah'): ?>
                        <span class="ib-name<?= $done ? ' is-done' : '' ?>"><?= e($nama) ?></span>
                      <?php else: ?>
                        <div class="ib-grow">
                          <div class="ib-name"><?= e($nama) ?></div>
                          <div class="ib-bar"><span style="width: <?= $st['persen'] ?>%"></span></div>
                          <div class="ib-sub">Target <?= $targetTilawah ?> halaman per hari</div>
                        </div>
                        <form method="post" action="<?= e(app_url('actions/ibadah.php')) ?>" class="ib-stepper">
                          <?= $hidden('tilawah') ?>
                          <button type="submit" name="delta" value="-1" class="ib-square" aria-label="Kurangi halaman" <?= $halaman <= 0 ? 'disabled' : '' ?>>&minus;</button>
                          <strong><?= $halaman ?>/<?= $targetTilawah ?></strong>
                          <button type="submit" name="delta" value="1" class="ib-square" aria-label="Tambah halaman">+</button>
                        </form>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>

            <div class="ib-group">
              <div class="ib-group-head">
                <h3>Puasa sunnah</h3>
                <?php
                  $puasaKustom = $modeHaid ? [] : ($kustom['puasa'] ?? []);
                  $puasaHariIni = $info['puasa'] !== '' && !$modeHaid;
                  $puasaTotal = $hari['grup']['puasa']['total'] ?? (int) $puasaHariIni;
                  $puasaSelesai = $hari['grup']['puasa']['selesai'] ?? (int) ($puasaHariIni && !empty($selesai['puasa']));
                ?>
                <span class="chip chip-neutral ib-count"><?= $puasaTotal > 0 ? $puasaSelesai . '/' . $puasaTotal : 'Tidak dihitung hari ini' ?></span>
              </div>
              <?php if ($info['puasa'] !== '' && !$modeHaid): ?>
                <div class="ib-row" data-searchable="<?= e(strtolower($info['puasa'])) ?>">
                  <?= $centang('puasa', $info['puasa'], !empty($selesai['puasa'])) ?>
                  <span class="ib-name<?= !empty($selesai['puasa']) ? ' is-done' : '' ?>"><?= e($info['puasa']) ?></span>
                </div>
              <?php elseif (!$puasaKustom): ?>
                <?php $besok = ibadah_info_hari($date->modify('+1 day'))['puasa']; ?>
                <div class="ib-row">
                  <span class="card-icon-badge is-gold" aria-hidden="true"><?= $ikon('bulan') ?></span>
                  <div class="ib-grow">
                    <div class="ib-name"><?= $modeHaid ? 'Puasa dijeda selama haid' : 'Tidak ada puasa sunnah' . ($isToday ? ' hari ini' : '') ?></div>
                    <?php if (!$modeHaid && $besok !== ''): ?>
                      <div class="ib-sub"><?= $isToday ? 'Besok' : 'Hari berikutnya' ?>: <?= e($besok) ?>. Siapkan niat dan sahur.</div>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endif; ?>
              <?php foreach ($puasaKustom as $kunci => $nama): ?>
                <div class="ib-row" data-searchable="<?= e(mb_strtolower($nama . ' puasa sunnah')) ?>">
                  <?= $centang($kunci, $nama, !empty($selesai[$kunci])) ?>
                  <span class="ib-name<?= !empty($selesai[$kunci]) ? ' is-done' : '' ?>"><?= e($nama) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          </section>

          <!-- Riwayat -->
          <section class="dash-card" id="riwayat">
            <div class="dash-card-head">
              <div>
                <h3 class="dash-card-title">Riwayat ibadah</h3>
                <div class="ib-sub"><?= e($labelRentang) ?> · rata-rata <?= $riwayat['rata'] ?>%</div>
              </div>
              <div class="ib-switch">
                <a href="<?= e($link($tanggal, 'minggu')) ?>" class="<?= $mode === 'minggu' ? 'is-active' : '' ?>">Minggu</a>
                <a href="<?= e($link($tanggal, 'bulan')) ?>" class="<?= $mode === 'bulan' ? 'is-active' : '' ?>">Bulan</a>
              </div>
            </div>
            <div class="ib-chart<?= $mode === 'bulan' ? ' is-month' : '' ?>">
              <?php foreach ($riwayat['data'] as $d): ?>
                <?php $kelas = ($d['persen'] >= 70 ? 'is-high' : '') . ($d['date']->format('Y-m-d') === $tanggal ? ' is-selected' : ''); ?>
                <div class="ib-col" title="<?= e(format_tanggal_indonesia($d['date']->format('Y-m-d')) . ': ' . $d['persen'] . '%') ?>">
                  <div class="ib-col-plot">
                    <?php if (!$d['depan']): ?>
                      <?php if ($mode === 'minggu'): ?><small><?= $d['persen'] ?>%</small><?php endif; ?>
                      <div class="ib-col-bar <?= e($kelas) ?>" style="height: <?= round($d['persen'] * 0.94) ?>px"></div>
                    <?php endif; ?>
                  </div>
                  <?php if ($mode === 'minggu'): ?><span><?= e(aladhan_short_day_name_id($d['date'])) ?></span><?php endif; ?>
                  <span><?= e($d['date']->format('j')) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          </section>
          </div>

          <!-- Kolom kanan: progres, streak, Ramadan -->
          <div class="dash-col-side">
            <section class="dash-card">
              <div class="dash-card-head">
                <h3 class="dash-card-title"><?= $isToday ? 'Progress hari ini' : 'Progress tanggal ini' ?></h3>
              </div>
              <div class="ib-summary">
                <div class="ib-ring" style="--p: <?= $hari['persen'] ?>" role="img" aria-label="<?= $hari['persen'] ?> persen selesai">
                  <div><strong><?= $hari['persen'] ?>%</strong><span><?= $hari['selesai'] ?> dari <?= $hari['total'] ?></span></div>
                </div>
                <div class="ib-stat is-blue"><span>Selesai</span><strong><?= $hari['selesai'] ?></strong></div>
                <div class="ib-stat"><span>Belum</span><strong><?= $hari['total'] - $hari['selesai'] ?></strong></div>
              </div>
              <?php foreach ($hari['grup'] as $st): ?>
                <div class="ib-cat">
                  <span><?= e($st['label']) ?></span>
                  <div class="ib-bar"><span style="width: <?= $st['persen'] ?>%"></span></div>
                  <small><?= $st['selesai'] ?>/<?= $st['total'] ?></small>
                </div>
              <?php endforeach; ?>
            </section>

            <section class="dash-card">
              <div class="dash-card-head">
                <h3 class="dash-card-title">Streak &amp; konsistensi</h3>
                <span class="card-icon-badge is-gold" aria-hidden="true"><?= $ikon('api') ?></span>
              </div>
              <div class="ib-streak"><strong><?= $streak['sekarang'] ?></strong> hari berturut-turut</div>
              <p class="ib-sub">Sebuah hari dihitung jika minimal <?= IBADAH_AMBANG_STREAK ?>% target selesai.</p>
              <div class="ib-dots">
                <?php foreach ($streak['titik'] as $dot): ?>
                  <div title="<?= e(format_tanggal_indonesia($dot['tanggal'])) ?>">
                    <i class="<?= $dot['tercapai'] ? 'is-met' : ($dot['hari_ini'] ? 'is-today' : '') ?>"></i>
                    <span><?= e($dot['angka']) ?></span>
                  </div>
                <?php endforeach; ?>
              </div>
              <div class="dash-chips">
                <span class="chip chip-blue">Terbaik <?= $streak['terbaik'] ?> hari</span>
                <span class="chip chip-neutral">Aktif <?= $streak['aktif'] ?> dari 21 hari</span>
              </div>
            </section>

            <?php if ($ramadan !== null): ?>
              <section class="dash-card ib-ramadan">
                <span class="card-icon-badge" aria-hidden="true"><?= $ikon('bulan') ?></span>
                <div class="ib-grow">
                  <strong><?= $ramadan['is_ramadan'] ? 'Sedang bulan Ramadan' : 'Ramadan ± ' . (int) $ramadan['days_until'] . ' hari lagi' ?></strong>
                  <p>Siapkan target khusus Ramadan, misalnya khatam tilawah. Tanggal resmi mengikuti penetapan pemerintah.</p>
                </div>
                <button type="button" class="btn-app-secondary" data-target-open data-nama="Khatam Ramadan" data-sumber="tilawah" data-jumlah="20" data-periode="harian">Siapkan</button>
              </section>
            <?php endif; ?>

          <!-- Target -->
          <section class="dash-card">
            <div class="dash-card-head">
              <h3 class="dash-card-title">Target ibadah</h3>
              <button type="button" class="btn-app-secondary" data-target-open>+ Tambah</button>
            </div>
            <?php if (!$targets): ?>
              <p class="ib-sub">Belum ada target. Klik Tambah untuk membuatnya.</p>
            <?php endif; ?>
            <?php foreach ($targets as $t): ?>
              <?php
                $sumberLogs = $t['periode'] === 'mingguan' ? $logsMinggu : [$log];
                $sumber = $t['sumber'] ?? '';
                $capaian = ibadah_capaian_target($sumber !== '' ? $sumber : 't_' . $t['_id'], $sumberLogs);
                $jumlah = max(1, (int) $t['jumlah']);
                $tercapai = $capaian >= $jumlah;
                $periode = ucfirst($t['periode']);
                $satuan = $sumber !== '' ? (IBADAH_SUMBER[$sumber][1] ?? '') : 'hari';
                $keterangan = $sumber !== '' ? $periode : (IBADAH_KATEGORI[$t['kategori']] ?? '') . ' · ' . $periode;
              ?>
              <div class="ib-target" data-searchable="<?= e(mb_strtolower($t['nama_target'] . ' ' . $periode)) ?>">
                <div class="ib-grow">
                  <div class="ib-name">
                    <?= e($t['nama_target']) ?>
                    <span class="chip <?= $tercapai ? 'chip-blue' : 'chip-neutral' ?>"><?= $tercapai ? 'Tercapai' : e($periode) ?></span>
                  </div>
                  <div class="ib-bar"><span style="width: <?= min(100, (int) round($capaian / $jumlah * 100)) ?>%"></span></div>
                  <div class="ib-sub">Target <?= $jumlah ?> <?= e($satuan) ?> · <?= e($keterangan) ?> · sekarang <?= $capaian ?>/<?= $jumlah ?></div>
                </div>
                <button type="button" class="ib-icon" data-target-open data-id="<?= e((string) $t['_id']) ?>" data-nama="<?= e($t['nama_target']) ?>" data-sumber="<?= e($sumber) ?>" data-kategori="<?= e($t['kategori'] ?? '') ?>" data-jumlah="<?= $jumlah ?>" data-periode="<?= e($t['periode']) ?>" aria-label="Edit <?= e($t['nama_target']) ?>"><?= $ikon('edit') ?></button>
                <form method="post" action="<?= e(app_url('actions/ibadah.php')) ?>" data-confirm="Hapus target ini?">
                  <?= $hidden('hapus_target') ?>
                  <input type="hidden" name="id" value="<?= e((string) $t['_id']) ?>">
                  <button type="submit" class="ib-icon is-danger" aria-label="Hapus <?= e($t['nama_target']) ?>"><?= $ikon('hapus') ?></button>
                </form>
              </div>
            <?php endforeach; ?>
          </section>
          </div>
        </div>
      </main>

      <?php include dirname(__DIR__) . '/includes/footer.php'; ?>
    </div>
  </div>

  <!-- Modal tambah / edit target -->
  <?php
    $ibKategoriMeta = [
        'wajib' => [
            'class' => 'is-blue',
            'sub' => 'Shalat fardhu harian',
            'icon' => '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3z"/>',
        ],
        'sunnah' => [
            'class' => 'is-gold',
            'sub' => 'Dhuha, Rawatib, Witir',
            'icon' => '<path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4"/>',
        ],
        'tilawah' => [
            'class' => 'is-gold',
            'sub' => "Membaca Al-Qur'an",
            'icon' => '<path d="M2 5.5A2.5 2.5 0 0 1 4.5 3H12v16H4.5A2.5 2.5 0 0 0 2 21V5.5z"/><path d="M22 5.5A2.5 2.5 0 0 0 19.5 3H12v16h7.5a2.5 2.5 0 0 1 2.5 2V5.5z"/>',
        ],
        'dzikir' => [
            'class' => 'is-sage',
            'sub' => 'Dzikir pagi & petang',
            'icon' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2"/>',
        ],
        'puasa' => [
            'class' => 'is-indigo',
            'sub' => 'Senin/Kamis & Ayyamul Bidh',
            'icon' => '<path d="M21 12.79A9 9 0 1 1 11.21 3a7 7 0 0 0 9.79 9.79z"/>',
        ],
        'lainnya' => [
            'class' => 'is-neutral',
            'sub' => 'Amalan kebaikan lainnya',
            'icon' => '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>',
        ],
    ];
    $ibPeriodeMeta = [
        'harian' => [
            'label' => 'Harian',
            'sub' => 'Dicentang setiap hari',
            'class' => 'is-blue',
            'icon' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2"/>',
        ],
        'mingguan' => [
            'label' => 'Mingguan',
            'sub' => 'Target beberapa hari per minggu',
            'class' => 'is-gold',
            'icon' => '<rect x="3" y="4" width="18" height="17" rx="3"/><path d="M16 2v4M8 2v4M3 9.5h18"/>',
        ],
    ];
  ?>
  <dialog class="ib-modal" id="targetModal" data-batas="<?= e(json_encode(array_map(static fn (array $s): array => ['harian' => $s[2], 'mingguan' => $s[3], 'satuan' => $s[1]], IBADAH_SUMBER))) ?>">
    <form method="post" action="<?= e(app_url('actions/ibadah.php')) ?>">
      <?= $hidden('simpan_target') ?>
      <input type="hidden" name="id">
      <h3 class="ib-title" data-modal-title>Tambah target</h3>
      <label class="form-label">Nama target
        <input class="form-control" type="text" name="nama_target" maxlength="60" required placeholder="Contoh: Tilawah harian">
      </label>
      <input type="hidden" name="sumber">

      <div class="ib-select-field" data-field-kategori>
        <span class="form-label">Jenis ibadah</span>
        <div class="ib-select" data-ib-select="kategori">
          <input type="hidden" name="kategori" value="sunnah" data-ib-select-input>
          <button type="button" class="ib-select-trigger" aria-haspopup="listbox" aria-expanded="false" aria-label="Pilih jenis ibadah">
            <span class="ib-select-value" data-ib-select-value></span>
            <svg class="ib-select-chevron" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
          </button>
          <ul class="ib-select-menu" role="listbox" tabindex="-1">
            <?php foreach (IBADAH_KATEGORI as $kunci => $label): ?>
              <?php $km = $ibKategoriMeta[$kunci] ?? $ibKategoriMeta['lainnya']; ?>
              <li class="ib-select-option<?= $kunci === 'sunnah' ? ' is-selected' : '' ?>" role="option" aria-selected="<?= $kunci === 'sunnah' ? 'true' : 'false' ?>" tabindex="-1" data-value="<?= e($kunci) ?>">
                <span class="ib-opt-badge <?= e($km['class']) ?>" aria-hidden="true">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?= $km['icon'] ?></svg>
                </span>
                <span class="ib-opt-text">
                  <span class="ib-opt-label"><?= e($label) ?></span>
                  <span class="ib-opt-sub"><?= e($km['sub']) ?></span>
                </span>
                <svg class="ib-select-check" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>

      <div class="ib-select-field">
        <span class="form-label">Periode</span>
        <div class="ib-select" data-ib-select="periode">
          <input type="hidden" name="periode" value="harian" data-ib-select-input>
          <button type="button" class="ib-select-trigger" aria-haspopup="listbox" aria-expanded="false" aria-label="Pilih periode target">
            <span class="ib-select-value" data-ib-select-value></span>
            <svg class="ib-select-chevron" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
          </button>
          <ul class="ib-select-menu" role="listbox" tabindex="-1">
            <?php foreach ($ibPeriodeMeta as $pVal => $pm): ?>
              <li class="ib-select-option<?= $pVal === 'harian' ? ' is-selected' : '' ?>" role="option" aria-selected="<?= $pVal === 'harian' ? 'true' : 'false' ?>" tabindex="-1" data-value="<?= e($pVal) ?>">
                <span class="ib-opt-badge <?= e($pm['class']) ?>" aria-hidden="true">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?= $pm['icon'] ?></svg>
                </span>
                <span class="ib-opt-text">
                  <span class="ib-opt-label"><?= e($pm['label']) ?></span>
                  <span class="ib-opt-sub"><?= e($pm['sub']) ?></span>
                </span>
                <svg class="ib-select-check" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>

      <label class="form-label" data-field-jumlah><span data-label-jumlah>Jumlah target</span>
        <input class="form-control" type="number" name="jumlah" min="1" value="1" required>
      </label>
      <div class="ib-modal-actions">
        <button type="button" class="btn-app-secondary" data-modal-close>Batal</button>
        <button type="submit" class="btn-app-primary">Simpan</button>
      </div>
    </form>
  </dialog>

  <script src="<?= e(app_url('assets/js/app.js')) ?>" defer></script>
  <script src="<?= e(app_url('assets/js/ibadah.js')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/js/ibadah.js')) ?>" defer></script>
</body>
</html>
