/* =========================================================
   Win Wselna? — Win Safe (reclamations → responses)
   Only fills forms and opens modals: every action is a real POST form validated again by PHP.
   Event delegation (document listeners) so the buttons still work after a live search refresh.
   ========================================================= */
(() => {
  const { $, $$, openModal } = WW;

  /* remove the server error marks of a form opened again for another row */
  const clean = form => {
    $$('.field', form).forEach(f => f.classList.remove('invalid', 'has-error'));
    $$('.err-srv, .alert', form).forEach(n => n.remove());
  };

  /* ---------- back office: fields only needed on create (citizen, reclamation, status of a new response) ---------- */
  $$('.modal').forEach(m => m.addEventListener('ww:crud-open', e => {
    $$('[data-create-only] select', m).forEach(s => { s.required = !e.detail.editing; });
  }));

  /* ---------- website (client): edit one of my reclamations ---------- */
  document.addEventListener('click', e => {
    const b = e.target.closest('[data-safe-edit]'); if (!b) return;
    const m = $('#reclam-edit-modal'); if (!m) return;
    const form = $('form', m), row = JSON.parse(b.dataset.safeEdit || '{}');
    clean(form); form.reset();
    ['id', 'type', 'location', 'description', 'project_id'].forEach(k => { if (form.elements[k]) form.elements[k].value = row[k] ?? ''; });
    $('[data-safe-ref]', m).textContent = '#' + row.id;
    $('[data-safe-has-photo]', m).hidden = !row.has_photo;
    openModal(m.id);
  });

  /* ---------- agent space: answer a reclamation (Respond) ---------- */
  document.addEventListener('click', e => {
    const b = e.target.closest('[data-respond]'); if (!b) return;
    const m = $('#respond-modal'); if (!m) return;
    const form = $('form', m);
    if (form.elements['reclamation_id'].value !== b.dataset.respond) { clean(form); form.elements['message'].value = ''; }
    $('#respond-ref', m).textContent = '#' + b.dataset.respond;
    form.elements['reclamation_id'].value = b.dataset.respond;
  });

  /* ---------- agent space: edit my response ---------- */
  document.addEventListener('click', e => {
    const b = e.target.closest('[data-safe-response]'); if (!b) return;
    const m = $('#response-edit-modal'); if (!m) return;
    const form = $('form', m), row = JSON.parse(b.dataset.safeResponse || '{}');
    clean(form);
    form.elements['id'].value = row.id; form.elements['message'].value = row.message || '';
    $('[data-safe-resp-ref]', m).textContent = '#' + row.id + ' (reclamation #' + row.reclamation + ')';
    openModal(m.id);
  });

  /* ---------- website / agent space: a form refused by PHP opens again with its values and errors ---------- */
  if (!document.body.classList.contains('admin')) {
    $$('.modal[data-reopen="1"]').forEach(m => openModal(m.id));
  }

  /* progress bars of "My reclamations" (Sent → In progress → Done) — not inside a .reveal block */
  $$('[data-live-results] .progress>i[data-v]').forEach(i => requestAnimationFrame(() => i.style.setProperty('--v', i.dataset.v + '%')));

  /* a server error on the submit form: bring it into view */
  const err = $('form .err-srv, form .alert-error');
  if (err && !err.closest('.modal')) err.scrollIntoView({ block: 'center' });
})();
