/**
 * Nalaa — Script halaman Profile
 * 1. Data diri terkunci sampai tombol "Ubah data diri" ditekan
 * 2. Buka/tutup modal foto, password, dan hapus akun
 */
document.addEventListener('DOMContentLoaded', () => {
  initDataDiri();
  initModals();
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
    button.addEventListener('click', () => {
      modal.querySelector('form').reset();
      modal.showModal();
    });
  });
  document.querySelectorAll('[data-modal-close]').forEach((button) => {
    button.addEventListener('click', () => button.closest('dialog').close());
  });
}
