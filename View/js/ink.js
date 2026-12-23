/* View/js/ink.js — home page: the mouse is a brush. A red stroke follows it on the white of the first screen, behind the text,
   and dries in a second and a half. A click throws some drops. Mouse only; nothing when animations are stopped. */
(() => {
  const cv = document.querySelector('.hero-ink'), hero = cv && cv.closest('.hero');
  if (!cv || document.documentElement.classList.contains('calm') || !matchMedia('(hover:hover) and (pointer:fine)').matches) return;
  const x = cv.getContext('2d'), LIFE = 1.5, K = Math.min(devicePixelRatio || 1, 1.5), R = Math.random, hairs = Array.from({ length: 24 }, (_, i) => ({ o: (i / 23 - .5) * 2, w: 1 + R() * 2.4, dry: .35 + R() * .65 }));
  let segs = [], drops = [], p = null, raf = 0, w = 0, h = 0, color = '';
  const size = () => { w = hero.clientWidth; h = hero.clientHeight; cv.width = w * K; cv.height = h * K; color = getComputedStyle(document.documentElement).getPropertyValue('--flag').trim() || '#D50B21'; };
  new ResizeObserver(size).observe(hero); addEventListener('ww:theme', size); size();
  const flag = hero.querySelector('.flag'), onFlag = (a, b, r) => { const f = flag.getBoundingClientRect(); return Math.hypot(a + r.left - f.left - f.width / 2, b + r.top - f.top - f.height / 2) < f.width * .47; };
  const draw = t => {
    t /= 1000; x.setTransform(K, 0, 0, K, 0, 0); x.clearRect(0, 0, w, h); x.strokeStyle = x.fillStyle = color; x.lineCap = 'butt';
    segs = segs.filter(s => t - s.t < LIFE); drops = drops.filter(d => t - d.t < LIFE * 1.3);
    segs.forEach(s => {
      const k = (t - s.t) / LIFE, half = s.w * (1 - k * .25);
      x.globalAlpha = .62 * Math.pow(1 - k, 1.4);
      hairs.forEach(q => { if (k > q.dry) return; const o = q.o * half; x.lineWidth = q.w * (1 - k * .5); x.beginPath(); x.moveTo(s.a + s.nx0 * o, s.b + s.ny0 * o); x.lineTo(s.c + s.nx * o, s.d + s.ny * o); x.stroke(); });
    });
    drops.forEach(d => { const a = t - d.t, k = a / (LIFE * 1.3); x.globalAlpha = .8 * (1 - k * k); x.beginPath(); x.arc(d.x + d.vx * (1 - Math.exp(-a * 7)), d.y + d.vy * (1 - Math.exp(-a * 7)), d.r, 0, 7); x.fill(); });
    raf = segs.length || drops.length ? requestAnimationFrame(draw) : 0; if (!raf) { x.setTransform(1, 0, 0, 1, 0, 0); x.clearRect(0, 0, cv.width, cv.height); }
  };
  const run = () => { if (!raf) raf = requestAnimationFrame(draw); };
  hero.addEventListener('pointermove', e => {
    if (e.pointerType === 'touch') return;
    const r = hero.getBoundingClientRect(), a = e.clientX - r.left, b = e.clientY - r.top;
    if (onFlag(a, b, r)) { p = null; return; }
    if (!p) { p = { a, b, nx: 0, ny: 1, w: 5 }; return; }
    const dx = a - p.a, dy = b - p.b, l = Math.hypot(dx, dy); if (l < 5) return;
    if (l > 260) { p = { a, b, nx: 0, ny: 1, w: 5 }; return; }
    /* the brush turns slowly, and presses harder when the hand is calm */
    let nx = -dy / l, ny = dx / l; if (nx * p.nx + ny * p.ny < 0) { nx = -nx; ny = -ny; } nx = p.nx * .6 + nx * .4; ny = p.ny * .6 + ny * .4; const n = Math.hypot(nx, ny) || 1; nx /= n; ny /= n;
    const wd = p.w + (Math.min(30, 12 + l * .35) - p.w) * .25;
    segs.push({ a: p.a, b: p.b, c: a, d: b, nx0: p.nx, ny0: p.ny, nx, ny, w: wd, t: performance.now() / 1000 }); if (segs.length > 90) segs.shift();
    p = { a, b, nx, ny, w: wd }; run();
  }, { passive: true });
  hero.addEventListener('pointerleave', () => { p = null; });
  hero.addEventListener('pointerdown', e => {
    const r = hero.getBoundingClientRect(), a = e.clientX - r.left, b = e.clientY - r.top; if (e.pointerType === 'touch' || e.target.closest('a,button') || onFlag(a, b, r)) return;
    for (let i = 0; i < 34; i++) { const g = R() * 6.283, d = 20 + Math.pow(R(), 1.6) * 150; drops.push({ x: a, y: b, vx: Math.cos(g) * d, vy: Math.sin(g) * d, r: 1.2 + Math.pow(R(), 3) * 9, t: performance.now() / 1000 }); } run();
  });
})();
