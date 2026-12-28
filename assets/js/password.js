/* Tombol mata: menampilkan atau menyembunyikan isi kolom password. */
'use strict';

document.querySelectorAll('[data-reveal]').forEach((button) => {
  const input = document.getElementById(button.dataset.reveal);

  function show(visible) {
    input.type = visible ? 'text' : 'password';
    button.setAttribute('aria-pressed', String(visible));
    button.setAttribute('aria-label', visible ? 'Sembunyikan password' : 'Tampilkan password');
    button.firstElementChild.className = `bi ${visible ? 'bi-eye-slash' : 'bi-eye'}`;
  }

  button.addEventListener('mousedown', (event) => event.preventDefault()); // kursor tetap di kolom password
  button.addEventListener('click', () => show(input.type === 'password'));
  // Disembunyikan lagi saat dikirim, supaya browser tidak menyimpannya sebagai teks biasa.
  input.form.addEventListener('submit', () => show(false));
});
