/*
 * Lintasan balap di layar guru.
 * Posisi (0 = start, 1 = finis) dihitung server dari poin tiap siswa, jadi
 * file ini hanya menggambar dan menggerakkan karakternya.
 */
'use strict';

const QBRace = (() => {
  const { el, number } = QB;
  const BODY = 120 / 172;        // perbandingan lebar dan tinggi gambar karakter
  const NAME_HEIGHT = 18;        // ruang nama di bawah kaki
  const SOLO_LIMIT = 6;          // sampai sekian siswa, tiap siswa punya lajur sendiri
  const SOLO_NAME = 132;         // ruang nama di belakang pelari pada lajur sendiri
  const START_SHARE = 0.3;       // bagian lebar layar untuk barisan start
  const CROWD_HEIGHT = 58;
  const TIGHT = 0.72;            // jarak terapat antar pelari selajur, dibanding lebar badan
  const READY_MS = 700;
  const RUN_MS = 3400;
  const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');

  let root = null;
  let size = null;
  let runners = [];
  let phase = 'before';          // 'before' | 'after'
  let timers = [];

  // --- Tata letak ------------------------------------------------------------
  /** Kelas kecil: satu lajur tetap untuk tiap siswa. Kelas besar: lajur dibagi, namanya di bawah kaki. */
  function measure() {
    const width = root.clientWidth;
    const room = root.clientHeight - root.querySelector('.race-head').offsetHeight - CROWD_HEIGHT;
    const solo = runners.length <= SOLO_LIMIT;
    let best = null;
    if (solo) {
      const lane = Math.min(150, room / runners.length);
      best = { lanes: runners.length, lane, rows: 1, body: Math.min(130, lane * 1.35 * BODY) };
    } else {
      // Mencari jumlah lajur yang membuat wajah siswa sebesar mungkin.
      for (let lanes = 3; lanes <= 9; lanes += 1) {
        const lane = room / lanes;
        const rows = Math.ceil(runners.length / lanes);
        const body = Math.min((lane - NAME_HEIGHT) * 1.2 * BODY, (width * START_SHARE) / (rows * 0.8));
        if (!best || body > best.body) best = { lanes, lane, rows, body };
      }
    }
    const { lanes, lane, rows, body } = best;
    const gap = Math.min(body * 0.95, (width * START_SHARE) / rows);
    const start = solo ? SOLO_NAME + body * 0.6 : body * 0.75 + gap * (rows - 0.5);
    const finish = width - Math.max(body * 0.75, 60);
    size = { lanes, lane, body, gap, start, finish, solo, height: body / BODY, floor: solo ? 5 : NAME_HEIGHT };
    root.style.setProperty('--lane', `${lane}px`);
    root.style.setProperty('--lanes', lanes);
    root.style.setProperty('--body', `${body}px`);
    root.style.setProperty('--name', `${Math.min(gap, body * TIGHT) - 2}px`);
    root.style.setProperty('--start', `${start + body * 0.45}px`);
    root.style.setProperty('--finish', `${finish}px`);
    root.classList.toggle('is-solo', solo);
    root.classList.toggle('is-crowded', runners.length > 24);
  }

  /** Titik tiap pelari. at: 'from' atau 'to', rank: 'rank_before' atau 'rank'. */
  function places(at, rank) {
    const { lanes, body, gap, start, finish, solo } = size;
    const result = new Map();
    if (solo) {
      [...runners].sort((a, b) => a.id - b.id).forEach((runner, lane) => {
        result.set(runner.id, { x: start + runner[at] * (finish - start), lane });
      });
      return result;
    }
    const lastInLane = new Array(lanes).fill(Infinity);
    let ahead = Infinity;
    [...runners].sort((a, b) => a[rank] - b[rank]).forEach((runner, i) => {
      const lane = i % lanes;
      const waiting = runner[at] === 0;
      const stagger = waiting && lane % 2 ? gap / 2 : 0;
      const space = waiting ? gap : Math.min(gap, body * TIGHT); // rapat, tetapi wajah di belakang tetap terlihat
      // Tidak menutupi teman selajur, dan tidak pernah menyalip siswa yang peringkatnya di atas.
      const x = Math.min(start + runner[at] * (finish - start) - stagger, lastInLane[lane] - space, stagger ? Infinity : ahead);
      lastInLane[lane] = x;
      if (!stagger) ahead = x;
      result.set(runner.id, { x, lane });
    });
    return result;
  }

  const transform = ({ x, lane }) => `translate(${x - size.body / 2}px, ${(lane + 1) * size.lane - size.floor - size.height}px)`;

  function put(target) {
    runners.forEach((runner) => {
      const place = target.get(runner.id);
      runner.place = place;
      runner.node.style.transform = transform(place);
      runner.node.style.zIndex = place.lane + 1;
    });
  }

  /** "Farhan Maulana" menjadi "Farhan". */
  function shortName(name) {
    const first = name.split(' ')[0];
    return first.length > 2 ? first : name;
  }

  function label(runner, rank, at) {
    runner.badge.textContent = rank;
    runner.badge.hidden = !size.solo && rank > 3; // lajur ramai: ruangnya dipakai untuk nama
    runner.node.classList.toggle('is-first', rank === 1 && runner[at] > 0);
  }

  // --- Lomba -------------------------------------------------------------------
  function run(isFinal) {
    const target = places('to', 'rank');
    phase = 'after';
    runners.forEach((runner, i) => {
      const from = runner.place;
      const to = target.get(runner.id);
      const moves = runner.to > runner.from;
      QBAvatar.setState(runner.avatar, moves ? 'is-running' : 'is-idle');
      if (!reduced.matches) {
        // Tiap siswa punya irama sendiri, jadi saling salip di tengah lintasan.
        const surge = ((i * 7919) % 11) / 11 - 0.5;
        const point = (part, lift) => transform({
          x: from.x + (to.x - from.x) * Math.max(0, Math.min(1, part + (moves ? surge * lift : 0))),
          lane: from.lane + (to.lane - from.lane) * part,
        });
        runner.node.animate([
          { transform: point(0, 0), easing: 'ease-in' },
          { transform: point(0.3, 0.24), offset: 0.3, easing: 'linear' },
          { transform: point(0.68, 0.3), offset: 0.66, easing: 'ease-out' },
          { transform: point(1, 0) },
        ], { duration: RUN_MS });
      }
    });
    put(target);
    timers.push(setTimeout(() => finish(isFinal), reduced.matches ? 0 : RUN_MS));
  }

  function finish(isFinal) {
    root.classList.remove('is-live');
    root.classList.toggle('is-finished', isFinal);
    runners.forEach((runner) => {
      const won = isFinal && runner.rank === 1 && runner.score > 0;
      QBAvatar.setState(runner.avatar, runner.correct || won ? 'is-happy' : 'is-sad');
      label(runner, runner.rank, 'to');
      if (runner.gain) runner.node.append(el('span', { class: `runner-gain num${runner.gain < 0 ? ' is-minus' : ''}`, text: `${runner.gain > 0 ? '+' : ''}${number(runner.gain)}` }));
    });
    const top = [...runners].sort((a, b) => a.rank - b.rank).slice(0, 3).filter((runner) => runner.score > 0);
    root.querySelector('.race-top').replaceChildren(...top.map((runner) => el('li', {},
      el('b', { text: runner.rank }), el('span', { text: runner.name }), el('span', { class: 'num', text: number(runner.score) }))));
    root.querySelector('.race-head h2').textContent = headline(top, isFinal);
  }

  function headline(top, isFinal) {
    if (!top.length) return 'Belum ada yang melaju';
    return isFinal ? `${top[0].name} menyentuh garis finis!` : `${top[0].name} memimpin balapan`;
  }

  /** data: jawaban host-status.php pada tahap "reveal". */
  function show(container, data) {
    stop();
    const isFinal = data.position >= data.total;
    const isShared = data.race.length > SOLO_LIMIT;
    const people = new Map(data.participants.map((person) => [person.id, person]));
    const track = el('div', { class: 'race-track' }, el('div', { class: 'race-start' }), el('div', { class: 'race-finish' }, el('span', { text: 'FINIS' })));
    runners = data.race.filter((runner) => people.has(runner.id)).map((runner) => {
      const avatar = QBAvatar.build(people.get(runner.id).avatar, 'is-idle');
      const badge = el('b');
      const node = el('div', { class: 'runner' }, avatar, el('span', { class: 'runner-name' }, badge, el('span', { text: isShared ? shortName(runner.name) : runner.name })));
      track.append(node);
      return { ...runner, avatar, badge, node };
    });
    root = el('div', { class: 'race is-live' },
      el('div', { class: 'race-head' },
        el('div', {}, el('p', { class: 'mb-0', text: `Soal ${data.position} dari ${data.total}` }), el('h2', { text: isFinal ? 'Lari terakhir ke garis finis!' : 'Bersedia, siap, lari!' })),
        el('ol', { class: 'race-top' })),
      el('div', { class: 'race-crowd', 'aria-hidden': 'true' }, el('i'), el('i')),
      track);
    container.replaceChildren(root);
    fit(container);
    phase = 'before';
    measure();
    put(places('from', 'rank_before'));
    runners.forEach((runner) => label(runner, runner.rank_before, 'from'));
    timers.push(setTimeout(() => run(isFinal), READY_MS));
  }

  /** Mengisi seluruh layar di antara baris judul dan baris tombol. */
  function fit(container) {
    const bar = document.querySelector('.control-bar').offsetHeight;
    root.style.height = `${Math.max(400, window.innerHeight - container.getBoundingClientRect().top - window.scrollY - bar)}px`;
  }

  function stop() {
    timers.forEach(clearTimeout);
    timers = [];
  }

  window.addEventListener('resize', () => {
    if (!root || !root.isConnected || !root.offsetParent) return;
    fit(root.parentElement);
    measure();
    put(phase === 'before' ? places('from', 'rank_before') : places('to', 'rank'));
  });

  return { show, stop };
})();
