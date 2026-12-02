/* =========================================================
   Win Wselna? — Win Jobs behaviour (only loaded on the Win Jobs pages)
   CV check (PDF, 2 MB) · character counter · job offer form (add / edit) · re-open a failed form · filters
   Every rule is checked again by PHP: this file only helps the user before sending.
   ========================================================= */
(() => {
  const { $, $$, toast, openModal } = WW;
  const CV_MAX = 2 * 1024 * 1024;
  const CV_MSG = 'Your CV must be a PDF of 2 MB maximum.';

  /* ---------- CV: .pdf extension + 2 MB + real content starting with "%PDF-" ---------- */
  const rejectCv = inp => {
    inp.value = '';
    const f = inp.closest('.field'), name = f && $('.dz-name', f);
    if (name) name.textContent = '';
    if (f) f.classList.add('invalid');
    toast(CV_MSG, 'bad');
  };
  $$('input[type=file][data-pdf]').forEach(inp => inp.addEventListener('change', () => {
    const file = inp.files[0];
    if (!file) return;
    if (!/\.pdf$/i.test(file.name) || file.size > CV_MAX || file.size === 0) { rejectCv(inp); return; }
    const r = new FileReader();
    r.onload = () => {
      const head = new Uint8Array(r.result);
      if (String.fromCharCode(...head) !== '%PDF-') rejectCv(inp);
      else { const f = inp.closest('.field'); if (f) f.classList.remove('invalid', 'has-error'); }
    };
    r.readAsArrayBuffer(file.slice(0, 5));
  }));

  /* ---------- character counter under textarea[data-counter][maxlength] ---------- */
  $$('textarea[data-counter]').forEach(ta => {
    const c = document.createElement('small');
    c.className = 'muted';
    c.style.alignSelf = 'flex-end';
    ta.insertAdjacentElement('afterend', c);
    const min = +(ta.dataset.min || 0), max = +(ta.getAttribute('maxlength') || ta.dataset.max || 0);
    const upd = () => { const n = ta.value.trim().length; c.textContent = `${n} / ${max} characters` + (min && n < min ? ` (at least ${min})` : ''); };
    ta.addEventListener('input', upd); ta.form && ta.form.addEventListener('reset', () => setTimeout(upd));
    ta._wwCounter = upd; upd();
  });

  /* ---------- a form refused by the server re-opens with its values and messages ---------- */
  $$('.modal[data-reopen="1"]').forEach(m => openModal(m.id));

  /* ---------- website list: a changed filter / sort reloads the results (server-side GET) ---------- */
  const jf = $('form[data-jobs-filter]');
  if (jf) jf.addEventListener('change', e => { if (e.target.matches('select')) jf.submit(); });

  /* ---------- back office: one form for create (empty id) and update (id filled) ---------- */
  const om = $('#offer-modal');
  if (om) {
    const form = $('#offer-form', om), title = $('#offer-modal-title'), deadline = form.elements['deadline'], positions = form.elements['positions'];
    const clearErrors = () => { $$('.field', form).forEach(f => f.classList.remove('invalid', 'has-error')); $$('.err-srv, .alert-error', form).forEach(n => { if (!n.closest('[data-keep]')) n.remove(); }); };
    const refresh = () => { const d = form.elements['description']; if (d._wwCounter) d._wwCounter(); };
    const today = () => { const d = new Date(); d.setMinutes(d.getMinutes() - d.getTimezoneOffset()); return d.toISOString().slice(0, 10); };

    $$('[data-offer-add]').forEach(b => b.addEventListener('click', () => {
      form.reset(); clearErrors();
      form.elements['id'].value = '';
      $$('input:not([type=hidden]), select, textarea', form).forEach(el => { el.value = ''; });
      deadline.setAttribute('data-future', ''); positions.min = 1;
      title.textContent = 'Add job offer'; refresh(); openModal('offer-modal');
    }));
    /* delegated: also works for rows loaded later by the live search */
    document.addEventListener('click', e => {
      const b = e.target.closest('.act.edit[data-offer]'); if (!b) return;
      const o = JSON.parse(b.dataset.offer); form.reset(); clearErrors();
      form.elements['id'].value = o.id; form.elements['title'].value = o.title; form.elements['project_id'].value = o.project_id;
      form.elements['contract_type'].value = o.contract_type; positions.value = o.positions;
      form.elements['salary'].value = o.salary ?? ''; deadline.value = o.deadline; form.elements['description'].value = o.description || '';
      positions.min = Math.max(1, o.accepted || 0);                       // cannot go below the accepted applications
      /* an offer already past its deadline may keep its date (PHP refuses any other date in the past) */
      if (o.deadline < today()) deadline.removeAttribute('data-future'); else deadline.setAttribute('data-future', '');
      title.textContent = 'Edit job offer #' + o.id; refresh(); openModal('offer-modal');
    });
  }
})();
