/* =========================================================
   Win Wselna? — Win Projects AI (project page)
   "Summary" / "Full report" + language → POST index.php?action=project_ai (CSRF) → the server asks Groq
   (or reuses the saved text) and returns safe HTML (everything escaped by PHP). No page reload.
   ========================================================= */
(() => {
  const { $, $$, toast } = WW;
  const box = $('[data-ai]');
  if (!box || !$('[data-ai-out]', box)) return;
  const out = $('[data-ai-out]', box), meta = $('[data-ai-meta]', box), pdf = $('[data-ai-pdf]', box),
        lang = $('[data-ai-lang]', box), force = $('[data-ai-force]', box), buttons = $$('[data-ai-kind]', box);
  let busy = false;

  async function ask(kind, btn) {
    if (busy) return;
    busy = true;
    buttons.forEach(b => { b.disabled = true; });
    const label = btn.innerHTML;
    btn.textContent = 'The AI is writing…';
    out.classList.add('is-loading');
    try {
      const body = new FormData();
      body.append('csrf_token', box.dataset.csrf);
      body.append('id', box.dataset.id);
      body.append('kind', kind);
      body.append('lang', lang.value);
      if (force && force.checked) body.append('force', '1');
      const res = await fetch(box.dataset.url, { method: 'POST', body, credentials: 'same-origin' });
      const data = await res.json();
      if (!data.ok) { toast(data.error || 'The AI could not answer.', 'bad'); return; }
      out.innerHTML = data.html;                     // HTML built by PHP from escaped text only
      out.setAttribute('lang', data.lang);
      out.setAttribute('dir', data.dir);             // Arabic: right to left
      meta.textContent = data.meta;
      if (data.pdf) { pdf.href = data.pdf; pdf.hidden = false; } else { pdf.hidden = true; }
      if (force) force.checked = false;
      if (!data.cached) toast(kind === 'report' ? 'AI report ready' : 'AI summary ready');
    } catch (e) {
      toast('The AI could not answer. Please try again.', 'bad');
    } finally {
      busy = false;
      out.classList.remove('is-loading');
      btn.innerHTML = label;
      buttons.forEach(b => { b.disabled = false; });
    }
  }

  buttons.forEach(b => b.addEventListener('click', () => ask(b.dataset.aiKind, b)));
})();
