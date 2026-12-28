/* Menyusun karakter siswa di layar guru. Tubuhnya dari <template id="character-...">. */
'use strict';

const QBAvatar = (() => {
  /** avatar: { character, color, photo } dari server. */
  function build(avatar, state = '') {
    const node = QB.el('span', { class: `avatar color-${avatar.color} ${state}`.trim() });
    node.append(document.getElementById(`character-${avatar.character}`).content.cloneNode(true));
    if (avatar.photo) {
      const photo = QB.el('img', { class: 'avatar-photo', src: avatar.photo, alt: '' });
      photo.addEventListener('error', () => photo.remove()); // foto sudah dihapus: wajah bawaan muncul lagi
      node.append(photo);
    }
    return node;
  }

  const STATES = ['is-idle', 'is-running', 'is-happy', 'is-sad'];
  function setState(node, state) {
    node.classList.remove(...STATES);
    if (state) node.classList.add(state);
  }

  /** Penanda untuk mengetahui apakah siswa mengganti karakter atau fotonya. */
  const signature = (avatar) => `${avatar.character}|${avatar.color}|${avatar.photo || ''}`;

  return { build, setState, signature };
})();
