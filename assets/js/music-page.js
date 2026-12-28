/* Halaman Musik: hanya satu pratinjau berbunyi, dan file terlalu besar ditolak sebelum dikirim. */
'use strict';

(() => {
  const previews = [...document.querySelectorAll('audio')];
  previews.forEach((audio) => audio.addEventListener('play', () => {
    previews.forEach((other) => { if (other !== audio) other.pause(); });
  }));

  const input = document.getElementById('musicFile');
  input.addEventListener('change', () => {
    const max = Number(input.dataset.max);
    const file = input.files[0];
    const tooBig = file && file.size > max;
    input.setCustomValidity(tooBig ? `File ini ${Math.ceil(file.size / 1048576)} MB. Ukuran maksimal ${Math.floor(max / 1048576)} MB.` : '');
    if (tooBig) input.reportValidity();
  });
})();
