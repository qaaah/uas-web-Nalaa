/**
 * Nalaa — Notifikasi & konfirmasi
 * 1. Pesan hijau/merah melayang di atas dan hilang sendiri
 * 2. Form ber-atribut data-confirm memakai dialog Nalaa, bukan popup browser
 */
const LAMA_NOTIF_MS = 45000; // 45 detik. Ubah angka ini jika ingin lebih singkat.

document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.app-content .dash-alert[role="alert"]').forEach((alert) => {
    const text = document.createElement('span');
    text.className = 'nt-text';
    text.textContent = alert.textContent.trim();
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'nt-close';
    close.setAttribute('aria-label', 'Tutup notifikasi');
    close.textContent = '\u00d7';
    close.addEventListener('click', () => alert.remove());
    alert.replaceChildren(text, close);
    setTimeout(() => alert.remove(), LAMA_NOTIF_MS);
  });

  initTopbarSearch();
});

function initTopbarSearch() {
  const wrap = document.querySelector('[data-topbar-search]');
  if (!wrap) return;

  const input = wrap.querySelector('.topbar-search-input');
  const results = wrap.querySelector('[data-topbar-results]');
  const baseUrl = (wrap.dataset.baseUrl || '').replace(/\/$/, '');
  if (!input || !results) return;

  const pages = [
    { title: 'Dashboard', desc: 'Ringkasan harian', path: 'pages/dashboard.php', keys: 'beranda home ringkasan' },
    { title: 'Islamic Calendar', desc: 'Kalender Hijriah & sunnah', path: 'pages/calendar.php', keys: 'kalender hijriah puasa sunnah' },
    { title: 'Ibadah Tracker', desc: 'Target & checklist ibadah', path: 'pages/ibadah.php', keys: 'shalat tilawah dzikir streak' },
    { title: 'Menstrual Cycle', desc: 'Catatan haid & wellness', path: 'pages/menstrual.php', keys: 'haid siklus menstruasi wellness' },
    { title: 'Qadha Tracker', desc: 'Utang & pelunasan puasa', path: 'pages/qadha.php', keys: 'utang puasa qadha' },
    { title: 'Ramadan Reminder', desc: 'Countdown, sahur & buka', path: 'pages/ramadan.php', keys: 'ramadan ramadhan imsak sahur buka' },
    { title: 'Profile', desc: 'Data diri & foto profil', path: 'pages/profile.php', keys: 'akun foto profil password' },
    { title: 'Settings', desc: 'Preferensi & koreksi Hijriah', path: 'pages/settings.php', keys: 'pengaturan koreksi notifikasi' },
  ];

  let activeIndex = -1;

  const closeResults = () => {
    results.hidden = true;
    results.innerHTML = '';
    activeIndex = -1;
  };

  const render = (query) => {
    const q = query.trim().toLowerCase();
    if (q === '') {
      closeResults();
      return;
    }

    const matched = pages.filter((p) =>
      p.title.toLowerCase().includes(q) ||
      p.desc.toLowerCase().includes(q) ||
      p.keys.includes(q)
    );

    results.innerHTML = '';
    activeIndex = -1;

    if (!matched.length) {
      const empty = document.createElement('div');
      empty.className = 'topbar-search-empty';
      empty.textContent = 'Halaman tidak ditemukan.';
      results.appendChild(empty);
      results.hidden = false;
      return;
    }

    matched.forEach((item) => {
      const a = document.createElement('a');
      a.className = 'topbar-search-item';
      a.href = `${baseUrl}/${item.path}`;
      const titleSpan = document.createElement('span');
      titleSpan.textContent = item.title;
      const descEl = document.createElement('small');
      descEl.textContent = item.desc;
      a.append(titleSpan, descEl);
      results.appendChild(a);
    });

    results.hidden = false;
  };

  input.addEventListener('input', () => render(input.value));
  input.addEventListener('focus', () => { if (input.value.trim() !== '') render(input.value); });

  input.addEventListener('keydown', (e) => {
    const items = Array.from(results.querySelectorAll('.topbar-search-item'));
    if (!items.length) return;

    if (e.key === 'ArrowDown') {
      e.preventDefault();
      activeIndex = (activeIndex + 1) % items.length;
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      activeIndex = (activeIndex - 1 + items.length) % items.length;
    } else if (e.key === 'Enter') {
      e.preventDefault();
      const target = items[activeIndex >= 0 ? activeIndex : 0];
      if (target) window.location.href = target.href;
      return;
    } else if (e.key === 'Escape') {
      closeResults();
      return;
    } else {
      return;
    }

    items.forEach((el, idx) => el.classList.toggle('is-active', idx === activeIndex));
  });

  document.addEventListener('click', (e) => {
    if (!wrap.contains(e.target)) closeResults();
  });
}

// Fase capture: berjalan lebih dulu daripada popup bawaan di script halaman
document.addEventListener('submit', (event) => {
  const form = event.target;
  if (!form.dataset.confirm) return;
  event.preventDefault();
  event.stopPropagation();
  bukaKonfirmasi(form);
}, true);

function bukaKonfirmasi(form) {
  const dialog = document.createElement('dialog');
  dialog.className = 'nt-dialog';
  dialog.innerHTML = `
    <span class="nt-icon" aria-hidden="true">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v5M14 11v5"/></svg>
    </span>
    <h3></h3>
    <p>Pastikan pilihanmu sudah benar.</p>
    <div class="nt-actions">
      <button type="button" class="btn-app-secondary" data-no>Tidak</button>
      <button type="button" class="btn-app-rose" data-yes></button>
    </div>`;
  dialog.querySelector('h3').textContent = form.dataset.confirm;
  dialog.querySelector('[data-yes]').textContent = form.dataset.confirm.startsWith('Batalkan') ? 'Ya, batalkan' : 'Ya, hapus';
  dialog.querySelector('[data-no]').addEventListener('click', () => dialog.close());
  dialog.querySelector('[data-yes]').addEventListener('click', () => {
    try { sessionStorage.setItem('ibadahScroll', String(window.scrollY)); } catch (error) { /* abaikan */ }
    form.submit();
  });
  dialog.addEventListener('close', () => dialog.remove());
  document.body.appendChild(dialog);
  dialog.showModal();
}
