/**
 * Nalaa — Script Interaktif Halaman Ramadan Reminder
 * Fitur:
 * 1. Custom dropdown kategori target ibadah (keyboard + klik di luar)
 * 2. Pill pilihan status puasa (Puasa / Tidak puasa / Haid)
 * 3. Card checklist ibadah harian interaktif
 * 4. Memilih pill target tilawah (0.5 / 1 / 2 juz) dan memperbarui estimasi halaman/hari
 * 5. Klik kotak hari (1–30) untuk mengisi nomor hari pada form checklist harian
 * 6. Auto-submit toggle pengingat
 */

document.addEventListener('DOMContentLoaded', () => {
  initCustomCategoryDropdown();
  initFastingStatusPills();
  initChecklistCards();
  initJuzSelector();
  initDayPillPicker();
  initReminderAutoSubmit();
});

/**
 * Custom dropdown modern untuk kategori target ibadah (mendukung keyboard & click-outside)
 */
function initCustomCategoryDropdown() {
  const containers = document.querySelectorAll('[data-custom-select]');

  containers.forEach((container) => {
    const trigger = container.querySelector('.ram-select-trigger');
    const menu = container.querySelector('.ram-select-menu');
    const hiddenInput = container.querySelector('[data-select-input]');
    const valueHolder = container.querySelector('[data-select-value]');
    const options = Array.from(container.querySelectorAll('.ram-select-option'));

    if (!trigger || !menu || !hiddenInput || !valueHolder || !options.length) {
      return;
    }

    let isOpen = false;
    let focusedIndex = Math.max(0, options.findIndex((opt) => opt.classList.contains('is-selected')));

    const openMenu = () => {
      isOpen = true;
      container.classList.add('is-open');
      trigger.setAttribute('aria-expanded', 'true');
      focusedIndex = Math.max(0, options.findIndex((opt) => opt.classList.contains('is-selected')));
      options[focusedIndex].focus();
    };

    const closeMenu = (returnFocus = false) => {
      if (!isOpen) return;
      isOpen = false;
      container.classList.remove('is-open');
      trigger.setAttribute('aria-expanded', 'false');
      if (returnFocus) {
        trigger.focus();
      }
    };

    const selectOption = (option) => {
      const value = option.getAttribute('data-value') || '';
      hiddenInput.value = value;

      options.forEach((opt) => {
        const active = opt === option;
        opt.classList.toggle('is-selected', active);
        opt.setAttribute('aria-selected', active ? 'true' : 'false');
      });

      // Salin badge ikon & label ke trigger secara aman
      const badge = option.querySelector('.ram-cat-badge');
      const label = option.querySelector('.ram-select-opt-label');
      valueHolder.innerHTML = '';
      if (badge) {
        valueHolder.appendChild(badge.cloneNode(true));
      }
      const labelSpan = document.createElement('span');
      labelSpan.className = 'ram-select-label';
      labelSpan.textContent = label ? label.textContent : value;
      valueHolder.appendChild(labelSpan);

      closeMenu(true);
    };

    trigger.addEventListener('click', () => {
      if (isOpen) {
        closeMenu(false);
      } else {
        openMenu();
      }
    });

    trigger.addEventListener('keydown', (event) => {
      if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(event.key)) {
        event.preventDefault();
        openMenu();
      } else if (event.key === 'Escape') {
        closeMenu(false);
      }
    });

    options.forEach((option, index) => {
      option.addEventListener('click', () => selectOption(option));
      option.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown') {
          event.preventDefault();
          focusedIndex = (index + 1) % options.length;
          options[focusedIndex].focus();
        } else if (event.key === 'ArrowUp') {
          event.preventDefault();
          focusedIndex = (index - 1 + options.length) % options.length;
          options[focusedIndex].focus();
        } else if (event.key === 'Home') {
          event.preventDefault();
          focusedIndex = 0;
          options[focusedIndex].focus();
        } else if (event.key === 'End') {
          event.preventDefault();
          focusedIndex = options.length - 1;
          options[focusedIndex].focus();
        } else if (event.key === 'Enter' || event.key === ' ') {
          event.preventDefault();
          selectOption(option);
        } else if (event.key === 'Escape') {
          event.preventDefault();
          closeMenu(true);
        } else if (event.key === 'Tab') {
          closeMenu(false);
        }
      });
    });

    // Tutup dropdown saat klik di luar
    document.addEventListener('click', (event) => {
      if (!container.contains(event.target)) {
        closeMenu(false);
      }
    });
  });
}

/**
 * Mengatur tampilan aktif pada pill pilihan status puasa
 */
function initFastingStatusPills() {
  const pills = document.querySelectorAll('.ram-status-pill');
  if (!pills.length) return;

  pills.forEach((pill) => {
    const input = pill.querySelector('input[type="radio"]');
    if (!input) return;

    input.addEventListener('change', () => {
      pills.forEach((item) => item.classList.remove('is-active'));
      if (input.checked) {
        pill.classList.add('is-active');
      }
    });
  });
}

/**
 * Mengatur highlight card checklist harian saat checkbox dicentang
 */
function initChecklistCards() {
  const cards = document.querySelectorAll('.ram-check-card');
  if (!cards.length) return;

  cards.forEach((card) => {
    const input = card.querySelector('.ram-check-input');
    if (!input) return;

    const sync = () => card.classList.toggle('is-checked', input.checked);
    sync();
    input.addEventListener('change', sync);
  });
}

/**
 * Menghitung halaman/hari sesuai pilihan target tilawah (standar 20 halaman/juz)
 */
function initJuzSelector() {
  const options = document.querySelectorAll('.ram-juz-option');
  const pagesEl = document.getElementById('ramTilawahPages');
  const summaryEl = document.getElementById('ramTilawahSummary');

  if (!options.length) return;

  options.forEach((label) => {
    const input = label.querySelector('input[type="radio"]');
    if (!input) return;

    input.addEventListener('change', () => {
      options.forEach((item) => item.classList.remove('is-active'));
      label.classList.add('is-active');

      const juz = parseFloat(input.value) || 1;
      const pages = Math.round(juz * 20);
      const totalDays = Math.max(1, Math.round(30 / juz));

      if (pagesEl) {
        pagesEl.textContent = `${pages} halaman / hari`;
      }
      if (summaryEl) {
        summaryEl.textContent = `Perkiraan khatam 1x dalam ${totalDays} hari.`;
      }
    });
  });
}

/**
 * Mengklik pill hari (1–30) mengisi kolom "Hari Ramadan ke-" pada form checklist harian
 */
function initDayPillPicker() {
  const pills = document.querySelectorAll('.ram-day-pill[data-day]');
  const dayInput = document.getElementById('ramDayNumber');
  const dateInput = document.getElementById('ramLogDate');
  const notesInput = document.getElementById('ramNotes');
  const checklistCard = document.getElementById('ramChecklistCard');
  const fastingPills = document.querySelectorAll('.ram-status-pill');
  const targetInputs = document.querySelectorAll('.ram-check-input');

  if (!pills.length || !dayInput) return;

  const loadDay = (day) => {
    const logs = window.ramadanLogs || {};
    const log = logs[day] || null;

    dayInput.value = day;

    // Status puasa
    const fastingStatus = log ? log.fasting_status : 'puasa';
    document
      .querySelectorAll('input[name="fasting_status"]')
      .forEach((input) => {
        input.checked = input.value === fastingStatus;
      });

    fastingPills.forEach((pill) => {
      const input = pill.querySelector('input[name="fasting_status"]');
      pill.classList.toggle('is-active', Boolean(input && input.checked));
    });

    // Checkbox target ibadah
    const completedTargets = log ? log.completed_targets : [];
    targetInputs.forEach((input) => {
      input.checked = completedTargets.includes(input.value);
      const card = input.closest('.ram-check-card');
      if (card) {
        card.classList.toggle('is-checked', input.checked);
      }
    });

    // Tanggal dan catatan
    if (dateInput) {
      dateInput.value = log && log.date ? log.date : dateInput.value;
    }

    if (notesInput) {
      notesInput.value = log ? log.notes || '' : '';
    }
  };

  pills.forEach((pill) => {
    pill.addEventListener('click', () => {
      const day = pill.getAttribute('data-day');
      if (!day) return;

      loadDay(day);

      if (checklistCard) {
        checklistCard.scrollIntoView({
          behavior: 'smooth',
          block: 'center',
        });
      }

      dayInput.focus();
    });
  });

  loadDay(dayInput.value);
}

/**
 * Auto-submit toggle pengingat saat switch diubah agar UX praktis
 */
function initReminderAutoSubmit() {
  const toggles = document.querySelectorAll('[data-reminder-toggle]');
  toggles.forEach((toggle) => {
    toggle.addEventListener('change', () => {
      const form = toggle.closest('form');
      if (form) {
        form.submit();
      }
    });
  });
}
