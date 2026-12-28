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
});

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
