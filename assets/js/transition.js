/* Dimuat di <head>. Transisi antarhalaman boleh dibatalkan browser saat halaman cepat berganti; itu bukan error. */
'use strict';

['pageswap', 'pagereveal'].forEach((name) => window.addEventListener(name, (event) => {
  const transition = event.viewTransition;
  if (transition) [transition.ready, transition.finished].forEach((promise) => promise && promise.catch(() => {}));
}));
