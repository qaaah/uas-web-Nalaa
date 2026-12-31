/**
 * Nalaa — Script halaman Profile
 */
document.addEventListener('DOMContentLoaded', () => {
  initDataDiri();
  initModals();
  initPhotoEditor();
});

function initDataDiri() {
  const form = document.getElementById('formDataDiri');
  if (!form) return;

  const inputs = form.querySelectorAll('[data-editable]');
  const edit = form.querySelector('[data-edit]');
  const cancel = form.querySelector('[data-cancel]');
  const save = form.querySelector('[data-save]');

  const setEditing = (editing) => {
    inputs.forEach((input) => { input.readOnly = !editing; });
    edit.hidden = editing;
    cancel.hidden = !editing;
    save.hidden = !editing;
  };

  edit.addEventListener('click', () => {
    setEditing(true);
    inputs[0].focus();
  });
  cancel.addEventListener('click', () => {
    form.reset();
    setEditing(false);
  });
  setEditing(false);
}

function initModals() {
  document.querySelectorAll('[data-modal-open]').forEach((button) => {
    const modal = document.getElementById(button.dataset.modalOpen);
    if (!modal) return;
    button.addEventListener('click', () => {
      const form = modal.querySelector('form');
      if (form && form.id !== 'formFoto') {
        form.reset();
      }
      if (modal.id === 'modalFoto' && typeof window.nalaaResetPhotoEditor === 'function') {
        window.nalaaResetPhotoEditor();
      }
      modal.showModal();
    });
  });

  document.querySelectorAll('[data-modal-close]').forEach((button) => {
    button.addEventListener('click', () => {
      const dialog = button.closest('dialog');
      if (dialog) dialog.close();
    });
  });
}

function initPhotoEditor() {
  const modal = document.getElementById('modalFoto');
  const form = document.getElementById('formFoto');
  const fileInput = document.getElementById('inputFoto');
  const pickLabel = document.getElementById('pickFotoLabel');
  const cropBox = document.querySelector('[data-crop]');
  const errorBox = document.querySelector('[data-crop-error]');
  const canvas = document.getElementById('cropCanvas');
  const zoomSlider = document.getElementById('zoomFoto');
  const zoomVal = document.querySelector('[data-zoom-val]');
  const resetBtn = document.querySelector('[data-crop-reset]');
  const saveBtn = document.querySelector('[data-save-foto]');

  if (!modal || !form || !fileInput || !canvas || !zoomSlider || !saveBtn) return;

  const ctx = canvas.getContext('2d');
  const SIZE = canvas.width; // 512px
  const MAX_BYTES = 2 * 1024 * 1024; // 2 MB (sesuai PROFILE_FOTO_MAKS di backend)
  const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

  let img = null;
  let objectUrl = null;
  let baseScale = 1;
  let zoom = 1;
  let offsetX = 0;
  let offsetY = 0;
  let isDragging = false;
  let dragStartX = 0;
  let dragStartY = 0;
  let startOffsetX = 0;
  let startOffsetY = 0;
  let isSubmitting = false;

  const showError = (msg) => {
    if (!errorBox) return;
    errorBox.textContent = msg;
    errorBox.hidden = false;
  };

  const clearError = () => {
    if (!errorBox) return;
    errorBox.textContent = '';
    errorBox.hidden = true;
  };

  const clampOffsets = () => {
    if (!img) return;
    const totalScale = baseScale * zoom;
    const drawW = img.naturalWidth * totalScale;
    const drawH = img.naturalHeight * totalScale;
    const maxX = Math.max(0, (drawW - SIZE) / 2);
    const maxY = Math.max(0, (drawH - SIZE) / 2);
    offsetX = Math.max(-maxX, Math.min(maxX, offsetX));
    offsetY = Math.max(-maxY, Math.min(maxY, offsetY));
  };

  const render = () => {
    ctx.clearRect(0, 0, SIZE, SIZE);
    if (!img) return;

    clampOffsets();
    const totalScale = baseScale * zoom;
    const drawW = img.naturalWidth * totalScale;
    const drawH = img.naturalHeight * totalScale;
    const drawX = (SIZE - drawW) / 2 + offsetX;
    const drawY = (SIZE - drawH) / 2 + offsetY;

    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = 'high';
    // JPG tidak mendukung transparansi: beri latar putih agar tidak menjadi hitam
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, SIZE, SIZE);
    ctx.drawImage(img, drawX, drawY, drawW, drawH);
  };

  const resetPosition = () => {
    zoom = 1;
    offsetX = 0;
    offsetY = 0;
    zoomSlider.value = '1';
    if (zoomVal) zoomVal.textContent = '100%';
    render();
  };

  const fullReset = () => {
    if (objectUrl) {
      URL.revokeObjectURL(objectUrl);
      objectUrl = null;
    }
    img = null;
    zoom = 1;
    offsetX = 0;
    offsetY = 0;
    fileInput.value = '';
    zoomSlider.value = '1';
    if (zoomVal) zoomVal.textContent = '100%';
    if (cropBox) cropBox.hidden = true;
    if (pickLabel) pickLabel.classList.remove('is-compact');
    saveBtn.disabled = true;
    saveBtn.classList.remove('is-loading');
    saveBtn.textContent = 'Simpan Foto';
    isSubmitting = false;
    clearError();
    ctx.clearRect(0, 0, SIZE, SIZE);
  };

  window.nalaaResetPhotoEditor = fullReset;

  // Pastikan saat dialog ditutup (ESC / Batal), state dibersihkan & foto lama tetap utuh
  modal.addEventListener('close', fullReset);

  // Pilih file gambar
  fileInput.addEventListener('change', () => {
    clearError();
    const file = fileInput.files && fileInput.files[0];
    if (!file) return;

    if (!ALLOWED_TYPES.includes(file.type)) {
      fileInput.value = '';
      showError('Format foto harus JPG, PNG, atau WEBP.');
      return;
    }

    if (file.size > MAX_BYTES) {
      fileInput.value = '';
      showError('Ukuran foto terlalu besar. Maksimal 2 MB.');
      return;
    }

    if (objectUrl) URL.revokeObjectURL(objectUrl);
    objectUrl = URL.createObjectURL(file);

    const nextImg = new Image();
    nextImg.onload = () => {
      img = nextImg;
      // Cover scale: pastikan gambar selalu memenuhi penuh area lingkaran tanpa ruang kosong
      baseScale = Math.max(SIZE / img.naturalWidth, SIZE / img.naturalHeight);
      zoom = 1;
      offsetX = 0;
      offsetY = 0;
      zoomSlider.value = '1';
      if (zoomVal) zoomVal.textContent = '100%';
      if (pickLabel) pickLabel.classList.add('is-compact');
      if (cropBox) cropBox.hidden = false;
      saveBtn.disabled = false;
      render();
    };
    nextImg.onerror = () => {
      fileInput.value = '';
      showError('File gambar tidak dapat dibaca. Pilih gambar lain.');
    };
    nextImg.src = objectUrl;
  });

  // Slider zoom
  zoomSlider.addEventListener('input', () => {
    if (!img) return;
    zoom = parseFloat(zoomSlider.value) || 1;
    if (zoomVal) zoomVal.textContent = `${Math.round(zoom * 100)}%`;
    render();
  });

  // Tombol Reset posisi & zoom
  if (resetBtn) {
    resetBtn.addEventListener('click', () => {
      if (!img) return;
      resetPosition();
    });
  }

  // Geser dengan mouse & sentuhan (Pointer Events)
  canvas.addEventListener('pointerdown', (e) => {
    if (!img) return;
    isDragging = true;
    canvas.classList.add('is-dragging');
    canvas.setPointerCapture(e.pointerId);
    dragStartX = e.clientX;
    dragStartY = e.clientY;
    startOffsetX = offsetX;
    startOffsetY = offsetY;
  });

  canvas.addEventListener('pointermove', (e) => {
    if (!isDragging || !img) return;
    const rect = canvas.getBoundingClientRect();
    const scaleFactor = SIZE / Math.max(1, rect.width);
    offsetX = startOffsetX + (e.clientX - dragStartX) * scaleFactor;
    offsetY = startOffsetY + (e.clientY - dragStartY) * scaleFactor;
    render();
  });

  const stopDrag = (e) => {
    if (!isDragging) return;
    isDragging = false;
    canvas.classList.remove('is-dragging');
    try { canvas.releasePointerCapture(e.pointerId); } catch (_) {}
  };
  canvas.addEventListener('pointerup', stopDrag);
  canvas.addEventListener('pointercancel', stopDrag);

  // Dukungan keyboard (tombol panah untuk geser presisi)
  canvas.addEventListener('keydown', (e) => {
    if (!img) return;
    const step = e.shiftKey ? 24 : 10;
    if (e.key === 'ArrowLeft') { offsetX -= step; }
    else if (e.key === 'ArrowRight') { offsetX += step; }
    else if (e.key === 'ArrowUp') { offsetY -= step; }
    else if (e.key === 'ArrowDown') { offsetY += step; }
    else { return; }
    e.preventDefault();
    render();
  });

  // Simpan hasil crop via fetch FormData ke endpoint existing actions/profile.php
  form.addEventListener('submit', (e) => {
    e.preventDefault();
    if (!img || isSubmitting) return;

    clearError();
    isSubmitting = true;
    saveBtn.disabled = true;
    saveBtn.classList.add('is-loading');
    saveBtn.textContent = 'Menyimpan...';

    canvas.toBlob(async (blob) => {
      if (!blob) {
        isSubmitting = false;
        saveBtn.disabled = false;
        saveBtn.classList.remove('is-loading');
        saveBtn.textContent = 'Simpan Foto';
        showError('Gagal memproses hasil crop foto.');
        return;
      }

      if (blob.size > MAX_BYTES) {
        isSubmitting = false;
        saveBtn.disabled = false;
        saveBtn.classList.remove('is-loading');
        saveBtn.textContent = 'Simpan Foto';
        showError('Ukuran hasil crop melebihi 2 MB. Coba pilih foto lain.');
        return;
      }

      const formData = new FormData();
      const csrfInput = form.querySelector('input[name="csrf_token"]');
      if (csrfInput) formData.append('csrf_token', csrfInput.value);
      formData.append('action', 'foto');
      formData.append('foto', blob, 'avatar.jpg');

      try {
        // Jangan pakai form.action: tertimpa oleh <input name="action"> di dalam form
        const res = await fetch(form.getAttribute('action'), {
          method: 'POST',
          body: formData,
          credentials: 'same-origin',
          headers: {
            'X-Requested-With': 'fetch',
            'Accept': 'application/json',
          },
        });

        let data = null;
        try {
          data = await res.json();
        } catch (_) {
          data = null;
        }

        if (!res.ok || !data || data.ok !== true) {
          isSubmitting = false;
          saveBtn.disabled = false;
          saveBtn.classList.remove('is-loading');
          saveBtn.textContent = 'Simpan Foto';
          let message = `Gagal menyimpan foto: respons server tidak dikenali (HTTP ${res.status}).`;
          if (data && data.message) message = data.message;
          else if (res.redirected) message = 'Sesi login berakhir. Silakan masuk lagi.';
          else if (res.status === 404) message = 'Alamat upload tidak ditemukan (HTTP 404). Periksa APP_URL.';
          else if (res.status >= 500) message = `Server PHP error (HTTP ${res.status}). Cek log Apache di XAMPP.`;
          console.warn('Upload foto gagal, status HTTP:', res.status);
          showError(message);
          return;
        }

        // Reload bersih agar flash message & avatar di Profile, Sidebar, dan Topbar terbarui
        window.location.href = window.location.pathname;
      } catch (_) {
        isSubmitting = false;
        saveBtn.disabled = false;
        saveBtn.classList.remove('is-loading');
        saveBtn.textContent = 'Simpan Foto';
        showError('Gagal mengunggah foto. Periksa koneksi server XAMPP Anda.');
      }
    }, 'image/jpeg', 0.92);
  });
}