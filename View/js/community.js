/* =========================================================
   Win News — headlines (refresh, "show more") and community (reactions, comments, photo preview).
   Every answer of the server is checked again there: role, owner, CSRF token, bad words.
   ========================================================= */
(() => {
  const { $, $$, toast, ask } = WW;

  /* ---------- headlines ---------- */
  $$('[data-news-img]').forEach(img => {                       // a picture that no longer exists: the initial of the newspaper stays
    const gone = () => img.remove();
    if (img.complete && !img.naturalWidth && img.loading !== 'lazy') gone(); else img.addEventListener('error', gone);
  });
  document.addEventListener('click', e => {
    const b = e.target.closest('[data-hl-show]'); if (!b) return;
    $$('[data-hl-extra]', document.getElementById(b.dataset.hlShow)).forEach(n => { n.hidden = false; });
    b.remove();
  });
  const state = $('[data-feed-state]');
  if (state && state.dataset.stale === '1') {                  // the feeds are older than 15 minutes: read them now, offer the new ones
    fetch(state.dataset.url, { credentials: 'same-origin' }).then(r => r.json()).then(j => {
      if (!j.new) return;
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'btn btn-light btn-sm'; b.textContent = 'Show the new headlines (' + j.new + ')';
      b.addEventListener('click', () => location.reload());
      state.replaceWith(b);
    }).catch(() => {});
  }

  /* ---------- write a post ---------- */
  const area = $('[data-cm-count]');
  if (area) {
    const left = document.getElementById(area.dataset.cmCount), show = () => { left.textContent = area.value.length + ' / ' + area.maxLength; };
    area.addEventListener('input', show); show();
  }
  const photo = $('[data-cm-photo]'), preview = $('[data-cm-preview]');
  if (photo) {
    const clear = () => { photo.value = ''; preview.hidden = true; };
    photo.addEventListener('change', () => {
      const f = photo.files[0]; if (!f) return clear();
      if (!/^image\/(jpeg|png|webp)$/.test(f.type)) { toast('Only JPG, PNG or WEBP photos are accepted.', 'bad'); return clear(); }
      if (f.size > 2 * 1024 * 1024) { toast('The photo must be smaller than 2 MB.', 'bad'); return clear(); }
      const r = new FileReader();
      r.onload = () => { $('img', preview).src = r.result; preview.hidden = false; };
      r.readAsDataURL(f);
    });
    $('[data-cm-nophoto]').addEventListener('click', clear);
  }

  /* ---------- the feed ---------- */
  const root = $('[data-community]'); if (!root) return;
  const D = root.dataset, refresh = el => window.WWLang && window.WWLang.refresh(el);
  async function post(url, data) {
    let r, j = null;
    try { r = await fetch(url, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ csrf_token: D.csrf, ...data }) }); j = await r.json(); }
    catch (e) { return { error: 'The server cannot be reached. Please try again.' }; }
    if (j.login) { location.href = j.login; return { error: '' }; }
    return j;
  }
  const needLogin = () => { if (!D.login) return false; toast('Please log in to react and comment.', 'bad'); setTimeout(() => { location.href = D.login; }, 900); return true; };
  const thread = (card, j) => {
    const box = $('[data-cm-thread]', card);
    box.innerHTML = j.html;                                    // written by our PHP, everything typed by people is escaped there
    $('[data-cm-n]', card).textContent = j.count;
    $('[data-cm-all]', card).hidden = true;
    refresh(card);
  };
  const unreply = form => { delete form.dataset.parent; $('[data-cm-replying]', form).hidden = true; };

  root.addEventListener('click', async e => {
    const card = e.target.closest('[data-cm-post]'), id = card && card.dataset.cmPost;
    const hit = s => e.target.closest(s);
    let b;
    if ((b = hit('[data-cm-react]'))) {
      if (needLogin() || b.dataset.busy) return;
      b.dataset.busy = 1;
      const j = await post(D.reactUrl, { id, type: b.dataset.cmReact });
      delete b.dataset.busy;
      if (j.error) return toast(j.error, 'bad');
      if (!j.ok) return;
      $$('[data-cm-react]', card).forEach(x => x.setAttribute('aria-pressed', String(x.dataset.cmReact === j.mine)));
      if (j.mine) { b.classList.remove('pop'); void b.offsetWidth; b.classList.add('pop'); }
      const total = $('[data-cm-total]', card); total.textContent = j.total; total.hidden = !j.total;
    } else if ((b = hit('[data-cm-focus]'))) {
      const f = $('[data-cm-form] textarea', card), all = $('[data-cm-all]', card);
      if (all && !all.hidden) all.click();
      if (f) f.focus(); else needLogin();
    } else if ((b = hit('[data-cm-all]'))) {
      b.disabled = true;
      try { const j = await (await fetch(D.commentsUrl + '&id=' + id, { credentials: 'same-origin' })).json(); if (j.ok) thread(card, j); }
      catch (err) { toast('The comments could not be loaded.', 'bad'); }
      b.disabled = false;
    } else if ((b = hit('[data-cm-reply]'))) {
      const form = $('[data-cm-form]', card); form.dataset.parent = b.dataset.cmReply;
      $('[data-name]', form).textContent = b.dataset.name; $('[data-cm-replying]', form).hidden = false;
      $('textarea', form).focus();
    } else if ((b = hit('[data-cm-unreply]'))) {
      unreply(b.closest('form'));
    } else if ((b = hit('[data-cm-del]'))) {
      if (!await ask({ title: 'Delete this comment?', message: 'Its replies will be deleted too.', ok: 'Yes, delete' })) return;
      const j = await post(D.deleteUrl, { id: b.dataset.cmDel });
      if (j.error) return toast(j.error, 'bad');
      if (j.ok) thread(card, j);
    } else if ((b = hit('[data-cm-share]'))) {
      const url = b.dataset.cmShare;
      if (navigator.share && matchMedia('(pointer:coarse)').matches) { navigator.share({ url }).catch(() => {}); return; }
      try { await navigator.clipboard.writeText(url); toast('Link copied'); } catch (err) { prompt('Link', url); }
    } else if ((b = hit('[data-cm-next]'))) {
      e.preventDefault();
      b.classList.add('is-loading');
      try {
        const doc = new DOMParser().parseFromString(await (await fetch(b.href, { credentials: 'same-origin' })).text(), 'text/html');
        const feed = $('[data-cm-feed]', root);
        $$('[data-cm-post]', doc).forEach(n => { if (!document.getElementById(n.id)) feed.append(document.adoptNode(n)); });
        const next = $('[data-cm-next]', doc);
        if (next) { b.href = next.getAttribute('href'); b.classList.remove('is-loading'); } else b.remove();
        refresh(feed);
      } catch (err) { location.href = b.href; }
    }
  });

  root.addEventListener('submit', async e => {
    const form = e.target.closest('[data-cm-form]'); if (!form) return;
    e.preventDefault();
    const card = form.closest('[data-cm-post]'), box = $('textarea', form), err = $('[data-cm-err]', form), content = box.value.trim();
    if (!content) return box.focus();
    form.classList.add('is-busy'); err.hidden = true;
    const j = await post(D.commentUrl, { id: card.dataset.cmPost, content, parent: form.dataset.parent || '' });
    form.classList.remove('is-busy');
    if (!j.ok) {
      err.textContent = j.error || 'Please try again.'; err.hidden = false;
      form.classList.remove('shake'); void form.offsetWidth; form.classList.add('shake');
      return box.focus();
    }
    box.value = ''; form.classList.remove('shake'); unreply(form); thread(card, j);
    if (j.pending) toast('Your comment will appear after a quick check by our team.');
  });
  /* Enter sends, Shift + Enter = new line */
  root.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && e.target.matches('[data-cm-form] textarea')) { e.preventDefault(); e.target.form.requestSubmit(); } });
})();
