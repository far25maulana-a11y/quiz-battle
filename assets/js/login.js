/* Halaman login guru: kotak jawaban yang melayang, dan cahaya berekor yang mengikuti kursor.
   Kotak yang tersentuh cahaya berbalik menjadi centang emas. */
'use strict';

(() => {
  // --- Pengaturan yang mudah diubah ------------------------------------------
  const TILE_COUNT = 16;       // jumlah kotak yang melayang
  const TAIL_MS = 480;         // panjang ekor kursor; makin besar, makin panjang
  const TAIL_WIDTH = 15;       // tebal ekor kursor
  const TAIL_LAYERS = [        // dari cahaya luar ke inti: warna, tebal, dan bagian ekor yang dipakai
    ['rgba(122, 63, 242, .10)', 4.2, 1],
    ['rgba(96, 90, 250, .12)', 3.2, 1],
    ['rgba(58, 140, 255, .20)', 2.2, 1],
    ['rgba(255, 168, 20, .30)', 1.7, 0.85],
    ['rgba(255, 168, 20, .55)', 1.2, 0.8],
    ['rgba(255, 220, 80, .95)', 0.75, 0.62],
    ['rgba(255, 255, 255, 1)', 0.34, 0.45],
  ];
  const SPARK_COLORS = ['#ffd028', '#ffffff', '#93c5ff', '#ffa814'];
  const TILE_FACES = [         // tulisan, warna kotak, warna tepi bawah, warna tulisan
    ['?', '#ffffff', '#a9b4e6', '#141b52'],
    ['A', '#7a3ff2', '#4d20ab', '#ffffff'],
    ['B', '#0c2a9c', '#071a66', '#ffffff'],
    ['C', '#ffffff', '#a9b4e6', '#7a3ff2'],
    ['D', '#0c2a9c', '#071a66', '#ffffff'],
    ['?', '#7a3ff2', '#4d20ab', '#ffffff'],
  ];
  const CHECK_FACE = ['', '#ffd028', '#b48a00', '#0c123a'];

  const root = document.getElementById('login');
  const logo = root.querySelector('.login-logo');
  const scene = makeLayer('loginScene');
  const light = makeLayer('loginLight');
  // Pengguna yang mematikan animasi di perangkatnya mendapat gambar diam; cahaya kursor tetap ada.
  const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const random = (min, max) => min + Math.random() * (max - min);

  let quality = Math.min(window.devicePixelRatio || 1, 1.5);
  let edge = 0;                // jarak garis emas dari titik tengah layar
  let dir = { x: 1, y: 0 };    // arah tegak lurus garis emas
  let reach = 0;               // panjang garis emas yang terlihat
  let tiles = [];
  let faces = [];
  let checkFace = null;
  const sparks = [];
  const trail = [];            // jejak kursor: { x, y, t }
  const pointer = { x: 0, y: 0, glow: 0, inside: false };

  function makeLayer(id) {
    const canvas = document.getElementById(id);
    return { canvas, ctx: canvas.getContext('2d'), w: 0, h: 0 };
  }

  function resize() {
    const oldWidth = scene.w;
    [[scene, root.clientWidth, root.clientHeight], [light, window.innerWidth, window.innerHeight]].forEach(([layer, w, h]) => {
      layer.w = w;
      layer.h = h;
      layer.canvas.width = Math.round(w * quality);
      layer.canvas.height = Math.round(h * quality);
    });
    // Letak garis emas dibaca dari login.css supaya gambar dan latarnya selalu cocok.
    const css = getComputedStyle(root);
    const angle = parseFloat(css.getPropertyValue('--tilt')) * Math.PI / 180;
    const split = parseFloat(css.getPropertyValue('--split')) / 100;
    dir = { x: Math.sin(angle), y: -Math.cos(angle) };
    edge = (split - 0.5) * (Math.abs(scene.w * dir.x) + Math.abs(scene.h * dir.y));
    reach = Math.hypot(scene.w, scene.h);
    // Tinggi layar HP berubah saat keyboard muncul; kotak hanya ditata ulang bila lebarnya berubah.
    if (scene.w !== oldWidth) tiles.forEach((tile) => placeTile(tile, true));
    if (calm && faces.length) drawScene(0, 0);
  }

  /** Jarak titik dari garis emas. Nilai minus berarti di sisi logo. */
  const depth = (x, y) => (x - scene.w / 2) * dir.x + (y - scene.h / 2) * dir.y - edge;

  // --- Kotak jawaban -----------------------------------------------------------
  function makeFace([label, fill, side, ink]) {
    const size = 96;
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 128;
    const c = canvas.getContext('2d');
    c.translate(16, 12);
    c.fillStyle = side;
    c.beginPath(); c.roundRect(0, 9, size, size, 22); c.fill();
    c.fillStyle = fill;
    c.beginPath(); c.roundRect(0, 0, size, size, 22); c.fill();
    if (label) {
      c.fillStyle = ink;
      c.font = '800 54px Unbounded, "Trebuchet MS", sans-serif';
      c.textAlign = 'center';
      c.textBaseline = 'middle';
      c.fillText(label, size / 2, size / 2 + 4);
    } else {
      c.strokeStyle = ink;
      c.lineWidth = 14;
      c.lineCap = c.lineJoin = 'round';
      c.beginPath(); c.moveTo(25, 50); c.lineTo(42, 67); c.lineTo(72, 31); c.stroke();
    }
    return canvas;
  }

  /** Menaruh kotak pada sisi logo, sejauh mungkin dari kotak lain. anywhere = false berarti masuk dari bawah. */
  function placeTile(tile, anywhere) {
    let best = -1;
    for (let i = 0; i < 24; i += 1) {
      const x = random(20, scene.w - 20);
      const y = anywhere ? random(0, scene.h) : scene.h + 70;
      const gap = Math.min(...tiles.filter((other) => other !== tile).map((other) => Math.hypot(other.x - x, other.y - y)), 9999);
      if (depth(x, Math.min(y, scene.h)) < -50 && gap > best) {
        best = gap;
        tile.x = x;
        tile.y = y;
      }
    }
    tile.flip = 0;
    tile.push = { x: 0, y: 0 };
  }

  function makeTiles() {
    const count = Math.round(TILE_COUNT * Math.min(1, Math.max(0.55, scene.w / 1300)));
    tiles = [];
    for (let i = 0; i < count; i += 1) {
      const near = 0.45 + 0.55 * ((i + 1) / count); // kotak jauh lebih kecil dan lebih lambat
      const tile = { face: faces[i % faces.length], near, size: 74 * near, speed: 34 * near, spin: random(-0.35, 0.35), phase: random(0, 6.3), x: 0, y: 0 };
      placeTile(tile, true);
      tiles.push(tile);
    }
  }

  function moveTile(tile, dt) {
    tile.y += (tile.push.y - tile.speed) * dt;
    tile.x += tile.push.x * dt;
    tile.push.x *= 0.94;
    tile.push.y *= 0.94;
    if (tile.flip > 0 && tile.flip < 1) tile.flip = Math.min(1, tile.flip + dt / 0.45);
    if (tile.y < -80 || depth(tile.x, tile.y) > 60) placeTile(tile, false);

    const dx = tile.x - pointer.x;
    const dy = tile.y - (pointer.y + window.scrollY);
    const distance = Math.hypot(dx, dy) || 1;
    if (pointer.inside && tile.flip === 0 && distance < tile.size * 0.75 && depth(tile.x, tile.y) < 0) {
      tile.flip = 0.01;
      tile.push = { x: dx / distance * 130, y: dy / distance * 130 };
      burst(tile.x, tile.y - window.scrollY, 12, 190);
    }
  }

  function drawTile(c, tile, time) {
    const fade = Math.min(1, Math.max(0, -depth(tile.x, tile.y) / 70)); // memudar saat mendekati garis emas
    if (fade === 0) return;
    const turn = Math.cos(Math.PI * tile.flip);
    c.save();
    c.globalAlpha = fade * (0.35 + 0.65 * tile.near);
    c.translate(tile.x + Math.sin(time * 0.7 + tile.phase) * 14, tile.y);
    c.rotate(tile.spin + Math.sin(time * 0.5 + tile.phase) * 0.18);
    c.scale(Math.max(0.04, Math.abs(turn)) * tile.size / 96, tile.size / 96);
    c.drawImage(tile.flip > 0.5 ? checkFace : tile.face, -64, -60);
    c.restore();
  }

  // --- Panggung: pita miring, kilau garis emas, kotak, cincin ---------------------
  const BANDS = [[0, 150, 46, 0.10], [0.3, 60, 74, 0.16], [0.55, 230, 34, 0.07], [0.8, 34, 96, 0.22]]; // awal, lebar, laju, terang

  function drawScene(time, dt) {
    const c = scene.ctx;
    c.setTransform(quality, 0, 0, quality, 0, 0);
    c.clearRect(0, 0, scene.w, scene.h);

    c.save();
    c.translate(scene.w / 2, scene.h / 2);
    c.rotate(Math.atan2(dir.y, dir.x)); // sekarang sumbu x tegak lurus garis emas
    BANDS.forEach(([start, width, speed, alpha]) => {
      const span = reach + width;
      const from = edge - span + ((start * span + time * speed) % span);
      const to = Math.min(from + width, edge - 8.5);
      if (to <= from) return;
      c.fillStyle = `rgba(147, 214, 255, ${alpha})`;
      c.fillRect(from, -reach, to - from, reach * 2);
    });
    if (!calm) {
      const at = ((time * 0.34) % 1) * (reach + 500) - reach / 2 - 250;
      const shine = c.createLinearGradient(0, at - 170, 0, at + 170);
      shine.addColorStop(0, 'rgba(255, 255, 255, 0)');
      shine.addColorStop(0.5, 'rgba(255, 255, 255, .95)');
      shine.addColorStop(1, 'rgba(255, 255, 255, 0)');
      c.fillStyle = shine;
      c.fillRect(edge - 8.5, at - 170, 17, 340);
    }
    c.restore();

    tiles.forEach((tile) => {
      if (!calm) moveTile(tile, dt);
      drawTile(c, tile, time);
    });
    drawRing(c, time, false, window.scrollY);
  }

  /** Komet emas yang mengitari logo. Separuh lintasannya di belakang logo, separuh di depan. */
  function drawRing(c, time, front, offsetY) {
    if (calm) return;
    const box = logo.getBoundingClientRect();
    const cx = box.left + box.width / 2;
    const cy = box.top + box.height * 0.52 + offsetY;
    c.save();
    c.translate(cx, cy);
    c.rotate(-0.2);
    const point = (a) => [Math.cos(a) * box.width * 0.6, Math.sin(a) * box.width * 0.17];
    for (let i = 34; i >= 0; i -= 1) {
      const a = time * 1.5 - i * 0.045;
      if ((Math.sin(a) > 0) !== front) continue;
      const life = 1 - i / 35;
      c.strokeStyle = i < 5 ? '#fff6cf' : '#ffd028';
      c.globalAlpha = life ** 1.5;
      c.lineWidth = 1 + 7 * life * (box.width / 500);
      c.beginPath(); c.moveTo(...point(a)); c.lineTo(...point(a - 0.05)); c.stroke();
    }
    c.restore();
  }

  // --- Percikan ----------------------------------------------------------------------
  function burst(x, y, count, power) {
    if (calm) return;
    for (let i = 0; i < count && sparks.length < 140; i += 1) {
      const angle = random(0, Math.PI * 2);
      const speed = random(0.25, 1) * power;
      sparks.push({ x, y, vx: Math.cos(angle) * speed, vy: Math.sin(angle) * speed, age: 0, life: random(0.35, 0.8), size: random(1.5, 4), color: SPARK_COLORS[Math.floor(random(0, SPARK_COLORS.length))] });
    }
  }

  function drawSparks(c, dt) {
    for (let i = sparks.length - 1; i >= 0; i -= 1) {
      const s = sparks[i];
      s.age += dt;
      if (s.age >= s.life) { sparks.splice(i, 1); continue; }
      s.vy += 260 * dt;
      s.x += s.vx * dt;
      s.y += s.vy * dt;
      c.globalAlpha = 1 - s.age / s.life;
      c.fillStyle = s.color;
      c.beginPath(); c.arc(s.x, s.y, s.size * (1 - 0.5 * s.age / s.life), 0, Math.PI * 2); c.fill();
    }
    c.globalAlpha = 1;
  }

  // --- Cahaya kursor ---------------------------------------------------------------------
  function drawTail(c, now) {
    while (trail.length && now - trail[0].t > TAIL_MS) trail.shift();
    if (trail.length < 2) return;
    const points = trail.map((p, i) => {
      const a = trail[Math.max(0, i - 1)];
      const b = trail[Math.min(trail.length - 1, i + 1)];
      const length = Math.hypot(b.x - a.x, b.y - a.y) || 1;
      return { x: p.x, y: p.y, nx: -(b.y - a.y) / length, ny: (b.x - a.x) / length, life: 1 - (now - p.t) / TAIL_MS };
    });
    TAIL_LAYERS.forEach(([color, width, part]) => {
      const sides = [];
      points.forEach((p) => {
        const life = (p.life - (1 - part)) / part; // inti lebih pendek daripada cahaya luarnya
        // Meruncing ke ujung ekor, dan sedikit mengecil di dekat kursor supaya menyatu dengan cahayanya.
        if (life > 0) sides.push([p, life ** 1.3 * Math.min(1, 0.3 + (1 - p.life) * 5) * TAIL_WIDTH * width / 2]);
      });
      if (sides.length < 2) return;
      const outline = [...sides.map(([p, r]) => [p.x + p.nx * r, p.y + p.ny * r]), ...sides.reverse().map(([p, r]) => [p.x - p.nx * r, p.y - p.ny * r])];
      c.fillStyle = color;
      c.beginPath();
      c.moveTo(...outline[0]);
      for (let i = 1; i < outline.length - 1; i += 1) { // garis lengkung supaya ekor tidak patah-patah
        const [x, y] = outline[i];
        const [nextX, nextY] = outline[i + 1];
        c.quadraticCurveTo(x, y, (x + nextX) / 2, (y + nextY) / 2);
      }
      c.closePath();
      c.fill();
    });
  }

  function glowCircle(c, radius, stops, alpha) {
    const gradient = c.createRadialGradient(pointer.x, pointer.y, 0, pointer.x, pointer.y, radius);
    stops.forEach(([at, color]) => gradient.addColorStop(at, color));
    c.globalAlpha = alpha;
    c.fillStyle = gradient;
    c.fillRect(pointer.x - radius, pointer.y - radius, radius * 2, radius * 2);
    c.globalAlpha = 1;
  }

  function drawLight(time, now, dt) {
    const c = light.ctx;
    c.setTransform(quality, 0, 0, quality, 0, 0);
    c.clearRect(0, 0, light.w, light.h);
    drawRing(c, time, true, 0);
    pointer.glow += ((pointer.inside ? 1 : 0) - pointer.glow) * Math.min(1, dt * 9);
    if (pointer.glow > 0.01) glowCircle(c, 230, [[0, 'rgba(120, 170, 255, .26)'], [0.45, 'rgba(90, 110, 255, .09)'], [1, 'rgba(90, 110, 255, 0)']], pointer.glow);
    drawTail(c, now);
    if (pointer.glow > 0.01) {
      const pulse = 1 + Math.sin(time * 5) * 0.08;
      glowCircle(c, 34 * pulse, [[0, 'rgba(255, 255, 255, 1)'], [0.16, 'rgba(255, 244, 190, .95)'], [0.34, 'rgba(255, 208, 40, .55)'], [1, 'rgba(255, 168, 20, 0)']], pointer.glow);
    }
    drawSparks(c, dt);
  }

  function follow(event) {
    const now = performance.now();
    const steps = event.getCoalescedEvents ? event.getCoalescedEvents() : [];
    (steps.length ? steps : [event]).forEach((step) => {
      const last = trail[trail.length - 1];
      if (!last || Math.hypot(step.clientX - last.x, step.clientY - last.y) > 3) trail.push({ x: step.clientX, y: step.clientY, t: now });
    });
    const speed = Math.hypot(event.clientX - pointer.x, event.clientY - pointer.y);
    pointer.x = event.clientX;
    pointer.y = event.clientY;
    if (pointer.inside && speed > 14 && Math.random() < 0.5) burst(pointer.x, pointer.y, 1, 70);
    pointer.inside = true;
  }

  function leave() { pointer.inside = false; }

  window.addEventListener('pointermove', follow);
  window.addEventListener('pointerdown', (event) => { follow(event); burst(event.clientX, event.clientY, 16, 230); });
  window.addEventListener('pointerup', (event) => { if (event.pointerType !== 'mouse') leave(); });
  window.addEventListener('pointercancel', leave);
  document.documentElement.addEventListener('pointerleave', leave);
  window.addEventListener('resize', resize);

  // --- Putaran gambar ------------------------------------------------------------------------
  let before = performance.now();
  let slowFrames = 0;
  let frames = 0;

  function frame(now) {
    const dt = Math.min(0.05, (now - before) / 1000);
    // Komputer lama: turunkan ketajaman gambar supaya gerakannya tetap lancar.
    frames += 1;
    if (now - before > 26 && now - before < 200) slowFrames += 1;
    if (frames === 120) {
      if (slowFrames > 60 && quality > 0.75) {
        quality = quality > 1 ? 1 : 0.75;
        resize();
      }
      frames = slowFrames = 0;
    }
    before = now;
    if (!calm) drawScene(now / 1000, dt);
    drawLight(now / 1000, now, dt);
    requestAnimationFrame(frame);
  }

  async function start() {
    try { await document.fonts.load('800 54px Unbounded', 'ABCD?'); } catch { /* memakai huruf cadangan */ }
    faces = TILE_FACES.map(makeFace);
    checkFace = makeFace(CHECK_FACE);
    resize();
    makeTiles();
    if (calm) drawScene(0, 0);
    requestAnimationFrame(frame);
  }
  start();
})();
