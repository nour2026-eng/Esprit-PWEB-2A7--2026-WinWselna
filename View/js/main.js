/* =========================================================
   Win Wselna? — FRONT OFFICE behaviour
   ========================================================= */
(() => {
  const { $, $$, toast, animateIn } = WW;

  /* spinner */
  const hideSpinner = () => { const s = $('#spinner'); if (s) s.classList.add('hide'); };
  setTimeout(hideSpinner, 450);              /* page is ready (scripts run at the end of <body>) */
  window.addEventListener('load', hideSpinner);

  /* navbar shadow + back-to-top */
  const nav = $('.navbar'), top = $('.to-top');
  const onScroll = () => { const y = scrollY; nav && nav.classList.toggle('scrolled', y > 10); top && top.classList.toggle('show', y > 400); };
  addEventListener('scroll', onScroll, { passive: true }); onScroll();
  top && top.addEventListener('click', () => scrollTo({ top: 0, behavior: 'smooth' }));

  /* mobile menu */
  const tog = $('.nav-toggle'), pills = $('.nav-pills');
  tog && tog.addEventListener('click', () => { pills.classList.toggle('open'); tog.setAttribute('aria-expanded', pills.classList.contains('open')); });

  /* reveal on scroll + start progress/counters when visible */
  const io = new IntersectionObserver(es => es.forEach(e => { if (e.isIntersecting) { e.target.classList.add('in'); animateIn(e.target); io.unobserve(e.target); } }), { threshold: .12 });
  $$('.reveal').forEach(el => io.observe(el));
  animateIn($('.hero') || document.createElement('div'));
  $$('.page-head, .float-card').forEach(el => animateIn(el));
  /* progress bars that are not inside a scroll-revealed block (e.g. project pages, project cards): fill them now */
  $$('.progress>i[data-v]').forEach(i => { if (!i.closest('.reveal')) requestAnimationFrame(() => i.style.setProperty('--v', i.dataset.v + '%')); });

  /* 3am Win chat — answered by the server (index.php?action=chat_ask → Groq, with the data of the site).
     The answer arrives as HTML already escaped by PHP (only our own links are added); the user's text is shown with textContent.
     The conversation is kept in sessionStorage so it follows the user from page to page. */
  const fab = $('.chat-fab'), panel = $('.chat-panel');
  if (fab && panel) {
    const body = $('.chat-body', panel), form = $('.chat-form', panel), input = $('input', form), send = $('button', form);
    const KEY = 'ww-chat-' + panel.dataset.user, hello = $('.chat-hello', body);
    let busy = false, log = [];
    /* one conversation per account: the answers of somebody who logged out are never shown to the next person */
    try { Object.keys(sessionStorage).filter(k => k.startsWith('ww-chat') && k !== KEY).forEach(k => sessionStorage.removeItem(k)); } catch (e) { /* private mode */ }
    try { log = JSON.parse(sessionStorage.getItem(KEY) || '[]'); } catch (e) { log = []; }
    const cue = (d, ms, el) => dispatchEvent(new CustomEvent('ww:am3', { detail: { do: d, ms, el } }));          // js/am3.js
    const save = () => { try { sessionStorage.setItem(KEY, JSON.stringify(log.slice(-20))); } catch (e) { /* private mode */ } };
    const rtl = t => /[؀-ۿ]/.test(t);
    const add = (content, who, isHtml = false) => {
      const m = document.createElement('div');
      m.className = 'msg ' + who;
      if (isHtml) m.innerHTML = content; else m.textContent = content;
      if (rtl(m.textContent)) m.dir = 'rtl';
      body.appendChild(m); body.scrollTop = body.scrollHeight;
      return m;
    };
    /* thumbs up / down under an answer (statistics of the administrator) */
    const rate = item => {
      if (!item.id) return;
      const r = document.createElement('div'); r.className = 'chat-rate';
      r.innerHTML = '<button type="button" data-v="1" aria-label="Useful answer" title="Useful answer">👍</button><button type="button" data-v="-1" aria-label="Not useful" title="Not useful">👎</button>';
      const mark = () => $$('button', r).forEach(b => b.setAttribute('aria-pressed', +b.dataset.v === item.r));
      mark();
      r.addEventListener('click', async e => {
        const b = e.target.closest('button'); if (!b) return;
        const old = item.r; item.r = +b.dataset.v; mark(); cue(item.r > 0 ? 'happy' : 'sad', 1800);
        try {
          const res = await fetch(panel.dataset.rateUrl, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ id: item.id, value: item.r, csrf_token: panel.dataset.csrf }) });
          if (!(await res.json()).ok) throw 0;
          save();
        } catch (x) { item.r = old; mark(); }
      });
      body.appendChild(r); body.scrollTop = body.scrollHeight;
    };
    log.forEach(x => { add(x.c, x.w, x.w === 'bot'); if (x.w === 'bot') rate(x); });
    async function ask(q, extra = {}) {
      if (busy || !q) return;
      busy = true; send.disabled = true;
      add(q, 'me'); log.push({ w: 'me', c: q }); save();
      const wait = add('…', 'bot chat-typing'); cue('think', 60000);
      try {
        const res = await fetch(panel.dataset.chatUrl, { method: 'POST', credentials: 'same-origin',
          body: new URLSearchParams({ ...extra, message: q, csrf_token: panel.dataset.csrf }) });
        const data = await res.json();
        wait.remove();
        if (data.reply) { const item = { w: 'bot', c: data.reply, id: data.id }; const said = add(data.reply, 'bot', true); log.push(item); save(); rate(item); cue('talk', Math.min(9000, 900 + said.textContent.length * 32)); }
        else { add(data.error || '3am Win could not answer. Please try again.', 'bot chat-error'); cue('sad', 2500); }
      } catch (e) {
        wait.remove(); add('3am Win cannot be reached right now. Please try again.', 'bot chat-error'); cue('sad', 2500);
      } finally { busy = false; send.disabled = false; input.focus(); }
    }
    /* one short sentence when he appears */
    const say = $('.am3-say');
    if (say) {
      const K = 'ww-say-' + say.dataset.page; let told = false; try { told = !!sessionStorage.getItem(K); } catch (e) { /* private mode */ }
      const hush = () => say.classList.remove('on');
      if (!told) setTimeout(() => { if (panel.classList.contains('open')) return; say.hidden = false; requestAnimationFrame(() => requestAnimationFrame(() => say.classList.add('on'))); cue('talk', 2400); try { sessionStorage.setItem(K, '1'); } catch (e) { /* private mode */ } setTimeout(hush, 7000); }, 3800);
      say.addEventListener('click', () => { hush(); fab.click(); }); fab.addEventListener('click', hush);
    }
    fab.addEventListener('click', () => { panel.classList.toggle('open'); document.body.classList.toggle('chat-open', panel.classList.contains('open')); if (panel.classList.contains('open')) { cue('wave', 1600); input.focus(); body.scrollTop = body.scrollHeight; } });
    $('.chat-close', panel).addEventListener('click', () => { panel.classList.remove('open'); document.body.classList.remove('chat-open'); });
    $('.chat-reset', panel).addEventListener('click', () => {
      log = []; save(); $$('.msg,.chat-rate', body).forEach(m => { if (m !== hello) m.remove(); });
      fetch(panel.dataset.chatUrl, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ reset: 1, csrf_token: panel.dataset.csrf }) }).catch(() => {});
    });
    form.addEventListener('submit', e => { e.preventDefault(); const q = input.value.trim(); input.value = ''; ask(q); });
    $$('.chat-quick button', panel).forEach(b => b.addEventListener('click', () => {
      const q = b.textContent.trim();
      if (b.dataset.chatNear === undefined || !navigator.geolocation) return ask(q);
      // with the position when the person accepts; otherwise from the governorate of the account
      navigator.geolocation.getCurrentPosition(p => ask(q, { lat: p.coords.latitude, lon: p.coords.longitude }), () => ask(q), { timeout: 8000, maximumAge: 300000 });
    }));
  }

  /* Win Transport: buy a ticket → line name + total = fare × quantity */
  let fare = 0;
  const qty = $('#tk-qty'), total = $('#tk-total');
  const updateTotal = () => { const q = Math.min(10, Math.max(1, +qty.value || 1)); total.textContent = (fare * q).toFixed(3) + ' TND'; };
  $$('[data-buy]').forEach(b => b.addEventListener('click', () => {
    fare = +b.dataset.fare; $('#tk-line').textContent = b.dataset.buy;
    const d = $('#ticket-modal [name=travel_date]'); if (d && !d.value) d.value = new Date().toISOString().slice(0, 10);
    updateTotal();
  }));
  qty && qty.addEventListener('input', updateTotal);

  /* event registration toggle */
  $$('[data-register]').forEach(btn => btn.addEventListener('click', () => {
    const card = btn.closest('.event'), cnt = $('[data-taken]', card), cap = +card.dataset.capacity;
    let taken = +cnt.dataset.taken; const on = btn.classList.toggle('registered');
    taken += on ? 1 : -1; cnt.dataset.taken = taken; cnt.textContent = `${taken} / ${cap} places`;
    $('.progress>i', card).style.setProperty('--v', Math.round(taken / cap * 100) + '%');
    btn.innerHTML = on ? WW.icon('check', 'ico ico-sm') + ' Registered' : 'Register';
    btn.classList.toggle('btn-teal', on); btn.classList.toggle('btn-module', !on);
    toast(on ? 'You are registered. See you there!' : 'Registration cancelled');
  }));

  /* job apply: prefill offer title in the modal */
  $$('[data-apply]').forEach(b => b.addEventListener('click', () => { const t = $('#apply-offer'); if (t) t.textContent = b.dataset.apply; }));

  /* follow project */
  $$('[data-follow]').forEach(b => b.addEventListener('click', () => { const on = b.classList.toggle('on'); b.innerHTML = WW.icon(on ? 'check' : 'bell', 'ico ico-sm') + (on ? ' Following' : ' Follow this project'); toast(on ? 'You will be notified of every new milestone' : 'Project unfollowed'); }));

  /* cancel buttons on my lists */
  $$('[data-cancel]').forEach(b => b.addEventListener('click', async () => {
    const what = b.dataset.cancel, row = b.closest('[data-item]');
    if (await WW.ask({ title: 'Cancel this ' + what + '?', message: 'This action cannot be undone.', ok: 'Yes, cancel it', cancel: 'Keep it' })) {
      row.style.opacity = '.4'; b.disabled = true; toast(what[0].toUpperCase() + what.slice(1) + ' cancelled');
    }
  }));

  /* agent space: "Open" buttons switch tab · "Respond" fills the reclamation number in the modal */
  $$('[data-goto]').forEach(b => b.addEventListener('click', () => { const t = $(`.tab[data-tab="${b.dataset.goto}"]`); if (t) { t.click(); t.scrollIntoView({ behavior: 'smooth', block: 'center' }); } }));
  $$('[data-respond]').forEach(b => b.addEventListener('click', () => {
    const m = $('#respond-modal'); if (!m) return;
    $('#respond-ref', m).textContent = '#' + b.dataset.respond; $('[name=reclamation_id]', m).value = b.dataset.respond;
  }));

  /* ---------- Win Event: registration form with guests ----------
     form[data-guest-form][data-free=N]: checkbox [data-guest-toggle], rows [data-guest-row], [data-guest-add], [data-guest-remove]
     Hidden rows are disabled (not sent); a visible row's name is required; "places needed" = 1 + visible guests. */
  $$('form[data-guest-form]').forEach(form => {
    const toggle = $('[data-guest-toggle]', form), list = $('[data-guest-list]', form), rows = $$('[data-guest-row]', form),
          add = $('[data-guest-add]', form), seatsOut = $('[data-seats]', form), warn = $('[data-seats-warning]', form), free = +form.dataset.free;
    const visibleRows = () => toggle.checked ? rows.filter(r => !r.hidden) : [];
    function refresh() {
      list.hidden = !toggle.checked;
      rows.forEach(r => {
        const on = toggle.checked && !r.hidden;
        $$('input', r).forEach(i => { i.disabled = !on; if (i.hasAttribute('data-guest-required')) i.required = on; if (!on) i.closest('.field').classList.remove('invalid'); });
      });
      add.hidden = rows.every(r => !r.hidden);
      const seats = 1 + visibleRows().length;
      seatsOut.textContent = seats;
      if (warn) warn.hidden = !(free > 0 && seats > free);
    }
    toggle.addEventListener('change', () => { if (toggle.checked && !visibleRows().length) rows[0].hidden = false; refresh(); });
    add.addEventListener('click', () => { const next = rows.find(r => r.hidden); if (next) { next.hidden = false; refresh(); $('input', next).focus(); } });
    $$('[data-guest-remove]', form).forEach(b => b.addEventListener('click', () => {
      const row = b.closest('[data-guest-row]'); $$('input', row).forEach(i => { i.value = ''; }); row.hidden = true; refresh();
    }));
    refresh();
  });

  /* newsletter */
  const nl = $('.newsletter'); nl && nl.addEventListener('submit', e => { e.preventDefault(); const i = $('input', nl); if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(i.value)) { toast('Please enter a valid email', 'bad'); return; } i.value = ''; toast('Subscribed to the weekly briefing'); });
})();
