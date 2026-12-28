/**
 * Nalaa — Script halaman Qadha Tracker
 * Fitur:
 * 1. Tab "Catat qadha" dan "Tambah utang"
 * 2. Konfirmasi batal / hapus
 * 3. Pencarian riwayat lewat topbar
 */

document.addEventListener('DOMContentLoaded', () => {
  initQadhaTabs();
  initDeleteConfirm();
  initHistorySearch();
});

function initQadhaTabs() {
  const tabs = document.querySelectorAll('[data-tab]');

  tabs.forEach((tab) => {
    tab.addEventListener('click', () => {
      tabs.forEach((t) => t.classList.toggle('is-active', t === tab));
      document.querySelectorAll('[data-panel]').forEach((panel) => {
        panel.hidden = panel.dataset.panel !== tab.dataset.tab;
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
