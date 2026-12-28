/* Form kuis dan soal: pratinjau gambar dan bagian jawaban yang berganti sesuai jenis soal. */
'use strict';

document.querySelectorAll('input[type="file"][data-preview]').forEach((input) => {
  const preview = document.getElementById(input.dataset.preview);
  const original = preview.getAttribute('src');
  input.addEventListener('change', () => {
    const file = input.files[0];
    if (preview.src.startsWith('blob:')) URL.revokeObjectURL(preview.src);
    if (file) preview.src = URL.createObjectURL(file);
    else preview.setAttribute('src', original);
    preview.hidden = !file && !original;
  });
});

(() => {
  const form = document.getElementById('questionForm');
  if (!form) return;
  const rows = document.getElementById('optionRows');
  const addButton = document.getElementById('addOption');
  const maxOptions = Number(addButton.dataset.max);
  const imageNote = form.querySelector('[data-image-note]');
  const optionsNote = form.querySelector('[data-options-note]');

  const currentType = () => form.querySelector('input[name="type"]:checked').value;

  function show(node, visible) {
    node.hidden = !visible;
    if (node.tagName === 'FIELDSET') node.disabled = !visible; // bagian tersembunyi tidak ikut terkirim
  }

  function refresh() {
    const type = currentType();
    const typed = type === 'short_answer'
      || (type === 'image_guess' && form.querySelector('input[name="answer_mode"]:checked').value === 'text');
    show(form.querySelector('[data-for="image_guess"]'), type === 'image_guess');
    show(form.querySelector('[data-part="text"]'), typed);
    show(form.querySelector('[data-part="true_false"]'), type === 'true_false');
    show(form.querySelector('[data-part="options"]'), !typed && type !== 'true_false');
    imageNote.textContent = type === 'image_guess' ? '(wajib untuk tebak gambar)' : '(boleh dikosongkan)';
    optionsNote.textContent = type === 'multiple_answer'
      ? 'Centang semua pilihan yang benar. Siswa harus memilih semuanya dengan tepat.'
      : 'Centang satu pilihan yang benar.';
    if (type !== 'multiple_answer') {
      rows.querySelectorAll('input[type="checkbox"]:checked').forEach((box, index) => { if (index > 0) box.checked = false; });
    }
    refreshButtons();
  }

  function refreshButtons() {
    const count = rows.children.length;
    addButton.disabled = count >= maxOptions;
    rows.querySelectorAll('[data-remove-option]').forEach((button) => { button.disabled = count <= 2; });
  }

  rows.addEventListener('change', (event) => {
    if (event.target.type === 'checkbox' && event.target.checked && currentType() !== 'multiple_answer') {
      rows.querySelectorAll('input[type="checkbox"]').forEach((box) => { if (box !== event.target) box.checked = false; });
    }
  });
  rows.addEventListener('click', (event) => {
    const button = event.target.closest('[data-remove-option]');
    if (button && rows.children.length > 2) {
      button.closest('.option-row').remove();
      refreshButtons();
    }
  });
  addButton.addEventListener('click', () => {
    if (rows.children.length >= maxOptions) return;
    const used = [...rows.querySelectorAll('input[type="checkbox"]')].map((box) => Number(box.value));
    const next = Math.max(-1, ...used) + 1;
    const row = rows.children[0].cloneNode(true);
    const box = row.querySelector('input[type="checkbox"]');
    const text = row.querySelector('.form-control');
    box.checked = false;
    box.removeAttribute('checked');
    box.value = next;
    text.name = `options[${next}]`;
    text.value = '';
    text.removeAttribute('value');
    rows.append(row);
    refreshButtons();
    text.focus();
  });

  form.querySelectorAll('input[name="type"], input[name="answer_mode"]').forEach((input) => input.addEventListener('change', refresh));
  refresh();
})();
