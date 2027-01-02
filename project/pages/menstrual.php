<?php
/**
 * Halaman Menstrual Cycle
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/services/cycle.php';

require_login();

$userId = current_user_object_id();
$flash = get_flash();

$today = aladhan_jakarta_now();
$todayYmd = $today->format('Y-m-d');
$date = cycle_parse($_GET['tanggal'] ?? null) ?? $today;
$tanggal = $date->format('Y-m-d');
$semua = isset($_GET['semua']);

cycle_sync_qadha($userId);
$cycles = cycle_all($userId);
$ringkas = cycle_summary($cycles);

// Catatan yang sedang diisi di form: dipilih untuk diubah, mencakup tanggal terpilih, atau yang masih berlangsung
$diTanggal = cycle_find($cycles, $tanggal);
$berlangsung = null;
$edit = null;
foreach ($cycles as $c) {
    if (!empty($c['haid_berlangsung'])) {
        $berlangsung = $c;
    }
    if ((string) $c['_id'] === ($_GET['edit'] ?? '')) {
        $edit = $c;
    }
}
$form = $edit ?? $diTanggal ?? $berlangsung;

$log = [];
$wellnessHistory = [];
$wellnessError = false;
try {
    cycle_ensure_migrated($userId);
    $wellnessCol = mongo_collection('menstrual');
    $log = $wellnessCol->findOne(['userId' => $userId, 'doc_type' => 'wellness', 'tanggal' => $tanggal], CYCLE_ARRAY_MAP) ?? [];
    $wellnessHistory = $wellnessCol->find(
        ['userId' => $userId, 'doc_type' => 'wellness'],
        ['sort' => ['tanggal' => -1], 'limit' => 10] + CYCLE_ARRAY_MAP
    )->toArray();
} catch (\Throwable $e) {
    error_log('Menstrual wellness: ' . $e->getMessage());
    $wellnessError = true;
}
$tidur = (int) ($log['tidur_menit'] ?? 0);
$air = (int) ($log['air_gelas'] ?? 0);

// Kalender mulai hari Minggu, termasuk sisa hari dari bulan sebelum & sesudahnya
$awalBulan = $date->modify('first day of this month');
$akhirBulan = $date->modify('last day of this month');
$awalGrid = $awalBulan->modify('-' . (int) $awalBulan->format('w') . ' days');
$akhirGrid = $akhirBulan->modify('+' . (6 - (int) $akhirBulan->format('w')) . ' days');
$namaBulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

$hijriAwal = aladhan_get_date_hijri($awalBulan);
$hijriAkhir = aladhan_get_date_hijri($akhirBulan);
$labelHijri = '';
if ($hijriAwal !== null && $hijriAkhir !== null) {
    $labelHijri = ($hijriAwal['hijri_month'] === $hijriAkhir['hijri_month'] ? '' : $hijriAwal['hijri_month_name'] . ' – ')
        . $hijriAkhir['hijri_month_name'] . ' ' . $hijriAkhir['hijri_year'] . ' H';
}
$hijriTanggal = aladhan_get_date_hijri($date);

// Hari ke- berapa tanggal terpilih, dihitung dari haid terakhir sebelum tanggal itu
$hariSiklus = null;
foreach ($cycles as $c) {
    if ($c['tanggal_mulai'] <= $tanggal) {
        $hariSiklus = cycle_diff($c['tanggal_mulai'], $tanggal) + 1;
    }
}

$link = static fn (string $tgl, string $extra = ''): string => app_url('pages/menstrual.php') . '?tanggal=' . $tgl . $extra;
$pendek = static fn (string $ymd): string => aladhan_short_gregorian_id($ymd);
$hidden = static function (string $action) use ($tanggal): string {
    return csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '">'
        . '<input type="hidden" name="tanggal" value="' . e($tanggal) . '">';
};
$ikon = static function (string $nama): string {
    $path = [
        'tetes' => '<path d="M12 3s6.5 7 6.5 11.5a6.5 6.5 0 0 1-13 0C5.5 10 12 3 12 3z"/>',
        'edit'  => '<path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'hapus' => '<path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v5M14 11v5"/>',
    ][$nama];

    return '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
};
$css = ['style', 'components', 'animations', 'dashboard', 'notif', 'ibadah', 'menstrual'];

$calendarUrl = app_url('pages/calendar.php?month=' . (int) $date->format('n') . '&year=' . (int) $date->format('Y'));

$activeMenu = 'cycle';
$pageTitle = 'Menstrual Cycle';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= e(app_url('assets/images/nalaa-logo.png')) ?>?v=1">
  <link rel="apple-touch-icon" sizes="180x180" href="<?= e(app_url('assets/images/nalaa-logo.png')) ?>?v=1">
  <title>Menstrual Cycle — Nalaa</title>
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

        <div class="dash-grid">
          <!-- Kolom Kiri: kalender & riwayat -->
          <div class="dash-col-main">
            <section class="dash-card cy-cal-card">
              <div class="cy-cal-header">
                <div>
                  <h2 class="cy-month-title"><?= e($namaBulan[(int) $date->format('n')] . ' ' . $date->format('Y')) ?></h2>
                  <p class="cy-hijri-range">Kalender siklus<?= $labelHijri !== '' ? ' · ' . e($labelHijri) : '' ?></p>
                </div>
                <div class="cy-nav-controls">
                  <a class="btn-app-secondary cy-btn-today" href="<?= e($link($todayYmd)) ?>">Hari ini</a>
                  <a class="cy-nav-btn" href="<?= e($link($awalBulan->modify('-1 month')->format('Y-m-d'))) ?>" aria-label="Bulan sebelumnya" title="Bulan sebelumnya">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
                  </a>
                  <a class="cy-nav-btn" href="<?= e($link($awalBulan->modify('+1 month')->format('Y-m-d'))) ?>" aria-label="Bulan berikutnya" title="Bulan berikutnya">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
                  </a>
                </div>
              </div>

              <div class="cy-cal-legend" aria-label="Legenda penanda kalender siklus">
                <span class="cy-legend-item"><i class="cy-dot"></i>Haid</span>
                <span class="cy-legend-item"><i class="cy-dot is-today-badge"></i>Hari ini</span>
                <span class="cy-legend-item"><i class="cy-dot is-selected-ring"></i>Tanggal terpilih</span>
              </div>

              <div class="cy-weekdays" aria-hidden="true">
                <?php foreach (['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'] as $nama): ?>
                  <span><?= $nama ?></span>
                <?php endforeach; ?>
              </div>

              <div class="cy-cal" role="grid" aria-label="Kalender siklus <?= e($namaBulan[(int) $date->format('n')] . ' ' . $date->format('Y')) ?>">
                <?php for ($d = $awalGrid; $d <= $akhirGrid; $d = $d->modify('+1 day')): ?>
                  <?php
                    $ymd = $d->format('Y-m-d');
                    $h = aladhan_get_date_hijri($d);
                    $haid = cycle_find($cycles, $ymd) !== null;
                    $kelas = ($haid ? ' is-haid' : '') . ($ymd === $tanggal ? ' is-selected' : '') . ($ymd === $todayYmd ? ' is-today' : '') . ($d->format('n') !== $date->format('n') ? ' is-out' : '');
                  ?>
                  <a class="cy-day<?= $kelas ?>" href="<?= e($link($ymd)) ?>" aria-label="<?= e(format_tanggal_indonesia($ymd) . ($haid ? ', haid' : '')) ?>">
                    <?php if ($h !== null): ?>
                      <small class="cy-h-day"><?= (int) $h['hijri_day'] ?> H</small>
                    <?php endif; ?>
                    <span class="cy-num"><?= e($d->format('j')) ?></span>
                    <span class="cy-day-bottom" aria-hidden="true">
                      <?php if ($haid): ?><i class="cy-dot"></i><?php endif; ?>
                    </span>
                  </a>
                <?php endfor; ?>
              </div>

              <div class="cy-picked">
                <div class="ib-grow">
                  <div class="cy-label">Tanggal terpilih</div>
                  <div class="cy-picked-date"><?= e(format_tanggal_indonesia($tanggal)) ?></div>
                  <div class="dash-chips cy-chips">
                    <?php if ($hijriTanggal !== null): ?><span class="chip chip-gold"><?= e($hijriTanggal['hijri_label']) ?></span><?php endif; ?>
                    <?php if ($hariSiklus !== null && $tanggal <= $todayYmd): ?><span class="chip chip-neutral">Hari ke-<?= $hariSiklus ?> siklus</span><?php endif; ?>
                  </div>
                  <div class="ib-sub"><?= $diTanggal ? 'Tercatat sebagai hari haid.' : 'Tidak ada catatan haid di tanggal ini.' ?></div>
                </div>
                <div class="cy-picked-actions">
                  <?php
                    $bisaSelesai = $berlangsung !== null && $tanggal >= $berlangsung['tanggal_mulai'] && $tanggal <= cycle_end($berlangsung);
                    $bisaMulai = $berlangsung === null && $diTanggal === null && $tanggal <= $todayYmd;
                  ?>
                  <?php if ($bisaSelesai || $bisaMulai): ?>
                    <form method="post" action="<?= e(app_url('actions/menstrual.php')) ?>">
                      <?= $hidden('simpan_haid') ?>
                      <?php if ($bisaSelesai): ?>
                        <input type="hidden" name="id" value="<?= e((string) $berlangsung['_id']) ?>">
                        <input type="hidden" name="tanggal_mulai" value="<?= e($berlangsung['tanggal_mulai']) ?>">
                        <input type="hidden" name="tanggal_selesai" value="<?= e($tanggal) ?>">
                      <?php else: ?>
                        <input type="hidden" name="tanggal_mulai" value="<?= e($tanggal) ?>">
                        <?php if (cycle_diff($tanggal, $todayYmd) < CYCLE_MAKS_HAID): ?>
                          <input type="hidden" name="haid_berlangsung" value="1">
                        <?php else: ?>
                          <input type="hidden" name="tanggal_selesai" value="<?= e($tanggal) ?>">
                        <?php endif; ?>
                      <?php endif; ?>
                      <button type="submit" class="cy-btn"><?= $ikon('tetes') ?> <?= $bisaSelesai ? 'Tandai selesai haid di tanggal ini' : 'Tandai mulai haid di tanggal ini' ?></button>
                    </form>
                  <?php endif; ?>
                  <a class="btn-app-secondary cy-cal-link" href="<?= e($calendarUrl) ?>">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="3"/><path d="M16 2v4M8 2v4M3 9.5h18"/></svg>
                    Lihat di Islamic Calendar
                  </a>
                </div>
              </div>
            </section>

            <section class="dash-card">
              <div class="dash-card-head">
                <div>
                  <h3 class="dash-card-title">Riwayat siklus</h3>
                  <div class="ib-sub">Panjang siklus dihitung dari hari pertama haid ke hari pertama haid berikutnya.</div>
                </div>
                <?php if (count($ringkas['riwayat']) > 4): ?>
                  <a class="dash-card-link" href="<?= e($link($tanggal, $semua ? '' : '&semua=1')) ?>"><?= $semua ? 'Ringkas' : 'Semua riwayat &rsaquo;' ?></a>
                <?php endif; ?>
              </div>

              <div class="cy-stats">
                <div class="ib-stat"><span>Rata-rata siklus</span><strong><?= $ringkas['rata_siklus'] ? $ringkas['rata_siklus'] . ' hari' : '—' ?></strong></div>
                <div class="ib-stat"><span>Rata-rata haid</span><strong><?= $ringkas['rata_haid'] ? $ringkas['rata_haid'] . ' hari' : '—' ?></strong></div>
                <div class="ib-stat"><span>Keteraturan</span><strong><?= e($ringkas['keteraturan']) ?></strong></div>
              </div>

              <?php if (!$ringkas['riwayat']): ?>
                <p class="ib-sub">Belum ada riwayat. Catat haid pertamamu lewat form Catat haid.</p>
              <?php endif; ?>

              <?php foreach ($semua ? $ringkas['riwayat'] : array_slice($ringkas['riwayat'], 0, 4) as $r): ?>
                <?php
                  $c = $r['data'];
                  $label = $pendek($c['tanggal_mulai']) . ' – ' . ($r['akhir'] ? $pendek($r['akhir']) . ' ' . substr($r['akhir'], 0, 4) : 'sekarang');
                  $ramadan = cycle_ramadan($c);
                  $total = $r['panjang'] ?? max($ringkas['rata_siklus'] ?? 28, $r['haid']);
                ?>
                <div class="cy-history" data-searchable="<?= e(mb_strtolower($label)) ?>">
                  <div class="ib-grow">
                    <div class="cy-history-top">
                      <span class="ib-name"><?= e($label) ?></span>
                      <?php if ($ramadan['jumlah'] > 0): ?>
                        <span class="chip chip-gold">Ramadan <?= (int) $ramadan['tahun'] ?> · +<?= $ramadan['jumlah'] ?> hari qadha</span>
                      <?php else: ?>
                        <span class="ib-sub"><?= $r['panjang'] ? $r['panjang'] . ' hari · ' : '' ?>haid <?= $r['haid'] ?> hari</span>
                      <?php endif; ?>
                    </div>
                    <div class="ib-bar cy-bar"><span style="width: <?= min(100, (int) round($r['haid'] / $total * 100)) ?>%"></span></div>
                  </div>
                  <a class="ib-icon cy-icon" href="<?= e($link($c['tanggal_mulai'], '&edit=' . (string) $c['_id'])) ?>" aria-label="Edit catatan <?= e($label) ?>"><?= $ikon('edit') ?></a>
                  <form method="post" action="<?= e(app_url('actions/menstrual.php')) ?>" data-confirm="Hapus catatan haid ini?">
                    <?= $hidden('hapus_haid') ?>
                    <input type="hidden" name="id" value="<?= e((string) $c['_id']) ?>">
                    <button type="submit" class="ib-icon is-danger" aria-label="Hapus catatan <?= e($label) ?>"><?= $ikon('hapus') ?></button>
                  </form>
                </div>
              <?php endforeach; ?>
              <div class="ib-sub cy-legend"><i class="cy-box is-haid"></i> Hari haid <i class="cy-box"></i> Sisa siklus</div>
            </section>
          </div>

          <!-- Kolom Kanan: status, form, wellness -->
          <div class="dash-col-side">
            <section class="dash-card">
              <div class="dash-card-head">
                <h3 class="dash-card-title">Cycle status</h3>
                <span class="chip <?= $ringkas['sedang_haid'] ? 'chip-rose' : 'chip-neutral' ?>"><?= $ringkas['sedang_haid'] ? 'Sedang haid' : 'Tidak sedang haid' ?></span>
              </div>
              <?php if ($ringkas['terakhir']): ?>
                <?php $t = $ringkas['terakhir']; ?>
                <div class="cy-day-count"><strong>Hari ke-<?= $ringkas['hari_ke'] ?></strong> <span class="ib-sub">dalam siklus ini</span></div>
                <p class="ib-sub">Haid terakhir <?= e($pendek($t['tanggal_mulai'])) ?> – <?= !empty($t['haid_berlangsung']) ? 'sekarang' : e($pendek(cycle_end($t))) ?> (<?= cycle_diff($t['tanggal_mulai'], cycle_end($t)) + 1 ?> hari).</p>
              <?php else: ?>
                <p class="ib-sub">Belum ada catatan haid.</p>
              <?php endif; ?>
              <div class="cy-two">
                <div class="ib-stat"><span>Rata-rata siklus</span><strong><?= $ringkas['rata_siklus'] ? $ringkas['rata_siklus'] . ' hari' : '—' ?></strong></div>
                <div class="ib-stat">
                  <span>Haid berikutnya</span>
                  <strong><?= $ringkas['berikutnya'] ? '± ' . e($pendek($ringkas['berikutnya'])) : '—' ?></strong>
                  <?php if ($ringkas['sisa'] !== null): ?>
                    <span><?= $ringkas['sisa'] >= 0 ? $ringkas['sisa'] . ' hari lagi' : 'lewat ' . abs($ringkas['sisa']) . ' hari' ?></span>
                  <?php endif; ?>
                </div>
              </div>
              <p class="ib-sub"><?= $ringkas['berikutnya'] ? 'Estimasi dihitung dari ' . $ringkas['jumlah_data'] . ' siklus terakhir.' : 'Estimasi muncul setelah minimal ' . CYCLE_MIN_CATATAN . ' haid tercatat.' ?></p>
            </section>

            <section class="dash-card" id="catat">
              <div class="dash-card-head">
                <h3 class="dash-card-title"><?= $form ? 'Ubah catatan haid' : 'Catat haid' ?></h3>
                <span class="card-icon-badge is-rose" aria-hidden="true"><?= $ikon('tetes') ?></span>
              </div>
              <form method="post" action="<?= e(app_url('actions/menstrual.php')) ?>" class="cy-form">
                <?= $hidden('simpan_haid') ?>
                <input type="hidden" name="id" value="<?= $form ? e((string) $form['_id']) : '' ?>">
                <label class="form-label">Tanggal mulai
                  <input class="form-control" type="date" name="tanggal_mulai" max="<?= e($todayYmd) ?>" value="<?= e($form['tanggal_mulai'] ?? min($tanggal, $todayYmd)) ?>" required>
                </label>
                <label class="form-label">Tanggal selesai
                  <input class="form-control" type="date" name="tanggal_selesai" max="<?= e($todayYmd) ?>" value="<?= e($form['tanggal_selesai'] ?? '') ?>">
                </label>
                <label class="cy-check">
                  <input type="checkbox" name="haid_berlangsung" value="1" <?= !empty($form['haid_berlangsung']) ? 'checked' : '' ?>>
                  Haid masih berlangsung
                </label>
                <p class="cy-note">Jika bertepatan dengan Ramadan, hari haid otomatis ditambahkan ke Qadha Tracker sebagai utang puasa.</p>
                <div class="cy-actions">
                  <button type="submit" class="cy-btn ib-grow">Simpan</button>
                  <a class="btn-app-secondary" href="<?= e($link($tanggal)) ?>">Batal</a>
                </div>
              </form>
            </section>

            <section class="dash-card" id="wellnessLog">
              <div class="dash-card-head">
                <div>
                  <h3 class="dash-card-title">Wellness log</h3>
                  <div class="ib-sub"><?= e(format_tanggal_indonesia($tanggal)) ?></div>
                </div>
                <?php if (!empty($log)): ?>
                  <span class="chip chip-rose">Tersimpan</span>
                <?php endif; ?>
              </div>

              <?php if ($wellnessError): ?>
                <div class="form-alert is-visible form-alert-error" role="alert">
                  Data Wellness Log belum dapat dimuat dari MongoDB. Pastikan layanan database aktif.
                </div>
              <?php endif; ?>

              <form method="post" action="<?= e(app_url('actions/menstrual.php')) ?>" class="cy-form">
                <?= $hidden('wellness') ?>
                <div class="cy-label">Suasana hati</div>
                <div class="cy-options">
                  <?php foreach (CYCLE_MOOD as $mood): ?>
                    <label><input type="radio" name="suasana_hati" value="<?= e($mood) ?>" <?= ($log['suasana_hati'] ?? '') === $mood ? 'checked' : '' ?>><span><?= e($mood) ?></span></label>
                  <?php endforeach; ?>
                </div>
                <div class="cy-label">Gejala</div>
                <div class="cy-options">
                  <?php foreach (CYCLE_GEJALA as $g): ?>
                    <label><input type="checkbox" name="gejala[]" value="<?= e($g) ?>" <?= in_array($g, $log['gejala'] ?? [], true) ? 'checked' : '' ?>><span><?= e($g) ?></span></label>
                  <?php endforeach; ?>
                </div>
                <div class="cy-stepper" data-stepper data-step="30" data-max="1440" data-format="tidur">
                  <div class="ib-grow"><div class="ib-name">Tidur</div><div class="ib-sub">Target 8 jam</div></div>
                  <button type="button" class="ib-square" data-delta="-1" aria-label="Kurangi tidur">&minus;</button>
                  <output><?= intdiv($tidur, 60) ?> j <?= $tidur % 60 ?> m</output>
                  <button type="button" class="ib-square" data-delta="1" aria-label="Tambah tidur">+</button>
                  <input type="hidden" name="tidur_menit" value="<?= $tidur ?>">
                </div>
                <div class="cy-stepper" data-stepper data-step="1" data-max="30" data-format="air">
                  <div class="ib-grow"><div class="ib-name">Air minum</div><div class="ib-sub">Target 8 gelas</div></div>
                  <button type="button" class="ib-square" data-delta="-1" aria-label="Kurangi air">&minus;</button>
                  <output><?= $air ?>/8</output>
                  <button type="button" class="ib-square" data-delta="1" aria-label="Tambah air">+</button>
                  <input type="hidden" name="air_gelas" value="<?= $air ?>">
                </div>
                <label class="form-label">Catatan
                  <textarea class="form-control" name="catatan" rows="3" maxlength="500" placeholder="Tulis hal yang ingin diingat hari ini"><?= e($log['catatan'] ?? '') ?></textarea>
                </label>
                <button type="submit" class="btn-app-secondary btn-app-block" <?= $tanggal > $todayYmd ? 'disabled' : '' ?>>Simpan catatan</button>
              </form>

              <div class="cy-well-history">
                <div class="cy-label">Riwayat wellness log</div>
                <?php if ($wellnessError): ?>
                  <p class="ib-sub">Riwayat belum bisa ditampilkan karena terjadi kendala koneksi database.</p>
                <?php elseif (empty($wellnessHistory)): ?>
                  <div class="cy-well-empty">
                    <p class="ib-sub">Belum ada catatan wellness log yang tersimpan. Pilih tanggal lalu simpan catatan harianmu di atas.</p>
                  </div>
                <?php else: ?>
                  <div class="cy-well-list">
                    <?php foreach ($wellnessHistory as $wl): ?>
                      <?php
                        $wlDate = (string) ($wl['tanggal'] ?? '');
                        $wlMood = (string) ($wl['suasana_hati'] ?? '');
                        $wlGejala = is_array($wl['gejala'] ?? null) ? $wl['gejala'] : [];
                        $wlTidur = (int) ($wl['tidur_menit'] ?? 0);
                        $wlAir = (int) ($wl['air_gelas'] ?? 0);
                        $wlCatatan = trim((string) ($wl['catatan'] ?? ''));
                      ?>
                      <a class="cy-well-item<?= $wlDate === $tanggal ? ' is-current' : '' ?>" href="<?= e($link($wlDate, '#wellnessLog')) ?>">
                        <div class="cy-well-top">
                          <span class="ib-name"><?= e(format_tanggal_indonesia($wlDate)) ?></span>
                          <?php if ($wlMood !== ''): ?>
                            <span class="chip chip-rose"><?= e($wlMood) ?></span>
                          <?php endif; ?>
                        </div>
                        <div class="cy-well-meta">
                          <span>Tidur <?= intdiv($wlTidur, 60) ?>j <?= $wlTidur % 60 ?>m</span>
                          <span>&middot;</span>
                          <span>Air <?= $wlAir ?>/8 gelas</span>
                          <?php if (!empty($wlGejala)): ?>
                            <span>&middot;</span>
                            <span><?= e(implode(', ', $wlGejala)) ?></span>
                          <?php endif; ?>
                        </div>
                        <?php if ($wlCatatan !== ''): ?>
                          <p class="cy-well-note"><?= e($wlCatatan) ?></p>
                        <?php endif; ?>
                      </a>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
            </section>
          </div>
        </div>
      </main>

      <?php include dirname(__DIR__) . '/includes/footer.php'; ?>
    </div>
  </div>

  <script src="<?= e(app_url('assets/js/app.js')) ?>" defer></script>
  <script src="<?= e(app_url('assets/js/menstrual.js')) ?>?v=<?= e((string) filemtime(dirname(__DIR__) . '/assets/js/menstrual.js')) ?>" defer></script>
</body>
</html>
