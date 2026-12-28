/* Pratinjau resmi, tombol bagikan, dan pengakuan "Saya Sudah Like". */
'use strict';

(() => {
  /** Memasang embed resmi. Bila gagal, kartu tautan di halaman tetap berfungsi. */
  async function loadEmbed(box, previewUrl) {
    const data = await QB.api(previewUrl);
    if (!data.available) return false;
    box.innerHTML = data.html; // HTML dari Meta oEmbed; CSP halaman menolak skrip sisipan
    if (window.instgrm) window.instgrm.Embeds.process();
    else if (!document.getElementById('igScript')) {
      document.body.append(QB.el('script', { id: 'igScript', src: 'https://www.instagram.com/embed.js', async: true }));
    }
    return true;
  }

  const studentBox = document.getElementById('igEmbed');
  if (studentBox) loadEmbed(studentBox, studentBox.dataset.previewUrl).catch(() => {});

  // Halaman guru: pratinjau dimuat saat diminta.
  document.querySelectorAll('[data-preview-target]').forEach((button) => button.addEventListener('click', async () => {
    const box = document.getElementById(`preview-${button.dataset.previewTarget}`);
    const label = button.textContent;
    button.disabled = true;
    button.textContent = 'Memuat...';
    try {
      const found = await loadEmbed(box, `instagram-preview.php?target_id=${button.dataset.previewTarget}`);
      if (!found) box.replaceChildren(QB.el('p', { class: 'soft mb-0', text: 'Pratinjau resmi tidak tersedia. Penyebab umumnya: akun privat, embed dimatikan, atau komputer ini tidak terhubung ke internet. Siswa tetap melihat kartu dan link postingan.' }));
    } catch (error) { QB.toast(error.message, true); }
    button.disabled = false;
    button.textContent = label;
  }));

  // navigator.share hanya tersedia di HTTPS, jadi disediakan pilihan lain.
  const share = document.getElementById('shareButton');
  if (share) {
    share.addEventListener('click', async () => {
      const { url, text } = share.dataset;
      if (navigator.share) {
        try { await navigator.share({ title: text, url }); return; } catch (error) { if (error.name === 'AbortError') return; }
      }
      const links = document.getElementById('shareLinks');
      if (!links.children.length) {
        const message = encodeURIComponent(`${text} ${url}`);
        links.append(
          QB.el('a', { class: 'btn btn-quiet', href: `https://wa.me/?text=${message}`, target: '_blank', rel: 'noopener noreferrer' }, QB.icon('whatsapp'), ' WhatsApp'),
          QB.el('a', { class: 'btn btn-quiet', href: `https://t.me/share/url?url=${encodeURIComponent(url)}&text=${encodeURIComponent(text)}`, target: '_blank', rel: 'noopener noreferrer' }, QB.icon('telegram'), ' Telegram'),
          QB.el('button', { class: 'btn btn-quiet', type: 'button', 'data-copy': url }, QB.icon('copy'), ' Salin link'));
      }
      const box = document.getElementById('shareChoices');
      box.hidden = !box.hidden;
    });
  }

  const claim = document.getElementById('claimLike');
  if (claim) {
    claim.addEventListener('change', async () => {
      try {
        await QB.api('instagram-claim.php', { claimed: claim.checked });
        QB.toast(claim.checked ? 'Pengakuanmu dicatat. Terima kasih!' : 'Pengakuanmu dibatalkan.');
      } catch (error) {
        claim.checked = !claim.checked;
        QB.toast(error.message, true);
      }
    });
  }
})();
