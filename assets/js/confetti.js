/* Konfeti saat juara pertama muncul di podium. Digambar sendiri di canvas, tanpa pustaka. */
'use strict';

(() => {
  const canvas = document.getElementById('confetti');
  const podium = document.getElementById('podium');
  if (!canvas || !podium || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  const context = canvas.getContext('2d');
  const colors = ['#ffd028', '#1e7bff', '#7a3ff2', '#ffffff', '#93c5ff', '#c4adff'];
  const ratio = Math.min(2, window.devicePixelRatio || 1);
  let pieces = [];
  let last = 0;

  function resize() {
    canvas.width = innerWidth * ratio;
    canvas.height = innerHeight * ratio;
  }

  function burst(originX, direction) {
    const amount = innerWidth < 600 ? 60 : 110;
    for (let i = 0; i < amount; i += 1) {
      pieces.push({
        x: originX, y: innerHeight * 0.75,
        vx: direction * (120 + Math.random() * 520), vy: -(520 + Math.random() * 620),
        size: 6 + Math.random() * 8, spin: Math.random() * 6.28, turn: (Math.random() - 0.5) * 12,
        color: colors[i % colors.length],
      });
    }
  }

  function draw(time) {
    const dt = Math.min(0.04, (time - last) / 1000);
    last = time;
    context.setTransform(ratio, 0, 0, ratio, 0, 0);
    context.clearRect(0, 0, innerWidth, innerHeight);
    pieces = pieces.filter((p) => p.y < innerHeight + 30);
    pieces.forEach((p) => {
      p.vy += 900 * dt;
      p.vx *= 1 - 0.9 * dt;
      p.vy = Math.min(p.vy, 330);
      p.x += p.vx * dt;
      p.y += p.vy * dt;
      p.spin += p.turn * dt;
      context.save();
      context.translate(p.x, p.y);
      context.rotate(p.spin);
      context.fillStyle = p.color;
      context.fillRect(-p.size / 2, (-p.size / 2) * Math.cos(p.spin * 2), p.size, p.size * Math.cos(p.spin * 2));
      context.restore();
    });
    if (pieces.length) requestAnimationFrame(draw);
    else canvas.remove();
  }

  resize();
  addEventListener('resize', resize);
  setTimeout(() => { // bersamaan dengan munculnya juara pertama
    burst(0, 1);
    burst(innerWidth, -1);
    last = performance.now();
    requestAnimationFrame(draw);
  }, 3100);
})();
