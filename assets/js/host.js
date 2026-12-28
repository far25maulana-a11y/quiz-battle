/* Layar permainan guru: menampilkan tahap terkini dan mengirim perintah ke server. */
'use strict';

(() => {
  const { el, icon } = QB;
  const stage = document.getElementById('stage');
  const sessionId = Number(stage.dataset.session);
  const lobby = document.getElementById('lobby');
  const board = document.getElementById('board');
  const names = document.getElementById('names');
  const mainButton = document.getElementById('mainButton');
  const endButton = document.getElementById('endButton');
  const viewButton = document.getElementById('viewButton');
  const race = document.getElementById('race');
  const connection = document.getElementById('connection');
  const timerNode = QB.timerMarkup();
  const timer = QB.versusTimer(timerNode);
  const answeredNode = el('span', { class: 'answered-count num' });

  let state = null;
  let shown = '';        // kunci tampilan: versi + sudah terbuka atau belum
  let openTimer = null;
  let busy = false;
  let racing = false;    // tahap hasil punya dua tampilan: jawaban, lalu balapan
  let raced = 0;         // nomor soal yang balapannya sudah ditonton

  // --- QR ------------------------------------------------------------------
  const qr = qrcode(0, 'M');
  qr.addData(stage.dataset.joinUrl);
  qr.make();
  document.getElementById('qr').innerHTML = qr.createSvgTag({ cellSize: 4, margin: 0, scalable: true });

  // --- Ruang tunggu ----------------------------------------------------------
  function paintLobby(data) {
    document.getElementById('playerCount').textContent = data.participants.length;
    document.getElementById('lobbyHint').textContent = data.participants.length
      ? 'Klik nama untuk mengeluarkan peserta.' : 'Nama siswa muncul di sini begitu mereka masuk.';
    const old = new Map([...names.children].map((item) => [item.dataset.id, item]));
    data.participants.forEach((p) => {
      let item = old.get(String(p.id));
      const look = QBAvatar.signature(p.avatar);
      if (item) old.delete(String(p.id));
      else {
        item = el('li', { 'data-id': p.id }, el('button', { type: 'button', title: 'Keluarkan peserta ini', onclick: () => kick(p) }, el('span', { class: 'avatar-slot' }), el('span', { class: 'name', text: p.name })));
        names.append(item);
      }
      if (item.dataset.look !== look) {
        item.dataset.look = look;
        item.querySelector('.avatar-slot').replaceChildren(QBAvatar.build(p.avatar, 'is-idle'));
      }
      item.classList.toggle('offline', !p.online);
    });
    old.forEach((item) => item.remove());
  }

  async function kick(participant) {
    if (await QB.confirm(`Keluarkan ${participant.name}?`, 'Siswa ini kembali ke halaman masuk.', 'Keluarkan')) {
      control('kick', { participant_id: participant.id });
    }
  }

  // --- Soal --------------------------------------------------------------------
  function meta(data) {
    return [el('div', { class: 'q-meta' },
      el('span', { text: `Soal ${data.position} dari ${data.total}${data.question ? `, ${data.question.label.toLowerCase()}` : ''}` }), answeredNode),
    el('div', { class: 'q-progress' }, el('i', { style: `width:${(data.position / data.total) * 100}%` }))];
  }

  function paintAnswered(data) {
    answeredNode.textContent = `${data.answered} dari ${data.participants.length} menjawab`;
  }

  function showCountdown(data) {
    timer.stop();
    const digit = el('div', { class: 'count-in' });
    const box = el('div', { class: 'center-stage' }, el('p', { class: 'fs-3 mb-0 soft', text: `Soal ${data.position} dari ${data.total}` }), digit);
    board.replaceChildren(box);
    const opensAt = performance.now() + data.starts_in;
    let last = null;
    const tick = () => {
      if (!box.isConnected) return;
      const left = opensAt - performance.now();
      const value = Math.max(1, Math.ceil(left / 1000));
      if (value !== last) {
        last = value;
        digit.textContent = value;
        digit.classList.remove('beat');
        void digit.offsetWidth; // memulai ulang animasi
        digit.classList.add('beat');
      }
      if (left > 0) requestAnimationFrame(tick);
    };
    tick();
    clearTimeout(openTimer);
    openTimer = setTimeout(() => poller.now(), data.starts_in + 40);
  }

  function questionNodes(data) {
    const q = data.question;
    return [el('div', { class: 'q-text', text: q.text }), q.image ? el('img', { class: 'q-image', src: q.image, alt: 'Gambar soal' }) : null].filter(Boolean);
  }

  function showQuestion(data) {
    const q = data.question;
    const nodes = [...meta(data), timerNode, ...questionNodes(data)];
    if (q.mode === 'text') nodes.push(el('p', { class: 'fs-4 soft', text: 'Siswa mengetik jawabannya di HP.' }));
    else {
      const grid = el('div', { class: 'tiles' });
      q.options.forEach((text, i) => grid.append(el('div', { class: `tile tile-${i}` }, el('span', { text }))));
      nodes.push(grid, el('p', { class: 'soft mt-4 mb-0', text: `${q.mode === 'multi' ? 'Jawaban benar lebih dari satu. ' : ''}Urutan pilihan di tiap HP bisa berbeda.` }));
    }
    board.replaceChildren(el('div', { class: 'host-q' }, ...nodes));
    timer.start(data.ends_in, q.duration);
  }

  function showReveal(data) {
    timer.stop();
    const q = data.question;
    const r = data.result;
    const left = el('div', {}, ...questionNodes(data));
    if (q.mode === 'text') {
      left.append(el('div', { class: 'review-line right fs-4' }, icon('check-lg'), el('span', { text: r.correct_text })));
    } else {
      const right = new Set(r.correct_options);
      const grid = el('div', { class: 'tiles' });
      q.options.forEach((text, i) => grid.append(el('div', { class: `tile tile-${i} ${right.has(i) ? 'is-right' : 'is-dim'}` },
        right.has(i) ? el('span', { class: 'tile-mark' }, icon('check-circle-fill'), el('span', { class: 'visually-hidden', text: 'Benar' })) : null,
        el('span', { text }), el('span', { class: 'tile-votes num', title: 'Jumlah siswa yang memilih', text: r.votes[i] }))));
      left.append(grid);
    }
    left.append(el('p', { class: 'mt-4 mb-0 fw-semibold', text: `${r.correct_total} dari ${data.participants.length} siswa menjawab benar.` }));
    if (r.explanation) left.append(el('div', { class: 'explain', text: r.explanation }));
    const ranking = el('div', { class: 'panel' }, el('h2', { text: 'Peringkat sementara' }), el('ol', { class: 'board' }, ...data.leaderboard.map(QB.boardRow)));
    board.replaceChildren(el('div', { class: 'host-q' }, ...meta(data), el('div', { class: 'host-reveal' }, left, ranking)));
  }

  // --- Balapan ------------------------------------------------------------------
  const AUTO_RACE_MS = 6500; // pada mode lanjut otomatis, balapan mulai saat waktu tersisa sekian

  function openRace(data) {
    setView(true);
    if (raced === data.position) return; // kembali dari tampilan jawaban: tidak diulang
    raced = data.position;
    QBRace.show(race, data);
  }

  function setView(isRace) {
    racing = isRace;
    race.hidden = !isRace;
    board.hidden = isRace;
    stage.classList.toggle('is-racing', isRace);
  }

  // --- Tombol ----------------------------------------------------------------------
  function paintControls(data) {
    const labels = { waiting: 'Mulai', question: 'Tutup soal', reveal: raced !== data.position ? 'Lihat balapan' : (data.position < data.total ? 'Soal berikutnya' : 'Umumkan juara') };
    mainButton.textContent = labels[data.status] || '';
    mainButton.disabled = busy || (data.status === 'waiting' && data.participants.length === 0) || (data.status === 'question' && data.starts_in > 0);
    viewButton.hidden = data.status !== 'reveal' || raced !== data.position;
    viewButton.textContent = racing ? 'Lihat jawaban' : 'Lihat balapan';
    endButton.textContent = data.status === 'waiting' ? 'Batalkan' : 'Akhiri';
    if (!busy) document.querySelectorAll('[data-option]').forEach((box) => { box.checked = data.options[box.dataset.option]; });
  }

  /** Tombol dan musik. Musik dikecilkan saat guru membahas jawaban, lalu normal lagi saat balapan. */
  function paintStage(data) {
    paintControls(data);
    QBMusic.phase(data.status === 'waiting' ? 'lobby' : 'question', data.status === 'reveal' && !racing);
  }

  async function run(task) {
    if (busy) return;
    busy = true;
    mainButton.disabled = true;
    try {
      await task();
    } catch (error) {
      QB.toast(error.message, true);
    }
    busy = false;
    poller.now();
  }

  function control(action, extra = {}) {
    return run(() => QB.api('game-control.php', { session_id: sessionId, action, position: state ? state.position : 0, ...extra }));
  }

  mainButton.addEventListener('click', () => {
    if (!state) return;
    if (state.status === 'waiting') run(() => QB.api('start-game.php', { session_id: sessionId }));
    else if (state.status === 'reveal' && raced !== state.position) { openRace(state); paintStage(state); }
    else control(state.status === 'question' ? 'close' : 'next');
  });

  viewButton.addEventListener('click', () => {
    if (racing) setView(false);
    else openRace(state);
    paintStage(state);
  });

  endButton.addEventListener('click', async () => {
    if (!state) return;
    if (state.status === 'waiting') {
      if (await QB.confirm('Batalkan permainan ini?', 'Kode tidak bisa dipakai lagi dan semua siswa keluar dari ruang tunggu.', 'Batalkan permainan')) control('cancel');
    } else if (await QB.confirm('Akhiri permainan sekarang?', 'Juara ditentukan dari soal yang sudah dimainkan.', 'Akhiri permainan')) control('finish');
  });

  document.querySelectorAll('[data-option]').forEach((box) => box.addEventListener('change', () => {
    control('set', { option: box.dataset.option, value: box.checked });
  }));

  document.getElementById('igTarget').addEventListener('change', async (event) => {
    try {
      await QB.api('game-control.php', { session_id: sessionId, action: 'instagram', target_id: Number(event.target.value) });
      QB.toast('Postingan target diganti.');
    } catch (error) { QB.toast(error.message, true); }
  });

  document.getElementById('fullscreen').addEventListener('click', () => {
    if (document.fullscreenElement) document.exitFullscreen();
    else if (document.documentElement.requestFullscreen) document.documentElement.requestFullscreen();
  });

  // --- Sinkronisasi --------------------------------------------------------------------
  const poller = QB.poll(async () => {
    const data = await QB.api(`host-status.php?session_id=${sessionId}`);
    state = data;
    if (data.status === 'finished') { window.location.replace(`${QB.base}/admin/winners.php?id=${sessionId}`); return 0; }
    if (data.status === 'cancelled') { window.location.replace(`${QB.base}/admin/quizzes.php`); return 0; }

    lobby.hidden = data.status !== 'waiting';
    if (data.status === 'waiting') board.hidden = true;
    else if (data.status !== 'reveal' || raced !== data.position || !racing) setView(false);
    const key = `${data.version}:${data.question ? 'buka' : 'tunggu'}`;
    if (data.status === 'waiting') paintLobby(data);
    else if (key !== shown) {
      clearTimeout(openTimer);
      if (data.status === 'reveal') showReveal(data);
      else if (data.question) showQuestion(data);
      else showCountdown(data);
      shown = key;
    }
    paintAnswered(data);
    if (data.status === 'reveal' && data.reveal_left !== null && data.reveal_left <= AUTO_RACE_MS && raced !== data.position) openRace(data);
    paintStage(data);
    return data.poll_ms;
  }, (error) => {
    if (error && error.status === 401) { window.location.href = `${QB.base}/admin/login.php`; return false; }
    connection.hidden = !error;
    if (error) connection.textContent = `${error.message} Mencoba menyambung lagi...`;
    return true;
  });
})();
