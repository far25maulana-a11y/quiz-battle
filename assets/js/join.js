/* Halaman masuk siswa. */
'use strict';

(() => {
  const form = document.getElementById('joinForm');
  const code = document.getElementById('code');
  const name = document.getElementById('name');
  const error = document.getElementById('joinError');
  const button = document.getElementById('joinButton');

  try { name.value = localStorage.getItem('qb_name') || ''; } catch (e) { /* mode privat */ }
  if (code.value && !name.value) name.focus();
  else if (!code.value) code.focus();

  code.addEventListener('input', () => {
    code.value = code.value.replace(/\D/g, '').slice(0, 6);
    if (code.value.length === 6 && !name.value) name.focus();
  });

  function fail(message, field) {
    error.textContent = message;
    error.hidden = false;
    if (field) field.focus();
  }

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    error.hidden = true;
    if (code.value.length !== 6) return fail('Kode permainan terdiri dari enam angka.', code);
    if (name.value.trim().length < 2) return fail('Tulis namamu dulu, minimal dua huruf.', name);
    button.disabled = true;
    button.textContent = 'Menghubungkan...';
    try {
      const data = await QB.api('join-game.php', { code: code.value, name: name.value, ...QBPicker.value() });
      try { localStorage.setItem('qb_name', data.name); } catch (e) { /* mode privat */ }
      QBPicker.remember();
      window.location.href = data.redirect;
    } catch (err) {
      button.disabled = false;
      button.textContent = 'Ikut bermain';
      fail(err.message, { code: code, name: name, name_taken: name }[err.code]);
    }
    return undefined;
  });

  // Kembali lewat tombol Back: aktifkan lagi tombolnya.
  window.addEventListener('pageshow', () => { button.disabled = false; button.textContent = 'Ikut bermain'; });
})();
