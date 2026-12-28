/*
 * Memilih karakter dan foto sebelum bergabung.
 * Foto dipotong dan dikecilkan di HP siswa, jadi yang dikirim hanya wajahnya
 * (256 x 256, sekitar 20 KB). Lokasi dan data kamera di foto asli ikut hilang.
 */
'use strict';

const QBPicker = (() => {
  const SIZE = 256;
  const WORK_SIDE = 1200;
  const root = document.getElementById('picker');
  const preview = document.getElementById('pickerPreview');
  const adjust = document.getElementById('pickerAdjust');
  const note = document.getElementById('pickerNote');
  const zoom = document.getElementById('pickerZoom');
  const radios = [...root.querySelectorAll('input[name="character"]')];
  const canvas = QB.el('canvas', { class: 'avatar-photo', width: SIZE, height: SIZE, title: 'Geser untuk mengatur posisi wajah' });
  const context = canvas.getContext('2d');

  let source = null;             // foto kerja (canvas), null = tanpa foto
  let center = { x: 0, y: 0 };   // titik foto yang berada di tengah lingkaran

  const store = (area, key, value) => { try { if (value) area.setItem(key, value); else area.removeItem(key); } catch (e) { /* mode privat */ } };
  const recall = (area, key) => { try { return area.getItem(key) || ''; } catch (e) { return ''; } };
  const chosen = () => radios.find((radio) => radio.checked);

  // --- Karakter ------------------------------------------------------------
  function showCharacter() {
    const body = chosen().parentElement.querySelector('svg').cloneNode(true);
    preview.replaceChildren(body);
    if (source) preview.append(canvas);
    preview.classList.remove('is-idle');
    void preview.offsetWidth; // memulai ulang animasi
    preview.classList.add('is-idle');
  }

  function choose(key) {
    const radio = radios.find((item) => item.value === key) || radios[Math.floor(Math.random() * radios.length)];
    radio.checked = true;
    showCharacter();
    const shelf = radio.closest('.picker-shelf');
    shelf.scrollLeft = radio.parentElement.offsetLeft - (shelf.clientWidth - radio.parentElement.offsetWidth) / 2;
  }

  radios.forEach((radio) => radio.addEventListener('change', showCharacter));

  // --- Foto ----------------------------------------------------------------
  const scale = () => (SIZE / Math.min(source.width, source.height)) * Number(zoom.value);

  function draw() {
    const s = scale();
    const half = SIZE / 2 / s;
    center.x = Math.min(source.width - half, Math.max(half, center.x));
    center.y = Math.min(source.height - half, Math.max(half, center.y));
    context.fillStyle = '#fff'; // PNG transparan
    context.fillRect(0, 0, SIZE, SIZE);
    context.drawImage(source, SIZE / 2 - center.x * s, SIZE / 2 - center.y * s, source.width * s, source.height * s);
  }

  function usePhoto(image) {
    const ratio = Math.min(1, WORK_SIDE / Math.max(image.naturalWidth, image.naturalHeight));
    source = QB.el('canvas', { width: Math.max(1, Math.round(image.naturalWidth * ratio)), height: Math.max(1, Math.round(image.naturalHeight * ratio)) });
    source.getContext('2d').drawImage(image, 0, 0, source.width, source.height);
    center = { x: source.width / 2, y: source.height * (source.height > source.width ? 0.42 : 0.5) }; // wajah biasanya agak ke atas
    zoom.value = 1.3;
    draw();
    adjust.hidden = false;
    note.hidden = true;
    showCharacter();
  }

  function removePhoto() {
    source = null;
    adjust.hidden = true;
    note.hidden = false;
    showCharacter();
  }

  function load(url) {
    return new Promise((resolve, reject) => {
      const image = new Image();
      image.onload = () => (image.naturalWidth ? resolve(image) : reject(new Error('kosong')));
      image.onerror = reject;
      image.src = url;
    });
  }

  root.querySelectorAll('[data-photo-input]').forEach((input) => input.addEventListener('change', async () => {
    const file = input.files[0];
    input.value = ''; // foto yang sama boleh dipilih lagi
    if (!file) return;
    const url = URL.createObjectURL(file);
    try {
      usePhoto(await load(url));
    } catch (error) {
      QB.toast('Foto itu tidak bisa dibuka. Pilih foto JPG atau PNG.', true);
    }
    URL.revokeObjectURL(url);
  }));

  document.getElementById('pickerRemove').addEventListener('click', removePhoto);
  zoom.addEventListener('input', draw);

  let grip = null;
  canvas.addEventListener('pointerdown', (event) => {
    grip = { x: event.clientX, y: event.clientY };
    canvas.setPointerCapture(event.pointerId);
  });
  canvas.addEventListener('pointermove', (event) => {
    if (!grip) return;
    const perPixel = SIZE / canvas.getBoundingClientRect().width / scale();
    center.x -= (event.clientX - grip.x) * perPixel;
    center.y -= (event.clientY - grip.y) * perPixel;
    grip = { x: event.clientX, y: event.clientY };
    draw();
  });
  ['pointerup', 'pointercancel'].forEach((type) => canvas.addEventListener(type, () => { grip = null; }));

  // --- Keadaan awal ---------------------------------------------------------
  const photoData = () => (source ? canvas.toDataURL('image/jpeg', 0.85) : '');

  choose(root.dataset.character || recall(localStorage, 'qb_character'));
  const earlier = root.dataset.photo || recall(sessionStorage, 'qb_photo');
  if (earlier) load(earlier).then((image) => { if (!source) usePhoto(image); }, () => {});

  return {
    value: () => ({ character: chosen().value, photo: photoData() }),
    /** Diingat untuk permainan berikutnya. Foto hanya sampai tab ini ditutup, karena HP bisa dipakai bergantian. */
    remember() {
      store(localStorage, 'qb_character', chosen().value);
      store(sessionStorage, 'qb_photo', photoData());
    },
  };
})();
