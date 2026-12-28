/**
 * Nalaa — Script halaman Ibadah Tracker
 * Fitur:
 * 1. Modal tambah & edit target
 * 2. Konfirmasi hapus target
 * 3. Pencarian lewat topbar
 * 4. Posisi scroll dipertahankan setelah mencentang
 */

document.addEventListener('DOMContentLoaded', () => {
  initTargetModal();
  initDeleteConfirm();
  initIbadahSearch();
  initScrollRestore();
});

/**
 * Membuka modal target; batas jumlah menyesuaikan jenis ibadah dan periode
 */
function initTargetModal() {
  const modal = document.getElementById('targetModal');
  if (!modal) return;

  const form = modal.querySelector('form');
  const { sumber, periode, jumlah } = form.elements;
  const aturBatas = () => {
    jumlah.max = sumber.selectedOptions[0].dataset[periode.value];
  };
  sumber.addEventListener('change', aturBatas);
  periode.addEventListener('change', aturBatas);

  document.querySelectorAll('[data-target-open]').forEach((button) => {
    button.addEventListener('click', () => {
      form.reset();
      form.elements.id.value = button.dataset.id || '';
      form.elements.nama_target.value = button.dataset.nama || '';
      sumber.value = button.dataset.sumber || 'tilawah';
      periode.value = button.dataset.periode || 'harian';
      jumlah.value = button.dataset.jumlah || 1;
      modal.querySelector('[data-modal-title]').textContent = button.dataset.id ? 'Edit target' : 'Tambah target';
      aturBatas();
      modal.showModal();
    });
  });

  modal.querySelector('[data-modal-close]').addEventListener('click', () => modal.close());
}

/**
 * Meminta konfirmasi sebelum form hapus dikirim
 */
function initDeleteConfirm() {
  document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
  });
}

/**
 * Kolom pencarian di topbar menyaring checklist dan target
 */
function initIbadahSearch() {
  const search = document.querySelector('.topbar-search-input');
  if (!search) return;

  search.addEventListener('input', () => {
    const query = search.value.trim().toLowerCase();
    document.querySelectorAll('[data-searchable]').forEach((row) => {
      row.hidden = query !== '' && !row.dataset.searchable.includes(query);
    });
  });
}

/**
 * Halaman dimuat ulang setelah mencentang, jadi posisi scroll disimpan
 */
function initScrollRestore() {
  try {
    const y = sessionStorage.getItem('ibadahScroll');
    if (y !== null) {
      sessionStorage.removeItem('ibadahScroll');
      window.scrollTo(0, Number(y));
    }
    document.addEventListener('submit', (event) => {
      if (!event.defaultPrevented) sessionStorage.setItem('ibadahScroll', String(window.scrollY));
    });
  } catch (error) {
    // sessionStorage tidak tersedia: abaikan
  }
}
