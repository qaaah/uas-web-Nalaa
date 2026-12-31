/**
 * Nalaa — Script Interaktif Halaman Settings
 * Fitur:
 * 1. Pilihan segmented koreksi tanggal Hijriah (-2 .. +2) & tombol kembalikan ke 0
 * 2. Validasi client-side ringan untuk form akun & ubah password
 * 3. Status loading pada tombol saat form dikirim
 */

document.addEventListener('DOMContentLoaded', () => {
  initHijriOffsetSelector();
  initMethodDropdown();
  initSettingsFormValidation();
});

/**
 * Custom dropdown modern untuk pilihan metode jadwal shalat (keyboard + click outside)
 */
function initMethodDropdown() {
  const containers = document.querySelectorAll('[data-set-select]');

  containers.forEach((container) => {
    const trigger = container.querySelector('.set-select-trigger');
    const menu = container.querySelector('.set-select-menu');
    const hiddenInput = container.querySelector('[data-set-select-input]');
    const valueHolder = container.querySelector('[data-set-select-value]');
    const options = Array.from(container.querySelectorAll('.set-select-option'));

    if (!trigger || !menu || !hiddenInput || !valueHolder || !options.length) {
      return;
    }

    const parentCard = container.closest('.set-card');
    let isOpen = false;
    let focusedIndex = Math.max(0, options.findIndex((opt) => opt.classList.contains('is-selected')));

    const openMenu = () => {
      isOpen = true;
      container.classList.add('is-open');
      if (parentCard) parentCard.classList.add('has-open-dropdown');
      trigger.setAttribute('aria-expanded', 'true');
      focusedIndex = Math.max(0, options.findIndex((opt) => opt.classList.contains('is-selected')));
      options[focusedIndex].focus();
    };

    const closeMenu = (returnFocus = false) => {
      if (!isOpen) return;
      isOpen = false;
      container.classList.remove('is-open');
      if (parentCard) parentCard.classList.remove('has-open-dropdown');
      trigger.setAttribute('aria-expanded', 'false');
      if (returnFocus) trigger.focus();
    };

    const selectOption = (option) => {
      const value = option.getAttribute('data-value') || '';
      hiddenInput.value = value;

      options.forEach((opt) => {
        const active = opt === option;
        opt.classList.toggle('is-selected', active);
        opt.setAttribute('aria-selected', active ? 'true' : 'false');
      });

      const badge = option.querySelector('.set-method-badge');
      const textWrap = option.querySelector('.set-select-text');
      valueHolder.innerHTML = '';
      if (badge) valueHolder.appendChild(badge.cloneNode(true));
      if (textWrap) valueHolder.appendChild(textWrap.cloneNode(true));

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

    document.addEventListener('click', (event) => {
      if (!container.contains(event.target)) {
        closeMenu(false);
      }
    });
  });
}

/**
 * Mengatur tampilan aktif pada segmented pill koreksi tanggal Hijriah
 */
function initHijriOffsetSelector() {
  const pills = document.querySelectorAll('.set-offset-pill');
  const resetBtn = document.getElementById('setResetOffset');

  if (!pills.length) return;

  const syncActive = () => {
    pills.forEach((pill) => {
      const input = pill.querySelector('input[type="radio"]');
      pill.classList.toggle('is-active', Boolean(input && input.checked));
    });
  };

  pills.forEach((pill) => {
    const input = pill.querySelector('input[type="radio"]');
    if (!input) return;
    input.addEventListener('change', syncActive);
  });

  if (resetBtn) {
    resetBtn.addEventListener('click', () => {
      const zeroInput = document.querySelector('.set-offset-pill input[value="0"]');
      if (zeroInput) {
        zeroInput.checked = true;
        syncActive();
      }
    });
  }

  syncActive();
}

/**
 * Validasi client-side & loading state untuk form Settings
 */
function initSettingsFormValidation() {
  const forms = document.querySelectorAll('form[data-settings-form]');

  forms.forEach((form) => {
    const inputs = form.querySelectorAll('input[required], input[type="email"], input[minlength]');

    inputs.forEach((input) => {
      input.addEventListener('input', () => clearSettingsError(input));
    });

    form.addEventListener('submit', (event) => {
      let valid = true;
      inputs.forEach((input) => clearSettingsError(input));

      inputs.forEach((input) => {
        const msg = validateSettingsInput(input, form);
        if (msg) {
          showSettingsError(input, msg);
          valid = false;
        }
      });

      if (!valid) {
        event.preventDefault();
        return;
      }

      const submitBtn = form.querySelector('button[type="submit"]');
      if (submitBtn) {
        submitBtn.classList.add('is-submitting');
        submitBtn.dataset.originalText = submitBtn.textContent;
        submitBtn.textContent = 'Menyimpan...';
      }
    });
  });
}

function validateSettingsInput(input, form) {
  const val = input.value.trim();

  if (input.required && val === '') {
    return 'Bagian ini wajib diisi.';
  }

  if (input.type === 'email' && val !== '') {
    const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!emailPattern.test(val)) {
      return 'Format email tidak valid.';
    }
  }

  const minLen = input.getAttribute('minlength');
  if (minLen && val.length < parseInt(minLen, 10)) {
    return `Minimal ${minLen} karakter.`;
  }

  if (input.name === 'confirm_password') {
    const newPass = form.querySelector('input[name="new_password"]');
    if (newPass && input.value !== newPass.value) {
      return 'Konfirmasi password tidak sama dengan password baru.';
    }
  }

  return '';
}

function showSettingsError(input, message) {
  input.classList.add('is-invalid');
  const group = input.closest('.form-group');
  if (!group) return;

  let err = group.querySelector('.form-error');
  if (!err) {
    err = document.createElement('span');
    err.className = 'form-error';
    group.appendChild(err);
  }
  err.textContent = message;
}

function clearSettingsError(input) {
  input.classList.remove('is-invalid');
  const group = input.closest('.form-group');
  if (!group) return;
  const err = group.querySelector('.form-error');
  if (err) err.remove();
}
