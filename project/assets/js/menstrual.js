/**
 * Nalaa — Script halaman Menstrual Cycle
 * Fitur:
 * 1. Tombol tambah/kurang tidur & air minum
 * 2. Konfirmasi hapus catatan
 * 3. Form haid: tanggal selesai nonaktif saat haid masih berlangsung
 * 4. Pencarian riwayat lewat topbar
 */

document.addEventListener('DOMContentLoaded', () => {
  initSteppers();
  initDeleteConfirm();
  initOngoingToggle();
  initHistorySearch();
});

function initSteppers() {
  document.querySelectorAll('[data-stepper]').forEach((box) => {
    const input = box.querySelector('input');
    const output = box.querySelector('output');

    box.querySelectorAll('[data-delta]').forEach((button) => {
      button.addEventListener('click', () => {
        const next = Number(input.value) + Number(button.dataset.delta) * Number(box.dataset.step);
        const value = Math.min(Number(box.dataset.max), Math.max(0, next));
        input.value = value;
        output.textContent = box.dataset.format === 'tidur'
          ? `${Math.floor(value / 60)} j ${value % 60} m`
          : `${value}/8`;
      });
    });
  });
}

function initDeleteConfirm() {
  document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
  });
}

function initOngoingToggle() {
  const checkbox = document.querySelector('input[type="checkbox"][name="haid_berlangsung"]');
  if (!checkbox) return;

  const end = checkbox.form.elements.tanggal_selesai;
  const sync = () => {
    end.disabled = checkbox.checked;
  };
  checkbox.addEventListener('change', sync);
  sync();
}

function initHistorySearch() {
  const search = document.querySelector('.topbar-search-input');
  if (!search) return;

  search.addEventListener('input', () => {
    const query = search.value.trim().toLowerCase();
    document.querySelectorAll('[data-searchable]').forEach((row) => {
      row.hidden = query !== '' && !row.dataset.searchable.includes(query);
    });
  });
}
