/**
 * Nalaa — Script Interaktif Halaman Islamic Calendar
 * Fitur:
 * 1. Memilih tanggal pada grid dan memperbarui panel detail tanggal secara instan
 * 2. Menampilkan loading state saat berpindah bulan / kembali ke hari ini
 */

document.addEventListener('DOMContentLoaded', () => {
  initCalendarDateSelection();
  initCalendarLoadingState();
});

/**
 * Mengaktifkan klik pada setiap sel tanggal untuk menampilkan detailnya
 */
function initCalendarDateSelection() {
  const cells = document.querySelectorAll('.cal-cell[data-date]');
  const detailDateEl = document.getElementById('calDetailDate');
  const detailChipsEl = document.getElementById('calDetailChips');
  const detailNoteEl = document.getElementById('calDetailNote');

  if (!cells.length || !detailDateEl || !detailChipsEl || !detailNoteEl) {
    return;
  }

  cells.forEach((cell) => {
    cell.addEventListener('click', () => {
      // Perbarui status seleksi
      cells.forEach((item) => {
        item.classList.remove('is-selected');
        item.setAttribute('aria-pressed', 'false');
      });
      cell.classList.add('is-selected');
      cell.setAttribute('aria-pressed', 'true');

      // Ambil data dari atribut HTML sel
      const labelId = cell.dataset.labelId || cell.dataset.date;
      const hijriLabel = cell.dataset.hijri || '';
      const majorEvent = cell.dataset.major || '';
      const isToday = cell.dataset.isToday === '1';
      const note = cell.dataset.note || '';

      let fastingList = [];
      try {
        fastingList = JSON.parse(cell.dataset.fasting || '[]');
      } catch (err) {
        fastingList = [];
      }

      // Perbarui judul tanggal
      detailDateEl.textContent = labelId;

      // Perbarui chip informasi
      detailChipsEl.innerHTML = '';

      if (hijriLabel) {
        detailChipsEl.appendChild(createChip(hijriLabel, 'chip-gold'));
      } else {
        detailChipsEl.appendChild(createChip('Tanggal Hijriah belum tersedia', 'chip-neutral'));
      }

      if (isToday) {
        detailChipsEl.appendChild(createChip('Hari ini', 'chip-dark'));
      }

      if (majorEvent) {
        detailChipsEl.appendChild(createChip(majorEvent, 'chip-gold'));
      }

      if (Array.isArray(fastingList)) {
        fastingList.forEach((item) => {
          if (item && item.label) {
            detailChipsEl.appendChild(createChip(item.label, 'chip-blue'));
          }
        });
      }

      // Perbarui catatan detail
      detailNoteEl.textContent = note;
    });
  });
}

/**
 * Helper membuat elemen chip dengan aman (anti XSS)
 */
function createChip(text, variantClass) {
  const span = document.createElement('span');
  span.className = `chip ${variantClass}`;
  span.textContent = text;
  return span;
}

/**
 * Menampilkan overlay loading saat berpindah bulan atau menekan tombol Coba lagi
 */
function initCalendarLoadingState() {
  const loadingOverlay = document.getElementById('calLoading');
  const navLinks = document.querySelectorAll('[data-cal-nav]');

  if (!loadingOverlay || !navLinks.length) {
    return;
  }

  navLinks.forEach((link) => {
    link.addEventListener('click', () => {
      loadingOverlay.classList.add('is-visible');
      loadingOverlay.setAttribute('aria-hidden', 'false');
    });
  });

  // Sembunyikan overlay jika pengguna kembali memakai tombol Back browser (bfcache)
  window.addEventListener('pageshow', () => {
    loadingOverlay.classList.remove('is-visible');
    loadingOverlay.setAttribute('aria-hidden', 'true');
  });
}
