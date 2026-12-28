/* Ruang tunggu siswa: memperbarui daftar nama dan pindah saat permainan dimulai. */
'use strict';

(() => {
  const list = document.getElementById('names');
  const count = document.getElementById('playerCount');
  const text = document.getElementById('waitText');
  const waiting = text.textContent;

  function goTo(path) { window.location.replace(`${QB.base}/student/${path}`); }

  QB.poll(async () => {
    const data = await QB.api('game-status.php');
    if (data.status === 'cancelled') { goTo('index.php?info=batal'); return 0; }
    if (data.status !== 'waiting') { goTo('play.php'); return 0; }

    count.textContent = data.participants;
    const shown = new Map([...list.children].map((item) => [item.dataset.name, item]));
    data.names.forEach((name) => {
      if (!shown.delete(name)) list.prepend(QB.el('li', { 'data-name': name, text: name }));
    });
    shown.forEach((item) => item.remove());
    return data.poll_ms;
  }, (error) => {
    if (error && (error.code === 'kicked' || error.code === 'not_joined')) { goTo('index.php?info=keluar'); return false; }
    text.textContent = error ? `${error.message} Mencoba lagi...` : waiting;
    return true;
  });
})();
