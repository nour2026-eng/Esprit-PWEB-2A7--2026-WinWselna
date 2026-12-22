/* =========================================================
   Win Wselna? — languages in the browser (loaded on every page by Controller/Lang.php)
   1. texts written by JavaScript after the page is loaded (toasts, dialogs, map, live lists): translated with the same
      dictionary as PHP (window.WW_LANG, ?action=lang_js) — the scripts keep writing English, nothing to change in them
   2. automatic translations of the content: "Translated from … · Show original", and the texts not translated yet
   ========================================================= */
(() => {
  const L = window.WW_LANG || { lang: 'en' };
  const page = document.currentScript;
  const TOKENS = /(?:\b(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun)[a-z]*,? )?\b\d{1,2} (?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\b(?: \d{4})?|\b(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]* \d{4}\b|\d+(?:[.,:]\d+)*/g;
  const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'], DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

  /* ---------- the dictionary: same rules as Lang::find() ---------- */
  const patterns = (L.patterns || []).map(([first, re, value, kinds]) => [first, new RegExp(re, 's'), value, kinds]);
  const date = d => d.replace(new RegExp('\\b(' + MONTHS.join('|') + ')[a-z]*\\b'), (_, m) => L.months[MONTHS.indexOf(m)])
                     .replace(new RegExp('^(' + DAYS.join('|') + ')[a-z]*\\b'), (_, m) => L.days[DAYS.indexOf(m)]);
  const fill = (value, tok) => {
    const next = { n: 0, d: 0, s: 0 };
    return value.replace(/\{([nds])(\d?)\}/g, (_, k, i) => (tok[k] || [])[i ? i - 1 : next[k]++] ?? '');
  };
  function find(core) {
    const tok = { n: [], d: [] };
    const key = core.replace(TOKENS, m => { const isD = /[A-Za-z]/.test(m); tok[isD ? 'd' : 'n'].push(isD ? date(m) : m); return isD ? '{d}' : '{n}'; });
    if (Object.hasOwn(L.exact, key)) return fill(L.exact[key], tok);
    for (const [first, re, value, kinds] of patterns) {
      if (first && !key.startsWith(first)) continue;
      const m = re.exec(key);
      if (!m) continue;
      const pos = { n: 0, d: 0 }, rest = { n: [], d: [], s: [] };
      const restore = s => s.replace(/\{([nd])\}/g, (_, k) => tok[k][pos[k]++] ?? '');
      m.slice(1).forEach((part, k) => {
        if (kinds[k] !== 's') rest[part[1]].push(restore(part));
        else { const p = restore(part); rest.s.push(find(p) ?? p); }
      });
      return fill(value, rest);
    }
    const dot = /^(.*?)( ?· ?)(.*)$/s.exec(core);
    if (dot && (dot[1] || dot[3])) {
      const a = dot[1] ? find(dot[1]) : null, b = dot[3] ? find(dot[3]) : null;
      return a === null && b === null ? null : (a ?? dot[1]) + dot[2] + (b ?? dot[3]);
    }
    if (tok.d.length && !/\p{L}/u.test(key.replace(/\{[nd]\}/g, ''))) return fill(key, tok);
    return null;
  }
  const memo = new Map();
  function t(text) {
    if (L.lang === 'en' || !text) return null;
    if (memo.has(text)) return memo.get(text);
    const m = /^(\s*)(.*?)(\s*)$/s.exec(text), core = m[2].replace(/\s+/g, ' ');
    const r = core && /[A-Za-z]/.test(core) ? find(core) : null, out = r === null ? null : m[1] + r + m[3];
    if (memo.size > 3000) memo.clear();
    memo.set(text, out);
    return out;
  }
  const tr = s => t(s) ?? s;

  /* ---------- texts added later ---------- */
  if (L.lang !== 'en') {
    const SKIP = '[translate="no"],script,style,textarea,code,.mt,.mt-wait,[data-mt]', ATTRS = ['placeholder', 'title', 'aria-label', 'alt'];
    const written = new WeakMap();
    const text = n => {
      if (written.get(n) === n.data || !n.parentElement || n.parentElement.closest(SKIP)) return;
      let r = t(n.data);
      if (L.lang === 'ar') r = (r ?? n.data).replace(/(\d) (?=\d{3}(?!\d))/g, '$1\u00a0');      // 10 000 stays 10 000 from right to left
      if (r !== null && r !== n.data) { written.set(n, r); n.data = r; }
    };
    const attrs = el => ATTRS.forEach(a => {
      const v = el.getAttribute(a); if (!v || el.closest('[translate="no"]')) return;
      const r = t(v); if (r !== null && r !== v) el.setAttribute(a, r);
    });
    const tree = root => {
      if (root.nodeType === 3) return text(root);
      if (root.nodeType !== 1) return;
      attrs(root);
      root.querySelectorAll(ATTRS.map(a => '[' + a + ']').join()).forEach(attrs);
      const w = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
      for (let n; (n = w.nextNode());) text(n);
    };
    tree(document.body);
    new MutationObserver(list => list.forEach(m => {
      if (m.type === 'characterData') text(m.target);
      else if (m.type === 'attributes') attrs(m.target);
      else m.addedNodes.forEach(tree);
    })).observe(document.documentElement, { childList: true, characterData: true, attributes: true, attributeFilter: ATTRS, subtree: true });
  }

  /* ---------- automatic translations: always marked, original one click away ---------- */
  const nameOf = { en: 'English', fr: 'French', ar: 'Arabic' };
  function swap(root, original) {
    root.querySelectorAll('.mt').forEach(s => {
      if (s.dataset.t === undefined) s.dataset.t = s.textContent;
      s.textContent = original ? s.dataset.o : s.dataset.t;
      if (original) s.lang = s.dataset.src; else s.removeAttribute('lang');
    });
  }
  function note(scope) {
    const slot = scope.querySelector('[data-mt-note]'), first = scope.querySelector('.mt');
    if (!slot || !first || !slot.hidden) return;
    const label = document.createElement('span'), btn = document.createElement('button');
    label.textContent = tr('Translated automatically from ' + nameOf[first.dataset.src]);
    btn.type = 'button'; btn.textContent = tr('Show original');
    let original = false;
    btn.addEventListener('click', e => { e.preventDefault(); original = !original; swap(scope, original); btn.textContent = tr(original ? 'Show translation' : 'Show original'); });
    slot.append(label, btn); slot.hidden = false;
  }
  /* pages without a note of their own (projects, events, jobs…): one bar for the whole page */
  let bar = null;
  function pageBar() {
    if (bar) return;
    const loose = [...document.querySelectorAll('.mt')].filter(s => { const sc = s.closest('[data-mt-scope]'); return !sc || !sc.querySelector('[data-mt-note]'); });
    if (!loose.length) return;
    bar = document.createElement('div');
    bar.className = 'mt-bar'; bar.setAttribute('role', 'status');
    bar.innerHTML = '<svg class="ico ico-sm"><use href="img/icons.svg#i-globe"/></svg><span></span><button type="button" data-go></button><button type="button" data-x><svg class="ico ico-sm"><use href="img/icons.svg#i-close"/></svg></button>';
    const go = bar.querySelector('[data-go]'), x = bar.querySelector('[data-x]');
    bar.querySelector('span').textContent = tr('Part of this page was translated automatically');
    go.textContent = tr('Show original'); x.setAttribute('aria-label', tr('Close'));
    let original = false;
    go.addEventListener('click', () => { original = !original; swap(document, original); go.textContent = tr(original ? 'Show translation' : 'Show original'); });
    x.addEventListener('click', () => { bar.hidden = true; });
    document.body.append(bar);
  }
  function marks(root = document) {
    if (root.matches && root.matches('[data-mt-scope]')) note(root);
    root.querySelectorAll('[data-mt-scope]').forEach(note);
    pageBar();
  }

  /* texts printed in their own language because nobody asked for them yet: translated now, batch after batch */
  let busy = false;
  async function translateWaiting() {
    if (busy) return;
    busy = true;
    const tried = new Set();
    try {
      for (let round = 0; round < 8; round++) {
        const wait = [...document.querySelectorAll('.mt-wait')].filter(s => !tried.has(s.dataset.h));
        if (!wait.length) break;
        // what the reader sees first is asked first
        wait.sort((a, b) => Math.abs(a.getBoundingClientRect().top) - Math.abs(b.getBoundingClientRect().top));
        const ask = [...new Set(wait.map(s => s.dataset.h))].slice(0, 25), body = new URLSearchParams({ csrf_token: page.dataset.csrf });
        ask.forEach(h => body.append('h[]', h));
        const r = await fetch(page.dataset.url, { method: 'POST', body, credentials: 'same-origin' });
        if (!r.ok) break;
        const done = (await r.json()).done || {};
        ask.forEach(h => { if (done[h] === undefined) tried.add(h); });
        document.querySelectorAll('.mt-wait').forEach(s => {
          const v = done[s.dataset.h];
          if (v === undefined) return;
          s.className = 'mt mt-in'; s.dataset.o = s.textContent; s.textContent = v; s.removeAttribute('data-h');
        });
        marks();
        if (!Object.keys(done).length) break;                 // the free quota is used up for now: the originals stay
      }
    } catch (e) { /* offline: the originals stay */ }
    busy = false;
  }
  marks();
  translateWaiting();
  /* new pieces of page (comments, live search, "show more") */
  window.WWLang = { t: tr, lang: L.lang, refresh: root => { marks(root); translateWaiting(); } };
  document.querySelectorAll('[data-live-results]').forEach(el => new MutationObserver(() => window.WWLang.refresh(el)).observe(el, { childList: true }));
})();
