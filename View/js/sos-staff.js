/* View/js/sos-staff.js — Win Safe SOS for the staff (administrators and agents), loaded on every staff page.
   - the bell (admin topbar / agent navbar): unread notifications, polled every 10 s from ?action=sos_feed
     (that request does not count as activity: the 30-minute session timeout still applies; a 401 says alerts stopped)
   - a new SOS: red banner + sound + blinking tab title, until it is opened
   - on the pages with the SOS panel ([data-sos-panel]): Leaflet maps of each alert, live position of the citizen,
     and the list reloaded when an alert appears / is taken / is answered / closes. */
(() => {
  const bell = document.querySelector('[data-sos-bell]');
  if (!bell || typeof WW === 'undefined') return;
  const { $, $$, toast } = WW;
  const B = bell.dataset;
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const km = m => m < 1000 ? Math.round(m) + ' m' : (m / 1000).toFixed(m < 10000 ? 1 : 0) + ' km';
  const POLL_MS = 10000;
  const SEEN_KEY = 'ww-sos-seen';
  let seen = +(sessionStorage.getItem(SEEN_KEY) || 0);   // newest notification already announced (per tab)
  let first = true, stopped = false, timer = null, panelSig = null;
  const baseTitle = document.title;
  let blink = null;

  /* ---------- the bell dropdown ---------- */
  const badge = $('[data-sos-count]', bell.parentNode);
  const menu = $('[data-sos-menu]', bell.parentNode);
  bell.addEventListener('click', e => {
    e.stopPropagation();
    menu.hidden = !menu.hidden;
    bell.setAttribute('aria-expanded', String(!menu.hidden));
    if (!menu.hidden) stopAlarm();
  });
  document.addEventListener('click', e => { if (!menu.hidden && !menu.contains(e.target)) { menu.hidden = true; bell.setAttribute('aria-expanded', 'false'); } });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !menu.hidden) { menu.hidden = true; bell.focus(); } });
  menu.addEventListener('click', async e => {
    if (!e.target.closest('[data-sos-readall]')) return;
    const body = new FormData(); body.append('csrf_token', B.csrf);
    const r = await fetch(B.readUrl, { method: 'POST', body, credentials: 'same-origin' }).catch(() => null);
    if (r && r.ok) poll(); else toast('Could not mark them as read.', 'bad');
  });

  function renderMenu(notes, unread) {
    badge.hidden = !unread;
    badge.textContent = unread > 9 ? '9+' : unread;
    bell.classList.toggle('has-sos', notes.some(n => !n.read && n.type === 'SOS'));
    bell.setAttribute('aria-label', unread ? `Notifications: ${unread} unread` : 'Notifications');
    menu.innerHTML = `<div class="sos-menu-head"><b>Notifications</b>${unread ? '<button type="button" class="link-btn" data-sos-readall>Mark all as read</button>' : ''}</div>` +
      (notes.length ? notes.map(n => `
        <a class="sos-menu-item${n.read ? '' : ' is-unread'}${n.type === 'SOS' ? ' is-sos' : ''}" href="${esc(n.link || '#')}">
          <span class="sos-menu-ico"><svg class="ico ico-sm"><use href="img/icons.svg#${n.type === 'SOS_SAFE' ? 'i-check' : n.type.startsWith('SOS') ? 'i-sos' : 'i-bell'}"/></svg></span>
          <span class="grow"><b>${esc(n.title)}</b><small>${esc(n.message)}</small><small class="muted">${esc(n.at)}</small></span>
        </a>`).join('') : '<p class="muted" style="margin:0;padding:14px;font-size:13.5px">No notification yet.</p>');
  }

  /* ---------- alarm: banner + sound + tab title ---------- */
  let audio = null;
  document.addEventListener('pointerdown', () => {            // browsers allow sound only after a first interaction
    if (!audio && (window.AudioContext || window.webkitAudioContext)) audio = new (window.AudioContext || window.webkitAudioContext)();
    if (audio && audio.state === 'suspended') audio.resume();
  }, { passive: true });
  function beep() {
    if (!audio || audio.state !== 'running') return;
    const t0 = audio.currentTime;
    [0, .35, .7].forEach(d => {
      const o = audio.createOscillator(), g = audio.createGain();
      o.type = 'sine'; o.frequency.value = d === .35 ? 660 : 880;
      g.gain.setValueAtTime(.0001, t0 + d); g.gain.exponentialRampToValueAtTime(.25, t0 + d + .03); g.gain.exponentialRampToValueAtTime(.0001, t0 + d + .28);
      o.connect(g).connect(audio.destination); o.start(t0 + d); o.stop(t0 + d + .3);
    });
  }
  function alarm(n) {
    let bar = $('.sos-banner');
    if (!bar) {
      bar = document.createElement('div');
      bar.className = 'sos-banner'; bar.setAttribute('role', 'alert');
      document.body.appendChild(bar);
    }
    bar.innerHTML = `<span class="sos-pulse" aria-hidden="true"></span><span class="grow"><b>${esc(n.title)}</b><small>${esc(n.message)}</small></span>
      <a class="btn btn-sm sos-banner-go" href="${esc(n.link)}">See the alert</a>
      <button type="button" class="sos-banner-x" aria-label="Close"><svg class="ico ico-sm"><use href="img/icons.svg#i-close"/></svg></button>`;
    bar.querySelector('.sos-banner-x').addEventListener('click', stopAlarm);
    bar.querySelector('.sos-banner-go').addEventListener('click', e => {
      const id = (n.link.split('#sos-')[1] || '');
      if (id && document.getElementById('sos-' + id)) { e.preventDefault(); stopAlarm(); focusAlert(id); }
    });
    beep();
    clearInterval(blink);
    let on = false;
    blink = setInterval(() => { document.title = (on = !on) ? '🚨 SOS · ' + baseTitle : baseTitle; }, 1000);
  }
  function stopAlarm() {
    clearInterval(blink); blink = null; document.title = baseTitle;
    $('.sos-banner')?.remove();
  }

  /* ---------- polling ---------- */
  async function poll() {
    if (stopped) return;
    clearTimeout(timer);
    let j = null, status = 0;
    try {
      const r = await fetch(B.feedUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' });
      status = r.status;
      j = await r.json();
    } catch (e) { j = null; }
    if (status === 401) {
      stopped = true;
      badge.hidden = false; badge.textContent = '!';
      bell.classList.add('is-off');
      toast(j?.error || 'Your session ended: log in again to keep receiving the SOS alerts.', 'bad');
      return;
    }
    if (j && j.ok) {
      renderMenu(j.notes, j.unread);
      const fresh = j.notes.filter(n => !n.read && n.id > seen && n.type === 'SOS');
      if (fresh.length && !first) alarm(fresh[0]);
      else if (fresh.length && first && Date.now() - fresh[0].ts < 15 * 60000) alarm(fresh[0]);  // a recent unread alert at page load
      const top = Math.max(seen, ...j.notes.map(n => n.id));
      if (top > seen) { seen = top; sessionStorage.setItem(SEEN_KEY, String(seen)); }
      first = false;
      livePositions(j.positions, j.now);
      if (panel() && j.sig !== panelSig) reloadPanel();
    }
    timer = setTimeout(poll, document.hidden ? POLL_MS * 2 : POLL_MS);
  }
  document.addEventListener('visibilitychange', () => { if (!document.hidden && !stopped) poll(); });

  /* ---------- the SOS panel (agent space, back-office reclamations) ---------- */
  const panel = () => document.querySelector('[data-sos-panel]');
  const maps = new Map();   // alert id => { map, me, circle }

  function initMaps() {
    maps.forEach(m => m.map.remove());
    maps.clear();
    if (!window.L) return;
    $$('[data-sos-map]').forEach(el => {
      const d = JSON.parse(el.dataset.sosMap);
      const id = el.closest('[data-sos-alert]').dataset.sosAlert;
      const map = L.map(el, { zoomControl: true, scrollWheelZoom: false, attributionControl: true });
      L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>' }).addTo(map);
      const circle = L.circle([d.lat, d.lon], { radius: d.acc || 0, color: '#E70013', weight: 1, fillOpacity: .1, interactive: false }).addTo(map);
      const me = L.marker([d.lat, d.lon], { zIndexOffset: 800, keyboard: false,
        icon: L.divIcon({ className: 'sos-me', html: '<span></span>', iconSize: [24, 24], iconAnchor: [12, 12] }) }).bindTooltip('The citizen').addTo(map);
      const pts = [[d.lat, d.lon]];
      d.places.forEach(p => {
        L.marker([p.lat, p.lon], { keyboard: false, icon: L.divIcon({ className: `sos-place-pin is-${p.k} is-first`, html: `<span>${p.k === 'h' ? 'H' : 'P'}</span>`, iconSize: [26, 26], iconAnchor: [13, 13] }) })
          .bindTooltip(esc(p.n)).addTo(map);
        pts.push([p.lat, p.lon]);
      });
      map.fitBounds(pts, { padding: [28, 28], maxZoom: 16 });
      maps.set(id, { map, me, circle, lat: d.lat, lon: d.lon });
    });
  }

  function livePositions(list, now) {
    (list || []).forEach(p => {
      const m = maps.get(String(p.id));
      const card = document.getElementById('sos-' + p.id);
      if (!m || !card) return;
      const age = $('[data-sos-age]', card);
      if (age) { const s = Math.max(0, Math.round((now - p.at) / 1000)); age.textContent = s < 60 ? 'just now' : s < 3600 ? Math.floor(s / 60) + ' min ago' : Math.floor(s / 3600) + ' h ago'; }
      if (m.lat === p.lat && m.lon === p.lon) return;
      m.lat = p.lat; m.lon = p.lon;
      m.me.setLatLng([p.lat, p.lon]); m.circle.setLatLng([p.lat, p.lon]); m.circle.setRadius(p.acc || 0);
      if (!m.map.getBounds().pad(-0.1).contains([p.lat, p.lon])) m.map.panTo([p.lat, p.lon]);
      $('[data-sos-coords]', card).textContent = `${p.lat.toFixed(6)}, ${p.lon.toFixed(6)}`;
      $('[data-sos-acc]', card).textContent = p.acc !== null ? '± ' + km(p.acc) : 'placed by hand';
      $('[data-sos-maps]', card).href = `https://www.google.com/maps/search/?api=1&query=${p.lat.toFixed(6)},${p.lon.toFixed(6)}`;
      card.classList.remove('moved'); void card.offsetWidth; card.classList.add('moved');
    });
  }

  async function reloadPanel() {
    const p = panel(); if (!p) return;
    const r = await fetch(B.panelUrl, { credentials: 'same-origin', cache: 'no-store' }).catch(() => null);
    if (!r || !r.ok) return;
    const html = await r.text();
    const tmp = document.createElement('div'); tmp.innerHTML = html;
    const fresh = tmp.querySelector('[data-sos-panel]'); if (!fresh) return;
    p.replaceWith(fresh);
    panelSig = fresh.dataset.sig;
    initMaps();
  }

  function focusAlert(id) {
    const tab = document.querySelector('.tab[data-tab="t-reclamations"]');
    if (tab && !tab.classList.contains('active')) tab.click();
    const card = document.getElementById('sos-' + id);
    if (!card) return;
    setTimeout(() => {
      maps.forEach(m => m.map.invalidateSize());
      card.scrollIntoView({ behavior: 'smooth', block: 'start' });
      card.classList.add('is-focus'); setTimeout(() => card.classList.remove('is-focus'), 2400);
    }, 60);
  }

  document.addEventListener('click', async e => {
    const copy = e.target.closest('[data-sos-copy]');
    if (copy) {
      const txt = $('[data-sos-coords]', copy.closest('[data-sos-alert]')).textContent;
      try { await navigator.clipboard.writeText(txt); toast('Coordinates copied: ' + txt); } catch (err) { toast(txt); }
    }
    // the maps of a hidden tab need a resize when the tab opens
    if (e.target.closest('.tab')) setTimeout(() => maps.forEach(m => m.map.invalidateSize()), 50);
  });

  if (panel()) {
    panelSig = panel().dataset.sig;
    initMaps();
    if (location.hash.startsWith('#sos-')) focusAlert(location.hash.slice(5));
  }
  poll();
})();
