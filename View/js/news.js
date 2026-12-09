/* =========================================================
   Win News — agent space: "Write a draft" / "Edit" opens the same form (#draft-modal).
   An empty id = new draft, a filled id = update. The SERVER forces the status to DRAFT and checks everything again.
   (External file: inline scripts are blocked by the Content-Security-Policy.)
   ========================================================= */
(() => {
  const { $, $$, openModal } = WW;
  const m = $('#draft-modal'); if (!m) return;
  const form = $('form', m), title = $('[data-draft-title]', m);

  const setMode = editing => {
    $$('[data-draft-edit-only]', m).forEach(n => { n.hidden = !editing; });
    title.textContent = editing ? 'Edit draft #' + form.elements.id.value : 'Write a draft';
  };
  const clear = () => {
    form.reset();
    $$('.field', form).forEach(f => f.classList.remove('invalid', 'has-error'));
    $$('.err-srv, .alert', form).forEach(n => n.remove());
    ['id', 'title', 'content', 'category_id', 'project_id'].forEach(k => { form.elements[k].value = ''; });
  };

  document.addEventListener('click', e => {
    const add = e.target.closest('[data-draft-add]'), edit = e.target.closest('[data-draft-edit]');
    if (!add && !edit) return;
    clear();
    if (edit) {
      const row = JSON.parse(edit.dataset.draftEdit || '{}');
      Object.entries(row).forEach(([k, v]) => { if (form.elements[k]) form.elements[k].value = v ?? ''; });
    }
    setMode(!!edit);
    openModal('draft-modal');
  });

  /* after a server error the form comes back filled by PHP: re-open it */
  if (m.dataset.reopen === '1') { setMode(!!form.elements.id.value); openModal('draft-modal'); }
})();
