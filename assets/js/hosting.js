/* Halaman unggah ke internet: menampilkan kemajuan tiap file, lalu membuka situsnya. */
'use strict';

(() => {
  const form = document.getElementById('hostingForm');
  const button = document.getElementById('hostingButton');
  const progress = document.getElementById('hostingProgress');
  const bar = document.getElementById('hostingBar');
  const text = document.getElementById('hostingText');
  const problem = document.getElementById('hostingError');
  let total = 1;
  let finished = false;

  function fail(message) {
    problem.textContent = message;
    problem.hidden = false;
    button.disabled = false;
    button.textContent = 'Coba lagi';
  }

  function show(line) {
    if (line.error || line.ok === false) { finished = true; fail(line.error); return; }
    if (line.total) total = line.total;
    const percent = Math.round(((line.done || 0) / total) * 100);
    bar.style.width = `${percent}%`;
    bar.parentElement.setAttribute('aria-valuenow', percent);
    text.textContent = line.done ? `${line.done} dari ${total}: ${line.text}` : line.text;
    if (line.open) {
      finished = true;
      text.textContent = 'Semua file terkirim. Membuka situs untuk memindahkan isi database...';
      window.location.assign(line.open);
    }
  }

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    finished = false;
    problem.hidden = true;
    progress.hidden = false;
    button.disabled = true;
    button.textContent = 'Sedang mengunggah...';
    try {
      const response = await fetch('proses.php', { method: 'POST', body: new FormData(form) });
      const reader = response.body.pipeThrough(new TextDecoderStream()).getReader();
      let rest = '';
      for (;;) {
        const { value, done } = await reader.read();
        rest += value || '';
        const lines = rest.split('\n');
        rest = done ? '' : lines.pop();
        lines.filter((line) => line.trim()).forEach((line) => show(JSON.parse(line)));
        if (done) break;
      }
      if (!finished) fail('Unggahan berhenti sebelum selesai. Tekan Coba lagi.');
    } catch (error) {
      fail('Unggahan terputus. Pastikan XAMPP menyala, lalu tekan Coba lagi.');
    }
  });
})();
