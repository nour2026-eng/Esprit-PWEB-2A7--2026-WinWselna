/* =========================================================
   Win Wselna? — Win Projects AI: delay risk ON DEMAND, with animation
   • project page  [data-ai-predict] : button → "analysis" steps → ring gauge + counter + estimated end + "Why?" bars
   • admin table   [data-ai-risk]    : small button → mini analysis → coloured badge counting up to the risk %
   Both call POST index.php?action=project_predict (CSRF) → our Python model (scikit-learn) behind PHP.
   ========================================================= */
(() => {
  const { $, $$, toast } = WW;
  const COLORS = { low: '#13A89E', medium: '#F5B700', high: '#E70013' };
  const wait = ms => new Promise(r => setTimeout(r, ms));
  const easeOut = t => 1 - Math.pow(1 - t, 3);

  async function predict(url, csrf, id, force = false) {
    const body = new FormData();
    body.append('csrf_token', csrf);
    body.append('id', id);
    if (force) body.append('force', '1');                 // "Calculate again": ask the model again, not the stored result
    const res = await fetch(url, { method: 'POST', body, credentials: 'same-origin' });
    return res.json();
  }

  /** counts an element from 0 to `to` (and calls onStep with the current value) */
  function countUp(el, to, ms, onStep) {
    return new Promise(resolve => {
      const t0 = performance.now();
      const tick = now => {
        const p = Math.min(1, (now - t0) / ms), v = Math.round(to * easeOut(p));
        el.textContent = v;
        if (onStep) onStep(v, p);
        p < 1 ? requestAnimationFrame(tick) : resolve();
      };
      requestAnimationFrame(tick);
      setTimeout(() => { el.textContent = to; if (onStep) onStep(to, 1); resolve(); }, ms + 400);   // safety (background tab)
    });
  }

  /* ---------------- project page ---------------- */
  const box = $('[data-ai-predict]');
  if (box) {
    const steps = {}; $$('[data-step]', box).forEach(s => { steps[s.dataset.step] = s; });
    const show = name => Object.entries(steps).forEach(([k, el]) => { el.hidden = k !== name; if (k === name) { el.classList.remove('in'); void el.offsetWidth; el.classList.add('in'); } });
    const ring = $('[data-ring]', box), num = $('[data-num]', box), C = 2 * Math.PI * 58;
    ring.style.strokeDasharray = C;
    let busy = false;

    async function run(force) {
      if (busy) return;
      busy = true;
      // 2. "analysis": the steps tick one after another while the model answers (at least ~2 s, for the show)
      $('[data-ms]', box).textContent = box.dataset.milestones || '0';
      const items = $$('.aip-steps li', box);
      items.forEach(li => li.classList.remove('ok', 'on'));
      show('scan');
      const answer = predict(box.dataset.url, box.dataset.csrf, box.dataset.aiPredict, force).catch(() => ({ ok: false }));
      for (const li of items) { li.classList.add('on'); await wait(650); li.classList.add('ok'); }
      const data = await answer;
      busy = false;

      if (!data.ok) { $('[data-msg]', box).textContent = data.error || 'The AI could not answer. Please try again.'; show('msg'); return; }
      if (data.state !== 'risk') { $('[data-msg]', box).textContent = data.message; show('msg'); box.dataset.state = data.state; return; }

      // 3. result: ring + counter + colour, then the verdict, the end date and the reasons one by one
      const color = COLORS[data.level] || COLORS.low;
      box.style.setProperty('--r', color);
      $('[data-label]', box).textContent = ''; $('[data-end]', box).innerHTML = ''; $('[data-model]', box).textContent = '';
      const list = $('[data-factors]', box); list.innerHTML = ''; $('[data-why-title]', box).hidden = true;
      ring.style.transition = 'none'; ring.style.strokeDashoffset = C; num.textContent = '0';
      show('result');
      void ring.getBoundingClientRect();
      ring.style.transition = '';
      await countUp(num, data.risk, 1600, v => { ring.style.strokeDashoffset = C * (1 - v / 100); });
      $('.aip-ring', box).classList.add('pop');

      const label = $('[data-label]', box);
      label.textContent = data.label; label.classList.add('fade-in');
      const end = $('[data-end]', box);
      const b = document.createElement('b');
      if (data.delay_days > 0) {
        end.append('Estimated completion: '); b.textContent = data.estimated_end; end.append(b, ' ');
        const badge = document.createElement('span'); badge.className = 'badge b-bad'; badge.textContent = '+' + data.delay_days + ' days vs. plan'; end.append(badge);
      } else {
        end.append('Expected on time: '); b.textContent = data.planned_end; end.append(b, ' ');
        const badge = document.createElement('span'); badge.className = 'badge b-ok'; badge.textContent = 'on schedule'; end.append(badge);
      }
      end.classList.add('fade-in');
      await wait(350);
      if (data.factors.length) {
        $('[data-why-title]', box).hidden = false;
        for (const f of data.factors) {
          const li = document.createElement('li'), s = document.createElement('span'), i = document.createElement('i'), p = document.createElement('b');
          s.textContent = f.label; p.textContent = '+' + f.points + ' pts';
          li.append(s, i, p); li.classList.add('fade-in'); list.append(li);
          await wait(60); i.style.width = Math.max(6, Math.min(100, f.points * 2)) + '%';
          await wait(280);
        }
      }
      $('[data-model]', box).textContent = [data.computed, data.model].filter(Boolean).join(' · ');
    }
    // first button = the stored result (always up to date in the background) · "Calculate again" / "Try again" = new calculation
    $$('[data-ai-go]', box).forEach(btn => btn.addEventListener('click', () => run(!btn.closest('[data-step="idle"]'))));
  }

  /* ---------------- admin projects table (rows can be reloaded by the live search: delegated click) ---------------- */
  document.addEventListener('click', async e => {
    const btn = e.target.closest('[data-ai-risk]');
    if (!btn || btn.classList.contains('busy')) return;
    const panel = btn.closest('[data-ai-url]');
    btn.classList.add('busy'); btn.disabled = true;
    btn.innerHTML = '<span class="ai-dots"><i></i><i></i><i></i></span>Analysing';
    const [data] = await Promise.all([predict(panel.dataset.aiUrl, panel.dataset.aiCsrf, btn.dataset.aiRisk).catch(() => ({ ok: false })), wait(1100)]);
    btn.classList.remove('busy'); btn.disabled = false;
    if (!data.ok || data.state === 'offline') {
      btn.innerHTML = 'AI risk'; toast((data && (data.message || data.error)) || 'The AI could not answer.', 'bad'); return;
    }
    if (data.state !== 'risk') { btn.textContent = data.state === 'done' ? 'Finished · 0%' : 'No dates'; btn.className = 'ai-chip ai-low ai-done'; btn.title = data.message; return; }
    btn.className = 'ai-chip ai-' + data.level + ' ai-done';
    btn.title = data.label + (data.delay_days > 0 ? ' · about +' + data.delay_days + ' days (end ≈ ' + data.estimated_end + ')' : ' · on schedule') + ' — click to recalculate';
    btn.textContent = 'AI risk ';
    const n = document.createElement('b'); btn.append(n, '%');
    await countUp(n, data.risk, 900);
  });
})();
