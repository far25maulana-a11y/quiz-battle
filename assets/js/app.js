/* Fungsi bersama untuk semua halaman: fetch, notifikasi, konfirmasi, salin, bagikan. */
'use strict';

const QB = (() => {
  const base = document.body.dataset.base || '';
  const csrf = document.body.dataset.csrf || '';

  class ApiError extends Error {
    constructor(message, code, status) {
      super(message);
      this.code = code;
      this.status = status;
    }
  }

  /** Memanggil API. Mengirim body berarti POST dengan token CSRF. */
  async function api(path, body) {
    const options = { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' };
    if (body !== undefined) {
      options.method = 'POST';
      options.headers['Content-Type'] = 'application/json';
      options.headers['X-CSRF-Token'] = csrf;
      options.body = JSON.stringify(body);
    }
    if (window.AbortSignal && AbortSignal.timeout) options.signal = AbortSignal.timeout(12000);

    let response;
    try {
      response = await fetch(`${base}/api/${path}`, options);
    } catch (error) {
      throw new ApiError('Koneksi ke server terputus. Periksa Wi-Fi.', 'network', 0);
    }
    let data = null;
    try { data = await response.json(); } catch (error) { /* ditangani di bawah */ }
    if (!data || !data.ok) {
      throw new ApiError((data && data.error) || 'Server tidak memberi jawaban yang benar.', (data && data.code) || 'server', response.status);
    }
    return data;
  }

  /** Membuat elemen. Teks selalu lewat textContent, jadi nama siswa tidak bisa menyisipkan HTML. */
  function el(tag, props = {}, ...children) {
    const node = document.createElement(tag);
    for (const [key, value] of Object.entries(props)) {
      if (value === null || value === undefined || value === false) continue;
      if (key === 'class') node.className = value;
      else if (key === 'text') node.textContent = value;
      else if (key.startsWith('on')) node.addEventListener(key.slice(2), value);
      else node.setAttribute(key, value === true ? '' : value);
    }
    node.append(...children.filter((child) => child !== null && child !== undefined));
    return node;
  }

  const icon = (name) => el('i', { class: `bi bi-${name}`, 'aria-hidden': 'true' });
  const number = (value) => Number(value).toLocaleString('id-ID');

  function toast(message, bad = false) {
    const item = el('div', { class: `toast-item${bad ? ' bad' : ''}`, text: message });
    document.getElementById('toasts').append(item);
    setTimeout(() => item.remove(), 4500);
  }

  /** Dialog konfirmasi. Mengembalikan Promise<boolean>. */
  function confirmDialog(title, text, yesLabel) {
    const modalNode = document.getElementById('confirmModal');
    document.getElementById('confirmTitle').textContent = title;
    document.getElementById('confirmText').textContent = text;
    const yes = document.getElementById('confirmYes');
    yes.textContent = yesLabel;
    const modal = bootstrap.Modal.getOrCreateInstance(modalNode);
    return new Promise((resolve) => {
      let answer = false;
      yes.onclick = () => { answer = true; modal.hide(); };
      modalNode.addEventListener('hidden.bs.modal', () => resolve(answer), { once: true });
      modal.show();
    });
  }

  /**
   * navigator.clipboard hanya ada di HTTPS atau localhost. HP siswa membuka
   * http://192.168.x.x, jadi cara lama (execCommand) tetap diperlukan.
   */
  async function copy(text) {
    try {
      if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(text);
        return true;
      }
    } catch (error) { /* lanjut ke cara lama */ }
    const area = el('textarea', { readonly: true, style: 'position:fixed;top:0;left:0;opacity:0' });
    area.value = text;
    document.body.append(area);
    area.select();
    area.setSelectionRange(0, text.length);
    let done = false;
    try { done = document.execCommand('copy'); } catch (error) { done = false; }
    area.remove();
    return done;
  }

  /**
   * Polling hemat: jedanya ditentukan server, melambat saat tab tersembunyi
   * atau koneksi bermasalah, dan berhenti saat handler mengembalikan 0.
   */
  function poll(task, onError) {
    let timer = null;
    let failures = 0;
    let stopped = false;
    let running = false;

    async function run() {
      if (stopped || running) return;
      running = true;
      clearTimeout(timer);
      let delay;
      try {
        delay = await task();
        failures = 0;
        if (onError) onError(null);
      } catch (error) {
        failures += 1;
        const fatal = onError ? onError(error) === false : false;
        delay = fatal ? 0 : Math.min(10000, 1000 * 2 ** failures);
      }
      running = false;
      if (stopped || !delay) { stopped = true; return; }
      timer = setTimeout(run, document.hidden ? Math.max(delay, 5000) : delay);
    }

    document.addEventListener('visibilitychange', () => { if (!document.hidden) run(); });
    run();
    return { now: run, stop() { stopped = true; clearTimeout(timer); } };
  }

  /** Pengatur waktu dua bar. Memakai performance.now(), bukan jam HP. */
  function versusTimer(root) {
    const output = root.querySelector('output');
    let frame = 0;
    function stop() { cancelAnimationFrame(frame); frame = 0; }
    function start(leftMs, totalMs, onEnd) {
      stop();
      const end = performance.now() + leftMs;
      const tick = () => {
        const left = Math.max(0, end - performance.now());
        root.style.setProperty('--left', Math.min(1, left / totalMs));
        output.textContent = Math.ceil(left / 1000);
        root.classList.toggle('is-low', left <= 5000);
        if (left > 0) frame = requestAnimationFrame(tick);
        else if (onEnd) onEnd();
      };
      tick();
    }
    return { start, stop };
  }

  function timerMarkup() {
    return el('div', { class: 'versus-timer', role: 'timer', 'aria-label': 'Sisa waktu dalam detik' },
      el('div', { class: 'bar' }, el('i')), el('output', { text: '' }), el('div', { class: 'bar' }, el('i')));
  }

  function boardRow(row) {
    return el('li', { class: row.me ? 'me' : null },
      el('span', { class: 'place', text: row.rank }),
      el('span', { class: 'who' }, document.createTextNode(row.name),
        el('small', { text: `${row.correct} benar, ${row.wrong} salah, ${row.time}` })),
      el('span', { class: 'pts', text: number(row.score) }));
  }

  // Formulir dengan data-confirm meminta persetujuan dulu.
  document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (form.dataset.confirm && form.dataset.confirmed !== '1') {
      event.preventDefault();
      const yes = await confirmDialog(form.dataset.confirm, form.dataset.confirmText || '', form.dataset.confirmYes || 'Ya');
      if (yes) {
        form.dataset.confirmed = '1';
        form.requestSubmit();
      }
      return;
    }
    // Cegah kirim ganda karena tombol diklik dua kali.
    if (form.method === 'post' && !event.defaultPrevented) {
      if (form.dataset.sent === '1') event.preventDefault();
      form.dataset.sent = '1';
    }
  });
  window.addEventListener('pageshow', () => document.querySelectorAll('form[data-sent]').forEach((form) => {
    delete form.dataset.sent;
    delete form.dataset.confirmed;
  }));

  document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-copy]');
    if (!button) return;
    const done = await copy(button.dataset.copy);
    toast(done ? 'Link disalin.' : 'Link tidak bisa disalin otomatis. Tekan lama pada link untuk menyalin.', !done);
  });

  return { base, api, ApiError, el, icon, number, toast, confirm: confirmDialog, copy, poll, versusTimer, timerMarkup, boardRow };
})();
