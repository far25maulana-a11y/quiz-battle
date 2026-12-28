/* Pemutar musik layar guru: berulang otomatis dan berganti mengikuti tahap permainan. */
'use strict';

const QBMusic = (() => {
  const box = document.getElementById('music');
  if (!box) return { phase() {} };

  const FADE_MS = 600;
  const tracks = JSON.parse(box.dataset.tracks);
  const toggle = document.getElementById('musicToggle');
  const slider = document.getElementById('musicVolume');
  const players = new Map(); // alamat lagu -> { audio, title, timer, failed }
  const saved = (key, fallback) => { try { return localStorage.getItem(key) ?? fallback; } catch { return fallback; } };
  const save = (key, value) => { try { localStorage.setItem(key, value); } catch { /* mode privat: pilihan tidak diingat */ } };

  let on = saved('qb_music_on', '1') === '1';
  let phase = '';
  let quiet = false;
  let blocked = false; // browser menunggu klik pertama sebelum mengizinkan suara
  slider.value = saved('qb_music_volume', '70');

  // Pendengaran manusia tidak linear, jadi nilai penggeser dikuadratkan.
  const level = () => (slider.value / 100) ** 2 * (quiet ? 0.35 : 1);

  function playerFor(track) {
    let player = players.get(track.url);
    if (!player) {
      const audio = new Audio(track.url);
      audio.loop = true;
      audio.volume = 0;
      player = { audio, title: track.title, timer: null, failed: false };
      audio.addEventListener('error', () => {
        player.failed = true;
        QB.toast(`Musik "${track.title}" tidak bisa diputar di browser ini. Coba file MP3.`, true);
        paint();
      });
      players.set(track.url, player);
    }
    return player;
  }

  function fade(player, target, done) {
    clearInterval(player.timer);
    const from = player.audio.volume;
    const begin = performance.now();
    player.timer = setInterval(() => {
      const part = Math.min(1, (performance.now() - begin) / FADE_MS);
      player.audio.volume = from + (target - from) * part;
      if (part === 1) {
        clearInterval(player.timer);
        if (done) done();
      }
    }, 40);
  }

  function stop(player) {
    if (player.audio.paused) return;
    fade(player, 0, () => { player.audio.pause(); player.audio.currentTime = 0; });
  }

  async function apply() {
    const track = tracks[phase];
    const current = on && track ? playerFor(track) : null;
    players.forEach((player) => { if (player !== current) stop(player); });
    if (current && !current.failed) {
      fade(current, level());
      try {
        await current.audio.play();
        blocked = false;
      } catch (error) {
        if (error.name === 'NotAllowedError') blocked = true;
      }
    }
    paint();
  }

  function paint() {
    const track = tracks[phase];
    const player = track && players.get(track.url);
    const sounding = on && Boolean(track) && !blocked && !(player && player.failed);
    toggle.querySelector('i').className = `bi bi-${sounding ? 'volume-up-fill' : 'volume-mute'}`;
    toggle.querySelector('span').textContent = on && track && blocked ? 'Klik untuk menyalakan musik' : 'Musik';
    toggle.setAttribute('aria-pressed', String(on));
    toggle.title = track ? `${on ? 'Matikan' : 'Nyalakan'} musik: ${track.title}` : 'Tahap ini tanpa musik. Pilih lagunya di menu Musik.';
    slider.disabled = !on;
  }

  toggle.addEventListener('click', () => {
    if (!(on && blocked)) on = !on; // saat terblokir, klik ini hanya memberi izin suara
    save('qb_music_on', on ? '1' : '0');
    apply();
  });

  slider.addEventListener('input', () => {
    save('qb_music_volume', slider.value);
    const track = tracks[phase];
    const player = track && players.get(track.url);
    if (player && on) {
      clearInterval(player.timer);
      player.audio.volume = level();
    }
  });

  // Klik atau tombol pertama di mana saja sudah cukup sebagai izin suara.
  ['click', 'keydown'].forEach((type) => document.addEventListener(type, (event) => {
    if (blocked && on && !box.contains(event.target)) apply();
  }));

  /** Mengganti tahap. isQuiet mengecilkan musik, dipakai saat guru membahas jawaban. */
  function setPhase(name, isQuiet = false) {
    if (name === phase && isQuiet === quiet) return;
    phase = name;
    quiet = isQuiet;
    apply();
  }

  paint();
  if (box.dataset.phase) setPhase(box.dataset.phase);

  return { phase: setPhase };
})();
