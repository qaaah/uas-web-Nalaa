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
 * Membuka modal target.
 * Target buatan sendiri memilih "Jenis ibadah"; target bawaan memakai sumbernya.
 */
function initTargetModal() {
  const modal = document.getElementById('targetModal');
  if (!modal) return;

  const form = modal.querySelector('form');
  const { sumber, kategori, periode, jumlah } = form.elements;
  const batas = JSON.parse(modal.dataset.batas);
  const fieldKategori = modal.querySelector('[data-field-kategori]');
  const fieldJumlah = modal.querySelector('[data-field-jumlah]');
  const labelJumlah = modal.querySelector('[data-label-jumlah]');

  const customSelects = {};
  const initCustomSelect = (container) => {
    const name = container.dataset.ibSelect;
    const trigger = container.querySelector('.ib-select-trigger');
    const hiddenInput = container.querySelector('[data-ib-select-input]');
    const valueHolder = container.querySelector('[data-ib-select-value]');
    const options = Array.from(container.querySelectorAll('.ib-select-option'));
    const fieldWrap = container.closest('.ib-select-field');
    if (!trigger || !hiddenInput || !valueHolder || !options.length) return;

    let isOpen = false;
    let focusedIndex = 0;

    const close = (returnFocus = false) => {
      if (!isOpen) return;
      isOpen = false;
      container.classList.remove('is-open');
      if (fieldWrap) fieldWrap.classList.remove('has-open-dropdown');
      trigger.setAttribute('aria-expanded', 'false');
      if (returnFocus) trigger.focus();
    };

    const syncUI = (val) => {
      const target = options.find((opt) => opt.dataset.value === val) || options[0];
      hiddenInput.value = target.dataset.value || '';
      options.forEach((opt) => {
        const active = opt === target;
        opt.classList.toggle('is-selected', active);
        opt.setAttribute('aria-selected', active ? 'true' : 'false');
      });
      valueHolder.innerHTML = '';
      const badge = target.querySelector('.ib-opt-badge');
      const text = target.querySelector('.ib-opt-text');
      if (badge) valueHolder.appendChild(badge.cloneNode(true));
      if (text) valueHolder.appendChild(text.cloneNode(true));
    };

    const open = () => {
      Object.values(customSelects).forEach((api) => { if (api.container !== container) api.close(false); });
      isOpen = true;
      container.classList.add('is-open');
      if (fieldWrap) fieldWrap.classList.add('has-open-dropdown');
      trigger.setAttribute('aria-expanded', 'true');
      focusedIndex = Math.max(0, options.findIndex((opt) => opt.classList.contains('is-selected')));
      options[focusedIndex].focus();
    };

    const choose = (opt) => {
      syncUI(opt.dataset.value);
      hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
      close(true);
    };

    trigger.addEventListener('click', () => (isOpen ? close(false) : open()));
    trigger.addEventListener('keydown', (e) => {
      if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(e.key)) { e.preventDefault(); open(); }
      else if (e.key === 'Escape') { close(false); }
    });

    options.forEach((opt, idx) => {
      opt.addEventListener('click', () => choose(opt));
      opt.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowDown') { e.preventDefault(); focusedIndex = (idx + 1) % options.length; options[focusedIndex].focus(); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); focusedIndex = (idx - 1 + options.length) % options.length; options[focusedIndex].focus(); }
        else if (e.key === 'Home') { e.preventDefault(); focusedIndex = 0; options[focusedIndex].focus(); }
        else if (e.key === 'End') { e.preventDefault(); focusedIndex = options.length - 1; options[focusedIndex].focus(); }
        else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); choose(opt); }
        else if (e.key === 'Escape') { e.preventDefault(); close(true); }
        else if (e.key === 'Tab') { close(false); }
      });
    });

    document.addEventListener('click', (e) => {
      if (!container.contains(e.target)) close(false);
    });

    syncUI(hiddenInput.value);
    customSelects[name] = { container, syncUI, close };
  };

  modal.querySelectorAll('[data-ib-select]').forEach(initCustomSelect);

  const aturForm = () => {
    const bawaan = sumber.value !== '';
    const harian = periode.value === 'harian';
    fieldKategori.hidden = bawaan;
    fieldJumlah.hidden = !bawaan && harian;
    if (bawaan) {
      jumlah.max = batas[sumber.value][periode.value];
      labelJumlah.textContent = `Jumlah target (${batas[sumber.value].satuan})`;
    } else {
      jumlah.max = harian ? 1 : 7;
      labelJumlah.textContent = 'Berapa hari dalam seminggu';
      if (harian) jumlah.value = 1;
    }
  };
  periode.addEventListener('change', aturForm);

  document.querySelectorAll('[data-target-open]').forEach((button) => {
    button.addEventListener('click', () => {
      form.reset();
      form.elements.id.value = button.dataset.id || '';
      form.elements.nama_target.value = button.dataset.nama || '';
      sumber.value = button.dataset.sumber || '';
      kategori.value = button.dataset.kategori || 'sunnah';
      periode.value = button.dataset.periode || 'harian';
      jumlah.value = button.dataset.jumlah || 1;
      if (customSelects.kategori) customSelects.kategori.syncUI(kategori.value);
      if (customSelects.periode) customSelects.periode.syncUI(periode.value);
      Object.values(customSelects).forEach((api) => api.close(false));
      modal.querySelector('[data-modal-title]').textContent = button.dataset.id ? 'Edit target' : 'Tambah target';
      aturForm();
      modal.showModal();
    });
  });

  modal.querySelector('[data-modal-close]').addEventListener('click', () => {
    Object.values(customSelects).forEach((api) => api.close(false));
    modal.close();
  });
  modal.addEventListener('close', () => {
    Object.values(customSelects).forEach((api) => api.close(false));
  });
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
