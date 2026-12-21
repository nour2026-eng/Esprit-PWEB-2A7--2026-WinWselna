/* =========================================================
   Win Transport — behaviour of the lines / tickets pages (front office + back office)
   · total preview (fare × passengers) — only a preview: the server computes the real price
   · "Buy a ticket" and "Change my ticket" modals of the website
   · extra input checks of the module (on top of the generic rules of common.js):
       data-max-date="YYYY-MM-DD"  date not after the end of the sale window
       data-differs="field"        value different from another field (arrival ≠ departure)
       data-qr                     QR code format WW-XXXXXXXXXX (0-9, A-F)
   Every form is still validated again by PHP.
   ========================================================= */
(() => {
  const { $, $$, openModal, toast } = WW;
  const isAdmin = document.body.classList.contains('admin');

  /* ---------- module rules ---------- */
  function checkExtra(el) {
    const v = (el.value || '').trim();
    if (!v) return true;                                          // "required" is handled by common.js
    if (el.dataset.maxDate && v > el.dataset.maxDate) return false;
    if (el.dataset.differs) {
      const o = el.form.querySelector(`[name="${el.dataset.differs}"]`);
      if (o && o.value.trim().toLowerCase() === v.toLowerCase()) return false;
    }
    if (el.dataset.qr !== undefined && !/^WW-[0-9A-F]{10}$/.test(v.toUpperCase().replace(/\s+/g, ''))) return false;
    return true;
  }
  const extraFields = form => $$('[data-max-date],[data-differs],[data-qr]', form);

  /* runs BEFORE the generic validation of common.js (capture phase) */
  document.addEventListener('submit', e => {
    const form = e.target;
    if (!form.matches('form[data-validate]')) return;
    let ok = true;
    extraFields(form).forEach(el => {
      if (!checkExtra(el)) { ok = false; el.closest('.field').classList.add('invalid'); }
    });
    if (!ok) {
      e.preventDefault(); e.stopImmediatePropagation();
      WW.validateForm(form);                                      // also show the generic errors
      extraFields(form).forEach(el => { if (!checkExtra(el)) el.closest('.field').classList.add('invalid'); });
      toast('Please check the highlighted fields', 'bad');
    }
  }, true);
  document.addEventListener('change', e => {
    const el = e.target;
    if (el.matches && el.matches('[data-max-date],[data-differs],[data-qr]') && !checkExtra(el)) el.closest('.field').classList.add('invalid');
  });
  /* QR code typed in lower case → upper case */
  document.addEventListener('input', e => { if (e.target.matches && e.target.matches('[data-qr]')) { const p = e.target.selectionStart; e.target.value = e.target.value.toUpperCase(); e.target.setSelectionRange(p, p); } });

  /* ---------- total preview: fare × passengers ---------- */
  function fareOf(form) {
    const sel = $('select[data-fare-source]', form);
    if (sel) { const op = sel.options[sel.selectedIndex]; return op && op.dataset.fare ? +op.dataset.fare : 0; }
    const hid = $('input[type=hidden][data-fare]', form);
    return hid && hid.dataset.fare ? +hid.dataset.fare : 0;
  }
  function updateTotal(form) {
    const fare = fareOf(form), qtyEl = $('[data-qty]', form), out = $('[data-total]', form), lbl = $('[data-fare-label]', form);
    const q = parseInt(qtyEl && qtyEl.value, 10);
    if (out) out.textContent = fare > 0 && q >= 1 && q <= 10 ? (fare * q).toFixed(3) + ' TND' : '—';
    if (lbl && isAdmin) lbl.textContent = fare > 0 ? '(' + fare.toFixed(3) + ' TND × passengers)' : '';
  }
  $$('form[data-ticket-form]').forEach(form => {
    form.addEventListener('input', () => updateTotal(form));
    form.addEventListener('change', () => updateTotal(form));
    updateTotal(form);
  });
  /* back office: the generic CRUD modal of admin.js fills the form, then tells us */
  $$('.modal').forEach(m => m.addEventListener('ww:crud-open', () => { const f = $('form[data-ticket-form]', m); if (f) updateTotal(f); }));

  /* ---------- website: buy / change modals ---------- */
  const clearErrors = form => { $$('.field', form).forEach(f => f.classList.remove('invalid', 'has-error')); $$('.err-srv, .alert', form).forEach(n => n.remove()); };
  const today = () => { const d = new Date(); d.setMinutes(d.getMinutes() - d.getTimezoneOffset()); return d.toISOString().slice(0, 10); };

  /* delegated: also works for the cards loaded later by the live search */
  document.addEventListener('click', e => {
    const buy = e.target.closest('[data-buy-line]');
    if (buy) {
      const m = $('#buy-modal'); if (!m) return;
      const form = $('form', m), hid = form.elements['line_id'];
      clearErrors(form);
      hid.value = buy.dataset.buyLine; hid.dataset.fare = buy.dataset.fare;
      $('[data-line-name]', m).textContent = buy.dataset.name;
      $('[data-fare-label]', m).textContent = (+buy.dataset.fare).toFixed(3) + ' TND per passenger';
      form.elements['travel_date'].value = today(); form.elements['quantity'].value = 1;
      updateTotal(form); openModal('buy-modal');
      return;
    }
    const edit = e.target.closest('[data-edit-ticket]');
    if (edit) {
      const m = $('#edit-ticket-modal'); if (!m) return;
      const form = $('form', m), t = JSON.parse(edit.dataset.editTicket), hid = form.elements['id'];
      clearErrors(form);
      hid.value = t.id; hid.dataset.fare = t.fare;
      $('[data-line-name]', m).textContent = t.name;
      $('[data-fare-label]', m).textContent = (+t.fare).toFixed(3) + ' TND per passenger';
      form.elements['travel_date'].value = t.travel_date; form.elements['quantity'].value = t.quantity;
      updateTotal(form); openModal('edit-ticket-modal');
    }
  });

  /* a form refused by the server re-opens with its values (back office: done by admin.js) */
  if (!isAdmin) $$('.modal[data-reopen="1"]').forEach(m => openModal(m.id));

  /* "Buy a ticket" from the live map: transport&buy=<line id> opens the buy form of that line (client only) */
  const buyParam = new URLSearchParams(location.search).get('buy');
  if (buyParam && /^\d+$/.test(buyParam) && !$('.modal.open')) {
    const btn = document.querySelector(`[data-buy-line="${buyParam}"]`);
    if (btn) btn.click();
  }
})();
