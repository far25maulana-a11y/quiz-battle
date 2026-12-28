/*
 * Halaman bermain siswa.
 * Browser hanya menampilkan soal dan mengirim pilihan. Benar atau salah,
 * poin, dan peringkat selalu berasal dari server.
 */
'use strict';

(() => {
  const { el, icon, number } = QB;
  const game = document.getElementById('game');
  const connection = document.getElementById('connection');
  const timerNode = QB.timerMarkup();
  const timer = QB.versusTimer(timerNode);

  let shownVersion = null;   // versi tahap yang sedang tampil
  let openTimer = null;      // penunda sampai soal dibuka
  let current = null;        // { position, question, picked:Set, locked }

  /** Lintasan kecil: karakter siswa berlari dari posisi lama ke posisi barunya. */
  function myRace(race, isCorrect) {
    const avatar = document.getElementById('myAvatar').content.firstElementChild.cloneNode(true);
    const runner = el('div', { class: 'mini-runner', style: `--at:${race.from}` }, avatar);
    avatar.classList.add(race.to > race.from ? 'is-running' : 'is-idle');
    setTimeout(() => runner.style.setProperty('--at', race.to), 350);
    setTimeout(() => {
      avatar.classList.remove('is-running', 'is-idle');
      avatar.classList.add(isCorrect ? 'is-happy' : 'is-sad');
    }, 2400);
    return el('div', { class: 'mini-race', role: 'img', 'aria-label': `Posisi balapmu ${Math.round(race.to * 100)} persen menuju finis` }, runner);
  }

  function goTo(path) { window.location.replace(`${QB.base}/student/${path}`); }

  function render(...nodes) {
    game.replaceChildren(...nodes);
    window.scrollTo(0, 0);
  }

  function progress(data) {
    return [
      el('div', { class: 'q-meta' },
        el('span', { text: `Soal ${data.position} dari ${data.total}` }),
        data.question ? el('span', { text: data.question.label }) : null),
      el('div', { class: 'q-progress' }, el('i', { style: `width:${(data.position / data.total) * 100}%` })),
    ];
  }

  // --- Hitung mundur sebelum soal dibuka ---------------------------------
  function showCountdown(data) {
    timer.stop();
    const digit = el('div', { class: 'count-in', 'aria-live': 'assertive' });
    const box = el('div', { class: 'center-stage' },
      el('p', { class: 'soft fs-5 mb-0', text: `Soal ${data.position} dari ${data.total}` }), digit,
      el('p', { class: 'mb-0 fw-semibold', text: 'Bersiap!' }));
    render(box);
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
    openTimer = setTimeout(() => loadQuestion(), data.starts_in + 40);
  }

  // --- Soal terbuka --------------------------------------------------------
  function showQuestion(data) {
    const q = data.question;
    current = { position: data.position, question: q, picked: new Set(), locked: data.answered };
    const body = [...progress(data), timerNode, el('div', { class: 'q-text', text: q.text })];
    if (q.image) body.push(el('img', { class: 'q-image', src: q.image, alt: 'Gambar soal' }));

    if (q.mode === 'text') body.push(textForm(data));
    else body.push(...tiles(data));

    body.push(el('div', { id: 'lockArea', role: 'status' }));
    render(...body);
    if (data.answered) markLocked();
    timer.start(data.ends_in, q.duration, onTimeUp);
  }

  function tiles(data) {
    const q = data.question;
    const multi = q.mode === 'multi';
    const answered = new Set(data.your_answer || []);
    const grid = el('div', { class: 'tiles', role: 'group', 'aria-label': 'Pilihan jawaban' });
    q.options.forEach((text, slot) => {
      const tile = el('button', { type: 'button', class: `tile tile-${slot}`, 'data-slot': slot, 'aria-pressed': 'false' },
        multi ? el('span', { class: 'pick-box' }, icon('check-lg')) : null, el('span', { text }));
      if (answered.has(slot)) { tile.classList.add('is-picked'); tile.setAttribute('aria-pressed', 'true'); }
      tile.addEventListener('click', () => {
        if (current.locked) return;
        if (!multi) { current.picked = new Set([slot]); paintPicked(); submit(); return; }
        if (!current.picked.delete(slot)) current.picked.add(slot);
        paintPicked();
        document.getElementById('lockButton').disabled = current.picked.size === 0;
      });
      grid.append(tile);
    });
    if (!multi) return [grid];
    return [el('p', { class: 'soft', text: 'Pilih semua jawaban yang benar, lalu kunci.' }), grid,
      data.answered ? null : el('button', { type: 'button', class: 'btn btn-go w-100 mt-4', id: 'lockButton', disabled: true, text: 'Kunci jawaban', onclick: submit })].filter(Boolean);
  }

  function textForm(data) {
    const input = el('input', { class: 'form-control form-control-lg', id: 'textAnswer', maxlength: 200, autocomplete: 'off', autocapitalize: 'off', spellcheck: 'false', 'aria-label': 'Jawabanmu', placeholder: 'Ketik jawabanmu' });
    if (data.your_answer) input.value = data.your_answer;
    return el('form', { id: 'textForm', onsubmit: (event) => { event.preventDefault(); submit(); } }, input,
      data.answered ? null : el('button', { class: 'btn btn-go w-100 mt-3', id: 'lockButton', text: 'Kunci jawaban' }));
  }

  function paintPicked() {
    game.querySelectorAll('.tile').forEach((tile) => {
      const on = current.picked.has(Number(tile.dataset.slot));
      tile.classList.toggle('is-picked', on);
      tile.setAttribute('aria-pressed', String(on));
    });
  }

  function markLocked(message = 'Jawaban terkunci. Hasilnya muncul setelah soal ditutup.') {
    current.locked = true;
    game.querySelectorAll('.tile').forEach((tile) => {
      tile.disabled = true;
      tile.classList.toggle('is-dim', !tile.classList.contains('is-picked'));
    });
    const input = document.getElementById('textAnswer');
    if (input) input.disabled = true;
    const button = document.getElementById('lockButton');
    if (button) button.remove();
    document.getElementById('lockArea').replaceChildren(el('div', { class: 'locked-note' }, icon('lock-fill'), el('span', { text: message })));
  }

  function unlock() {
    current.locked = false;
    game.querySelectorAll('.tile').forEach((tile) => { tile.disabled = false; tile.classList.remove('is-dim'); });
    document.getElementById('lockArea').replaceChildren();
  }

  async function submit() {
    if (!current || current.locked) return;
    const asked = current;
    const body = { position: asked.position };
    if (asked.question.mode === 'text') {
      body.text = document.getElementById('textAnswer').value.trim();
      if (!body.text) { QB.toast('Tulis jawabanmu dulu.', true); return; }
    } else {
      body.choices = [...asked.picked];
      if (!body.choices.length) return;
    }

    // Dikunci di layar lebih dulu; server tetap penentu lewat UNIQUE KEY.
    asked.locked = true;
    game.querySelectorAll('.tile, #lockButton').forEach((node) => { node.disabled = true; });
    for (let attempt = 0; attempt < 3; attempt += 1) {
      try {
        await QB.api('submit-answer.php', body);
        if (current === asked) { markLocked(); poller.now(); }
        return;
      } catch (error) {
        if (current !== asked) return;
        if (error.code === 'already_answered') { markLocked(); return; }
        if (error.code === 'closed') { markLocked('Waktu habis. Jawabanmu tidak sempat terkirim.'); return; }
        if (error.code === 'kicked' || error.code === 'not_joined') { goTo('index.php?info=keluar'); return; }
        if (error.code === 'network' && attempt < 2) { await new Promise((resolve) => { setTimeout(resolve, 500); }); continue; }
        unlock();
        const button = document.getElementById('lockButton');
        if (button) button.disabled = false;
        QB.toast(error.message, true);
        return;
      }
    }
  }

  // Pilihan yang sudah ditandai tetapi belum dikunci ikut dikirim saat waktu habis.
  function onTimeUp() {
    if (!current || current.locked) return;
    const input = document.getElementById('textAnswer');
    if (current.picked.size || (input && input.value.trim())) submit();
    else markLocked('Waktu habis.');
  }

  // --- Hasil satu soal ---------------------------------------------------------
  function showResult(data) {
    timer.stop();
    current = null;
    const q = data.question;
    const r = data.result;
    const verdict = r.correct ? 'Benar!' : (data.answered ? 'Belum tepat' : 'Tidak dijawab');
    const gain = r.points > 0 ? `+${number(r.points)}` : number(r.points);
    const nodes = [...progress(data),
      el('div', { class: `verdict ${r.correct ? 'good' : (data.answered ? 'bad' : '')}`, role: 'status' },
        el('h2', { text: verdict }), el('div', { class: 'gain', text: gain }),
        r.correct && r.bonus > 0 ? el('div', { text: `termasuk bonus kecepatan ${number(r.bonus)}` }) : null),
      el('div', { class: 'standing' },
        el('div', {}, el('b', { class: 'num', text: number(r.score) }), el('span', { text: 'total poin' })),
        el('div', {}, el('b', { class: 'num', text: `${r.rank} / ${r.participants}` }), el('span', { text: 'peringkat' }))),
      myRace(data.race, r.correct),
      el('div', { class: 'q-text', text: q.text })];

    if (q.mode === 'text') {
      if (data.answered && !r.correct) nodes.push(el('div', { class: 'review-line miss' }, icon('x-lg'), el('span', { text: `Jawabanmu: ${data.your_answer}` })));
      nodes.push(el('div', { class: 'review-line right' }, icon('check-lg'), el('span', { text: `Jawaban: ${r.correct_text}` })));
    } else {
      const right = new Set(r.correct_slots);
      const mine = new Set(data.your_answer || []);
      const grid = el('div', { class: 'tiles' });
      q.options.forEach((text, slot) => {
        const state = right.has(slot) ? 'is-right' : (mine.has(slot) ? 'is-miss' : 'is-dim');
        grid.append(el('div', { class: `tile tile-${slot} ${state}` },
          el('span', {}, text, mine.has(slot) ? el('small', { class: 'd-block fw-semibold', text: 'pilihanmu' }) : null),
          right.has(slot) ? el('span', { class: 'tile-mark' }, icon('check-circle-fill'), el('span', { class: 'visually-hidden', text: 'Jawaban benar' }))
            : (mine.has(slot) ? el('span', { class: 'tile-mark' }, icon('x-circle-fill')) : null)));
      });
      nodes.push(grid);
    }
    if (r.explanation) nodes.push(el('div', { class: 'explain', text: r.explanation }));
    nodes.push(el('p', { class: 'soft text-center mt-4 mb-0', text: data.position < data.total ? 'Tunggu soal berikutnya.' : 'Itu soal terakhir. Tunggu pengumuman juara.' }));
    render(...nodes);
  }

  // --- Sinkronisasi -----------------------------------------------------------------
  let loading = false;
  async function loadQuestion() {
    if (loading) return;
    loading = true;
    try {
      const data = await QB.api('get-question.php');
      if (data.status === 'question' && !data.question) {
        shownVersion = data.version;
        showCountdown(data);
      } else if (data.status === 'question') {
        shownVersion = data.version;
        showQuestion(data);
      } else if (data.status === 'reveal') {
        shownVersion = data.version;
        showResult(data);
      } // status lain ditangani polling
    } catch (error) {
      shownVersion = null; // polling berikutnya akan mencoba lagi
      if (error.code === 'kicked' || error.code === 'not_joined') goTo('index.php?info=keluar');
    } finally {
      loading = false;
    }
  }

  const poller = QB.poll(async () => {
    const data = await QB.api('game-status.php');
    if (data.status === 'finished') { goTo('result.php'); return 0; }
    if (data.status === 'cancelled') { goTo('index.php?info=batal'); return 0; }
    if (data.status === 'waiting') { goTo('lobby.php'); return 0; }
    if (data.version !== shownVersion) {
      clearTimeout(openTimer);
      await loadQuestion();
    }
    return data.poll_ms;
  }, (error) => {
    if (error && (error.code === 'kicked' || error.code === 'not_joined')) { goTo('index.php?info=keluar'); return false; }
    connection.hidden = !error;
    if (error) connection.textContent = `${error.message} Mencoba menyambung lagi...`;
    return true;
  });
})();
