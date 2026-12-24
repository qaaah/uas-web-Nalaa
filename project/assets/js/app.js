/**
 * Nalaa — Script Utama Frontend (Halaman Login & Register)
 * Fitur:
 * 1. Animasi ripple & efek tekan pada tombol (.btn)
 * 2. Tombol tampilkan/sembunyikan password
 * 3. Validasi form sisi klien yang ramah pengguna
 */

document.addEventListener('DOMContentLoaded', () => {
  initButtonPressEffect();
  initPasswordToggles();
  initAuthFormValidation();
});

/**
 * Menambahkan animasi ripple & efek tekan saat tombol diklik
 */
function initButtonPressEffect() {
  const buttons = document.querySelectorAll('.btn');

  buttons.forEach((button) => {
    button.addEventListener('pointerdown', (event) => {
      button.classList.add('is-pressed');

      const rect = button.getBoundingClientRect();
      const size = Math.max(rect.width, rect.height);
      const x = event.clientX - rect.left - size / 2;
      const y = event.clientY - rect.top - size / 2;

      const ripple = document.createElement('span');
      ripple.className = 'btn-ripple';
      ripple.style.width = `${size}px`;
      ripple.style.height = `${size}px`;
      ripple.style.left = `${x}px`;
      ripple.style.top = `${y}px`;

      button.appendChild(ripple);
      ripple.addEventListener('animationend', () => ripple.remove());
    });

    const removePressed = () => button.classList.remove('is-pressed');
    button.addEventListener('pointerup', removePressed);
    button.addEventListener('pointerleave', removePressed);
  });
}

/**
 * Menambahkan tombol mata (lihat/sembunyikan) pada setiap input password
 */
function initPasswordToggles() {
  const passwordInputs = document.querySelectorAll('input[type="password"]');

  passwordInputs.forEach((input) => {
    const wrapper = document.createElement('div');
    wrapper.className = 'input-password-wrap';

    input.parentNode.insertBefore(wrapper, input);
    wrapper.appendChild(input);

    const toggleBtn = document.createElement('button');
    toggleBtn.type = 'button';
    toggleBtn.className = 'btn-toggle-password';
    toggleBtn.setAttribute('aria-label', 'Tampilkan password');
    toggleBtn.innerHTML = getEyeIcon(false);

    toggleBtn.addEventListener('click', () => {
      const isHidden = input.type === 'password';
      input.type = isHidden ? 'text' : 'password';
      toggleBtn.setAttribute('aria-label', isHidden ? 'Sembunyikan password' : 'Tampilkan password');
      toggleBtn.innerHTML = getEyeIcon(isHidden);
    });

    wrapper.appendChild(toggleBtn);
  });
}

/**
 * Ikon SVG mata sederhana untuk toggle password
 */
function getEyeIcon(isVisible) {
  if (isVisible) {
    return `
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/>
        <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/>
        <line x1="1" y1="1" x2="23" y2="23"/>
      </svg>`;
  }

  return `
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
      <circle cx="12" cy="12" r="3"/>
    </svg>`;
}

/**
 * Validasi form Login & Register sebelum dikirim ke actions/auth.php
 */
function initAuthFormValidation() {
  const form = document.querySelector('.auth-card form');
  if (!form) return;

  const card = form.closest('.auth-card');
  const fields = form.querySelectorAll('input[required], input[type="email"], input[minlength]');

  // Hapus pesan error saat pengguna mulai memperbaiki input
  fields.forEach((field) => {
    const eventName = field.type === 'checkbox' ? 'change' : 'input';
    field.addEventListener(eventName, () => clearFieldError(field));
  });

  form.addEventListener('submit', (event) => {
    let isValid = true;

    // Bersihkan semua error lama sebelum cek ulang
    fields.forEach((field) => clearFieldError(field));

    fields.forEach((field) => {
      const errorMsg = validateSingleField(field, form);
      if (errorMsg) {
        showFieldError(field, errorMsg);
        isValid = false;
      }
    });

    if (!isValid) {
      event.preventDefault();
      if (card) {
        card.classList.remove('is-shaking');
        void card.offsetWidth; // Memicu ulang animasi getar
        card.classList.add('is-shaking');
      }
      return;
    }

    // Tampilkan status loading singkat saat form dikirim
    const submitBtn = form.querySelector('button[type="submit"]');
    if (submitBtn) {
      submitBtn.classList.add('is-loading');
      submitBtn.textContent = 'Memproses...';
    }
  });
}

/**
 * Mengecek aturan validasi untuk satu input
 */
function validateSingleField(field, form) {
  if (field.type === 'checkbox') {
    if (field.required && !field.checked) {
      return 'Harap setujui Syarat dan Ketentuan untuk melanjutkan.';
    }
    return '';
  }

  const value = field.value.trim();

  if (field.required && value === '') {
    return 'Bagian ini wajib diisi.';
  }

  if (field.type === 'email' && value !== '') {
    const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!emailPattern.test(value)) {
      return 'Format email tidak valid (contoh: nama@gmail.com).';
    }
  }

  const minLen = field.getAttribute('minlength');
  if (minLen && value.length < parseInt(minLen, 10)) {
    return `Minimal ${minLen} karakter.`;
  }

  if (field.name === 'confirm_password') {
    const passwordInput = form.querySelector('input[name="password"]');
    if (passwordInput && field.value !== passwordInput.value) {
      return 'Konfirmasi password tidak sama dengan password.';
    }
  }

  return '';
}

/**
 * Menampilkan pesan error di bawah input
 */
function showFieldError(field, message) {
  field.classList.add('is-invalid');

  const container = field.closest('.form-group') || field.closest('div');
  if (!container) return;

  const existingError = container.querySelector('.form-error');
  if (existingError) {
    existingError.textContent = message;
    return;
  }

  const errorEl = document.createElement('span');
  errorEl.className = 'form-error';
  errorEl.textContent = message;
  container.appendChild(errorEl);
}

/**
 * Menghapus pesan error pada input
 */
function clearFieldError(field) {
  field.classList.remove('is-invalid');
  const container = field.closest('.form-group') || field.closest('div');
  if (!container) return;

  const errorEl = container.querySelector('.form-error');
  if (errorEl) {
    errorEl.remove();
  }
}
