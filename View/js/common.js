/* =========================================================
   Win Wselna? — shared behaviour (front + back office)
   modals · toasts · tabs · input validation · filters · file inputs
   ========================================================= */
const WW = (() => {
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  /* asset paths are resolved by the <base href="…/View/"> tag of every page */
  /* illustrated objects (img/ico); the signs that take the colour of the text stay in the sprite — same rule as ico() in PHP */
  const icon = (id, cls = 'ico') => { id = id.replace(/^i-/, ''); return /^(arrow|chevron|close|menu|up)$/.test(id) ? `<svg class="${cls}"><use href="img/icons.svg#i-${id}"/></svg>` : `<img class="${cls}" src="img/ico/${id}.svg" alt="">`; };

  /* ---------- toast ---------- */
  function toast(msg, type = 'ok') {
    let box = $('.toasts');
    if (!box) { box = document.createElement('div'); box.className = 'toasts'; document.body.appendChild(box); }
    const t = document.createElement('div');
    t.className = 'toast ' + (type === 'bad' ? 'bad' : '');
    t.innerHTML = icon(type === 'bad' ? 'close' : 'check') + '<span></span>';
    t.querySelector('span').textContent = msg;
    box.appendChild(t);
    setTimeout(() => { t.style.opacity = '0'; t.style.transition = 'opacity .4s'; }, 2600);
    setTimeout(() => t.remove(), 3100);
  }

  /* ---------- modal ---------- */
  function openModal(id) { const m = document.getElementById(id); if (!m) return; m.classList.add('open'); document.body.style.overflow = 'hidden'; const f = m.querySelector('input,select,textarea'); if (f) setTimeout(() => f.focus(), 120); }
  function closeModal(m) { if (typeof m === 'string') m = document.getElementById(m); if (!m) return; m.classList.remove('open'); document.body.style.overflow = ''; }
  document.addEventListener('click', e => {
    const o = e.target.closest('[data-open]'); if (o) { e.preventDefault(); openModal(o.dataset.open); }
    const c = e.target.closest('[data-close]'); if (c) { e.preventDefault(); closeModal(c.closest('.modal')); }
    if (e.target.classList.contains('modal-backdrop')) closeModal(e.target.closest('.modal'));
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') $$('.modal.open').forEach(closeModal); });

  /* ---------- tabs: <div data-tabs> .tab[data-tab=x] + .tab-panel#x ---------- */
  $$('[data-tabs]').forEach(group => {
    const tabs = $$('.tab', group);
    tabs.forEach(t => t.addEventListener('click', () => {
      tabs.forEach(x => x.classList.toggle('active', x === t));
      $$('.tab-panel', group.closest('[data-tabs-scope]') || document).forEach(p => p.classList.toggle('active', p.id === t.dataset.tab));
    }));
  });
  /* open a tab from the URL hash, e.g. account.php#t-req */
  if (location.hash) { const t = document.querySelector(`.tab[data-tab="${location.hash.slice(1)}"]`); if (t) t.click(); }

  /* ---------- input validation (contrôle de saisie) ----------
     <form data-validate> fields: required, type=email, data-min, data-max, data-pattern, data-match, data-msg */
  const rules = {
    required: v => v.trim() !== '',
    email: v => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v),
    phone: v => /^(\+216)?\s?[2-9]\d{7}$/.test(v.replace(/\s/g, '')),
  };
  function validateField(el) {
    const f = el.closest('.field'); if (!f) return true;
    const v = el.type === 'file' ? (el.files.length ? 'x' : '') : (el.type === 'checkbox' ? (el.checked ? 'x' : '') : el.value);
    let ok = true;
    if (el.required && !rules.required(v)) ok = false;
    else if (v && el.type === 'email' && !rules.email(v)) ok = false;
    else if (v && el.dataset.type === 'phone' && !rules.phone(v)) ok = false;
    else if (v && el.dataset.digits !== undefined && !/^\d+$/.test(v.trim())) ok = false;
    else if (v && el.dataset.strong !== undefined && !(/[A-Za-z]/.test(v) && /\d/.test(v) && v.length >= 8)) ok = false;
    else if (v && el.dataset.name !== undefined && !/^[\p{L}][\p{L}' -]{2,99}$/u.test(v.trim())) ok = false;
    else if (v && el.dataset.min && v.trim().length < +el.dataset.min) ok = false;
    else if (v && el.dataset.max && v.trim().length > +el.dataset.max) ok = false;
    else if (v && el.type === 'number' && ((el.min !== '' && +v < +el.min) || (el.max !== '' && +v > +el.max))) ok = false;
    else if (v && el.type === 'date' && el.dataset.future !== undefined && new Date(v) < new Date(new Date().toDateString())) ok = false;
    /* date + time in the future, at least data-future-hours from now (Win Event) — unchanged value of an edited row is accepted */
    else if (v && el.type === 'datetime-local' && el.dataset.future !== undefined && v !== el.dataset.initial
             && (isNaN(new Date(v)) || new Date(v).getTime() < Date.now() + (+el.dataset.futureHours || 0) * 3600e3)) ok = false;
    else if (el.dataset.match) { const o = el.form.querySelector(`[name="${el.dataset.match}"]`); if (o && o.value !== v) ok = false; }
    /* data-after="otherDate": this date must be on or after the other date field (when both are filled) */
    else if (v && el.dataset.after) { const o = el.form.querySelector(`[name="${el.dataset.after}"]`); if (o && o.value && v < o.value) ok = false; }
    /* file: data-max-mb="2" + accept="image/jpeg,image/png" → size and type of the chosen file */
    else if (el.type === 'file' && el.files.length) {
      const file = el.files[0], types = (el.accept || '').split(',').map(t => t.trim()).filter(Boolean);
      if (el.dataset.maxMb && file.size > +el.dataset.maxMb * 1024 * 1024) ok = false;
      else if (types.length && !types.includes(file.type)) ok = false;
    }
    f.classList.toggle('invalid', !ok);
    return ok;
  }
  function validateForm(form) {
    let ok = true;
    $$('input,select,textarea', form).forEach(el => { if (!validateField(el)) ok = false; });
    if (!ok) { const first = $('.field.invalid input,.field.invalid select,.field.invalid textarea', form); if (first) first.focus(); }
    return ok;
  }
  document.addEventListener('input', e => { if (e.target.closest('form[data-validate]') && e.target.closest('.field.invalid')) validateField(e.target); });
  document.addEventListener('change', e => { if (e.target.closest('form[data-validate]')) validateField(e.target); });
  document.addEventListener('submit', e => {
    const form = e.target; if (!form.matches('form[data-validate]')) return;
    e.preventDefault();
    if (!validateForm(form)) { toast('Please check the highlighted fields', 'bad'); return; }
    /* forms connected to the database: send to PHP (which validates again on the server) */
    if (form.dataset.server !== undefined) { const b = form.querySelector('[type=submit]'); if (b) b.disabled = true; form.submit(); return; }
    /* forms of modules not connected yet: say it honestly, no fake success */
    if (form.dataset.pending !== undefined) { toast('This module is not connected to the database yet.', 'bad'); return; }
    form.dispatchEvent(new CustomEvent('ww:valid', { bubbles: true }));
    if (form.dataset.success) { toast(form.dataset.success); if (!form.dataset.keep) form.reset(); $$('.dropzone .dz-name', form).forEach(n => n.textContent = ''); const m = form.closest('.modal'); if (m) closeModal(m); }
    if (form.dataset.redirect) setTimeout(() => location.href = form.dataset.redirect, 700);
  });

  /* ---------- buttons that only show a message (replaces inline onclick, blocked by the CSP) ---------- */
  document.addEventListener('click', e => { const t = e.target.closest('[data-toast]'); if (t) toast(t.dataset.toast, t.dataset.toastType || 'ok'); });

  /* ---------- confirmation dialog in the site design (never the browser's native confirm()) ----------
     WW.ask({ title, message, ok, cancel, danger }) → Promise<boolean> */
  function ask(opts = {}) {
    const o = Object.assign({ title: 'Are you sure?', message: '', ok: 'Confirm', cancel: 'Cancel', danger: true }, opts);
    return new Promise(resolve => {
      const m = document.createElement('div');
      m.className = 'modal ww-ask'; m.setAttribute('role', 'alertdialog'); m.setAttribute('aria-modal', 'true');
      m.innerHTML = `<div class="modal-backdrop"></div>
        <div class="modal-box ask-box">
          <div class="ask-ico ${o.danger ? 'danger' : ''}">${icon(o.danger ? 'trash' : 'check', 'ico ico-lg')}</div>
          <h3></h3><p class="muted"></p>
          <div class="ask-actions"><button type="button" class="btn btn-ghost" data-ask="no"></button><button type="button" class="btn ${o.danger ? 'btn-primary' : 'btn-teal'}" data-ask="yes"></button></div>
        </div>`;
      $('h3', m).textContent = o.title; $('p', m).textContent = o.message;            // textContent: no HTML injection
      $('[data-ask=no]', m).textContent = o.cancel; $('[data-ask=yes]', m).textContent = o.ok;
      document.body.appendChild(m);
      const prevFocus = document.activeElement;
      const close = val => { m.classList.remove('open'); document.removeEventListener('keydown', onKey, true); setTimeout(() => m.remove(), 250); if (prevFocus && prevFocus.focus) prevFocus.focus(); resolve(val); };
      const onKey = e => { if (e.key === 'Escape') { e.stopPropagation(); close(false); } };
      m.addEventListener('click', e => { if (e.target.matches('.modal-backdrop') || e.target.closest('[data-ask=no]')) close(false); else if (e.target.closest('[data-ask=yes]')) close(true); });
      document.addEventListener('keydown', onKey, true);
      void m.offsetWidth;                         // force a reflow so the opening transition plays
      m.classList.add('open'); $('[data-ask=no]', m).focus();
    });
  }

  /* <form data-confirm="message" [data-confirm-title] [data-confirm-ok]>: valid fields first, then our dialog, then submit */
  document.addEventListener('submit', e => {
    const f = e.target;
    if (!f.dataset.confirm || f._confirmed) { if (f) f._confirmed = false; return; }
    if (f.matches('form[data-validate]') && !validateForm(f)) return;                // let the validation handler show the errors
    e.preventDefault(); e.stopImmediatePropagation();
    ask({ title: f.dataset.confirmTitle || 'Please confirm', message: f.dataset.confirm, ok: f.dataset.confirmOk || 'Yes, continue', danger: f.dataset.confirmSafe === undefined })
      .then(yes => { if (yes) { f._confirmed = true; f.requestSubmit ? f.requestSubmit() : f.submit(); } });
  }, true);

  /* <select data-autosend>: sends its GET form when it changes */
  document.addEventListener('change', e => { if (e.target.matches('select[data-autosend]')) e.target.form.submit(); });

  /* ---------- live search / filters / sort: <form data-live [data-live-target="#results"]> ----------
     No "Apply" button and no page reload: the same URL is fetched in the background; PHP filters and sorts
     (prepared statements, sort whitelist) and only the results, the counter [data-live-count], the PDF link
     [data-export] and the address bar are updated. Default target: the <tbody> of the surrounding [data-table]. */
  $$('form[data-live]').forEach(lf => {
    const panel = lf.closest('[data-table]'), sel = lf.dataset.liveTarget || null;
    const target = sel ? $(sel) : (panel && $('tbody', panel)); if (!target) return;
    const exp = $('[data-export]'), reset = $('[data-reset]', lf), count = $('[data-live-count]', lf), apply = $('[type=submit]', lf);
    if (apply) apply.hidden = true;                                   // the results follow the fields directly
    const defaults = {}; $$('select', lf).forEach(s => { defaults[s.name] = s.dataset.default ?? ''; });
    let timer = null, ctrl = null;
    const query = () => {
      const p = new URLSearchParams();
      for (const [k, v] of new FormData(lf)) if (v !== '' && v !== defaults[k]) p.set(k, v);
      return p;
    };
    async function load() {
      const p = query(), url = lf.getAttribute('action') + '?' + p.toString();
      if (ctrl) ctrl.abort();                                         // only the latest search counts
      ctrl = new AbortController();
      (panel || target).classList.add('is-loading');
      try {
        const res = await fetch(url, { signal: ctrl.signal, credentials: 'same-origin' });
        if (!res.url.includes('action=' + (lf.elements['action'] ? lf.elements['action'].value : ''))) { location.href = res.url; return; }   // session expired → login
        const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
        const nt = sel ? $(sel, doc) : $('[data-table] tbody', doc);
        if (!nt) { location.href = url; return; }
        target.innerHTML = nt.innerHTML;
        const ne = $('[data-export]', doc), nc = $('[data-live-count]', doc);
        if (exp && ne) exp.setAttribute('href', ne.getAttribute('href'));
        if (count && nc) count.textContent = nc.textContent;
        if (reset) reset.hidden = [...p.keys()].length <= 1;            // only "action" left = nothing to reset
        history.replaceState(null, '', url);                         // the URL can still be shared / reloaded
        if (panel) panel.dispatchEvent(new Event('ww:rows'));        // table pagination back to page 1
        animateIn(target);                                           // progress bars of the new results
      } catch (e) {
        if (e.name !== 'AbortError') toast('The list could not be refreshed. Please try again.', 'bad');
      } finally {
        (panel || target).classList.remove('is-loading');
      }
    }
    lf.addEventListener('input', e => { if (e.target.matches('[type=search]')) { clearTimeout(timer); timer = setTimeout(load, 300); } });
    lf.addEventListener('change', e => { if (e.target.matches('select')) load(); });
    lf.addEventListener('submit', e => { e.preventDefault(); clearTimeout(timer); load(); });   // Enter in the search box
    if (reset) reset.addEventListener('click', e => {
      e.preventDefault();
      $$('input[type=search], select', lf).forEach(el => { el.value = el.tagName === 'SELECT' ? (defaults[el.name] ?? '') : ''; });
      load();
    });
  });

  /* ---------- profile photo: preview before saving (data: URL, allowed by the CSP) ---------- */
  $$('[data-photo-input]').forEach(inp => inp.addEventListener('change', () => {
    const block = inp.closest('.photo-block'), file = inp.files[0], save = $('[data-photo-save]', block), img = $('.photo-new', block);
    if (!file) return;
    if (!/^image\/(jpeg|png|webp)$/.test(file.type)) { toast('Only JPG, PNG or WEBP photos are accepted.', 'bad'); inp.value = ''; return; }
    if (file.size > 2 * 1024 * 1024) { toast('The photo must be smaller than 2 MB.', 'bad'); inp.value = ''; return; }
    const r = new FileReader();
    r.onload = () => { img.src = r.result; img.hidden = false; };
    r.readAsDataURL(file);
    $('[data-photo-label]', block).textContent = file.name.length > 22 ? file.name.slice(0, 20) + '…' : file.name;
    save.disabled = false;
  }));

  /* ---------- dropzones ---------- */
  $$('.dropzone').forEach(dz => {
    const inp = $('input[type=file]', dz), name = $('.dz-name', dz);
    dz.addEventListener('click', () => inp.click());
    inp.addEventListener('change', () => { name.textContent = [...inp.files].map(f => f.name).join(', '); validateField(inp); });
    ['dragover', 'dragenter'].forEach(ev => dz.addEventListener(ev, e => { e.preventDefault(); dz.classList.add('drag'); }));
    ['dragleave', 'drop'].forEach(ev => dz.addEventListener(ev, e => { e.preventDefault(); dz.classList.remove('drag'); }));
    dz.addEventListener('drop', e => { inp.files = e.dataTransfer.files; inp.dispatchEvent(new Event('change')); });
  });

  /* ---------- chip filters: [data-filter-group="g"] .chip[data-filter=x]  items [data-group="g"][data-cat="x y"] ---------- */
  $$('[data-filter-group]').forEach(group => {
    const g = group.dataset.filterGroup;
    $$('.chip', group).forEach(ch => ch.addEventListener('click', () => {
      $$('.chip', group).forEach(c => c.classList.toggle('active', c === ch));
      const f = ch.dataset.filter;
      $$(`[data-group="${g}"]`).forEach(it => { it.style.display = (f === 'all' || (it.dataset.cat || '').split(' ').includes(f)) ? '' : 'none'; });
    }));
  });
  /* ---------- live search: input[data-search="g"] filters [data-group="g"] by text ---------- */
  $$('[data-search]').forEach(inp => inp.addEventListener('input', () => {
    const q = inp.value.toLowerCase().trim();
    $$(`[data-group="${inp.dataset.search}"]`).forEach(it => { it.style.display = it.textContent.toLowerCase().includes(q) ? '' : 'none'; });
  }));

  /* ---------- QR scanner (camera) — Win Event check-in (back office) + Win Transport ticket check (agent space) ----------
     <… data-scan-scope>
       <div class="qr-scanner" data-qr-scanner><video playsinline muted></video><div class="qr-frame"></div><div class="qr-idle">…</div></div>
       <button data-scan-start> · <… data-scan-status>
       <form data-scan-form data-scan-field="code" data-scan-param="code"> <input name="code"> </form>
     The text read is a link (…&code=XXXX) or the code itself: the value of ?<data-scan-param>= (or the whole text) is
     written in the field <data-scan-field> and the form is sent — the SERVER checks the ticket.
     Decoder: the browser's BarcodeDetector when it exists (Chrome Android / macOS), otherwise lib/jsQR.js (loaded by the page). */
  $$('[data-qr-scanner]').forEach(box => {
    const scope = box.closest('[data-scan-scope]'); if (!scope) return;
    const video = $('video', box), start = $('[data-scan-start]', scope), status = $('[data-scan-status]', scope), form = $('form[data-scan-form]', scope);
    if (!start || !form) return;
    const field = form.elements[form.dataset.scanField || 'code'], param = form.dataset.scanParam || 'code';
    let stream = null, busy = false, frame = 0, detector = null;
    // the browser's own detector only if it really reads QR codes (on some computers it exists without any format)
    if ('BarcodeDetector' in window && window.BarcodeDetector.getSupportedFormats) {
      window.BarcodeDetector.getSupportedFormats()
        .then(f => { if (f.includes('qr_code')) detector = new window.BarcodeDetector({ formats: ['qr_code'] }); })
        .catch(() => {});
    }
    const say = t => { if (status) status.textContent = t; };
    const codeOf = text => { try { return new URL(text, location.href).searchParams.get(param) || text; } catch (e) { return text; } };
    // a box written with [hidden] stays hidden until the camera is started (agent space), and hides again when it stops
    const hideWhenOff = box.hidden, stopBtn = $('[data-scan-stop]', scope);
    const stop = () => {
      if (stream) stream.getTracks().forEach(t => t.stop());
      stream = null; box.classList.remove('on'); start.disabled = false; start.hidden = false;
      if (hideWhenOff) box.hidden = true;
      if (stopBtn) stopBtn.hidden = true;
    };
    if (stopBtn) stopBtn.addEventListener('click', () => { stop(); say('Camera stopped.'); });
    const found = text => {
      stop(); say('Code read — checking…');
      field.value = codeOf(text.trim());
      form.submit();
    };
    /* one frame: the browser's detector when it reads QR codes, otherwise (and every other frame anyway) jsQR,
       each frame with another view — whole picture / centre enlarged / higher contrast — so a small, blurry or
       washed-out code (a phone screen held to a laptop webcam) is still read */
    async function scan() {
      if (!stream || busy) return;
      busy = true;
      try {
        if (video.readyState >= 2) {
          if (detector && frame % 2 === 0) {
            const codes = await detector.detect(video);
            if (codes.length) return found(codes[0].rawValue);
          } else {
            const text = readQr(video, video.videoWidth, video.videoHeight, (detector ? frame >> 1 : frame) % 4);
            if (text) return found(text);
          }
          frame++;
        }
      } catch (e) { frame++; /* a frame that cannot be read: try the next one */ }
      finally { busy = false; }
      if (stream) setTimeout(scan, 80);
    }
    start.addEventListener('click', async () => {
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { say('The camera is not available here (it needs https or localhost): read a photo of the code, or type it below.'); return; }
      if (!detector && !window.jsQR) { say('QR decoding is not available in this browser: type the code below.'); return; }
      try {
        start.disabled = true; say('Starting the camera…');
        if (hideWhenOff) box.hidden = false;
        // ask for HD: at the default 640×480 a code on a phone screen has too few pixels per square
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment', width: { ideal: 1920 }, height: { ideal: 1080 } }, audio: false });
        const track = stream.getVideoTracks()[0];
        if (track && track.applyConstraints) track.applyConstraints({ advanced: [{ focusMode: 'continuous' }] }).catch(() => {});
        video.srcObject = stream; await video.play(); frame = 0;
        box.classList.add('on'); say('Point the camera at the QR code…');
        if (stopBtn) { stopBtn.hidden = false; start.hidden = true; }
        scan();
      } catch (e) { stop(); say('Camera refused or not found: allow the camera, or type the code below.'); }
    });
    window.addEventListener('pagehide', stop);

    // a photo or screenshot of the QR code (saved on the device): read without the camera
    const file = $('[data-scan-file]', scope);
    if (file) file.addEventListener('change', async () => {
      const f = file.files && file.files[0]; file.value = '';
      if (!f) return;
      if (!window.jsQR) { say('QR decoding is not available in this browser: type the code below.'); return; }
      stop(); say('Reading the photo…');
      let pic;
      // createImageBitmap reads the file directly (a blob: URL would be refused by the CSP's img-src)
      try { pic = await createImageBitmap(f, { imageOrientation: 'from-image' }); }
      catch (e) { say('This file could not be opened as a picture.'); return; }
      await new Promise(r => setTimeout(r, 30));   // let "Reading the photo…" show before the work
      let text = null;
      for (let pass = 0; pass < QR_VIEWS.length && !text; pass++) { try { text = readQr(pic, pic.width, pic.height, pass); } catch (e) { /* next view */ } }
      if (pic.close) pic.close();
      if (text) found(text); else say('No QR code found in this photo: crop it closer to the code, or type the code below.');
    });
  });

  /* Read a QR code in a picture or a video frame with jsQR. `pass` picks the view tried:
     [part of the picture kept around its centre, largest side after resizing, higher contrast?]
     The camera cycles through the first 4; a photo tries them all (its code is often small in a big picture).
     Big pictures are shrunk first: jsQR is slow on 12-megapixel photos. */
  const QR_VIEWS = [[1, 1280, 0], [.7, 900, 0], [1, 1280, 1], [.7, 900, 1], [1, 1800, 0], [.7, 1400, 0], [.4, 1400, 0], [.4, 1400, 1], [.25, 1000, 0], [.25, 1000, 1]];
  const qrCanvas = document.createElement('canvas'), qrCtx = qrCanvas.getContext('2d', { willReadFrequently: true });
  function readQr(src, sw, sh, pass) {
    if (!window.jsQR || !sw || !sh) return null;
    const [part, max, contrast] = QR_VIEWS[pass % QR_VIEWS.length];
    let sx = 0, sy = 0, cw = sw, ch = sh;
    if (part < 1) { cw = ch = Math.round(Math.min(sw, sh) * part); sx = (sw - cw) / 2; sy = (sh - ch) / 2; }
    const scale = Math.min(part < 1 ? 2 : 1, max / Math.max(cw, ch));
    const w = Math.round(cw * scale), h = Math.round(ch * scale);
    qrCanvas.width = w; qrCanvas.height = h;
    qrCtx.filter = contrast ? 'grayscale(1) contrast(1.8)' : 'none';
    qrCtx.imageSmoothingEnabled = true; qrCtx.imageSmoothingQuality = 'high';
    qrCtx.drawImage(src, sx, sy, cw, ch, 0, 0, w, h);
    const d = qrCtx.getImageData(0, 0, w, h), r = window.jsQR(d.data, w, h, { inversionAttempts: 'attemptBoth' });
    return r && r.data ? r.data : null;
  }

  /* ---------- animated progress + counters ---------- */
  function animateIn(root = document) {
    $$('.progress>i[data-v]', root).forEach(i => requestAnimationFrame(() => i.style.setProperty('--v', i.dataset.v + '%')));
    $$('[data-count]', root).forEach(el => {
      const end = +el.dataset.count, dur = 1200, t0 = performance.now(), fmt = n => n.toLocaleString('en-US');
      (function tick(t) { const p = Math.min(1, (t - t0) / dur); el.textContent = fmt(Math.round(end * (1 - Math.pow(1 - p, 3)))) + (el.dataset.suffix || ''); if (p < 1) requestAnimationFrame(tick); })(t0);
    });
  }

  return { $, $$, icon, toast, ask, openModal, closeModal, validateForm, validateField, animateIn };
})();
