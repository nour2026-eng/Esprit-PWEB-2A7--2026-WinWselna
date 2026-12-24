/* View/js/sos.js — Win Safe SOS page (View/frontoffice/sos.php).
   1. find where the person is (GPS, refined while it warms up; a rough fix can be corrected on the map)
   2. ask the server for the closest hospitals and police posts + the numbers in the order to call (POST: no position in URLs)
   3. CLIENT: send the alert, then keep the position updated (every 10 s at most) and show who handles it,
      the agents' answers and the AI first steps; "I'm safe" ends the emergency.
   Leaflet 1.9.4 + OpenStreetMap tiles. */
(() => {
  const root = document.querySelector('[data-sos]');
  if (!root || typeof WW === 'undefined') return;
  const { $, $$, toast, ask } = WW;
  const D = root.dataset;
  const NUMBERS = JSON.parse(D.numbers || '{}');
  const ROUGH_M = 250;
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const km = m => m < 1000 ? Math.round(m) + ' m' : (m / 1000).toFixed(m < 10000 ? 1 : 0) + ' km';

  let map = null, meMarker = null, meCircle = null, placesLayer = null;
  let pos = null;                 // { lat, lon, acc, manual }
  let bestFix = null, watchId = null, manual = false;
  let nearbyTimer = null, lastNearby = null;
  let status = D.status ? JSON.parse(D.status) : null;   // the running alert, if any
  let lastSent = 0, pollTimer = null, enriching = false;

  /* ---------- POST helper (CSRF in the body; JSON back) ---------- */
  async function post(url, data) {
    const body = new FormData();
    body.append('csrf_token', D.csrf);
    Object.entries(data || {}).forEach(([k, v]) => { if (v !== null && v !== undefined) body.append(k, v); });
    const r = await fetch(url, { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json' } });
    let j = null;
    try { j = await r.json(); } catch (e) { j = { ok: false, error: 'The server did not answer properly.' }; }
    if (!r.ok && j.ok === undefined) j.ok = false;
    return j;
  }

  /* ---------- the map ---------- */
  function initMap() {
    if (!window.L) { $('[data-map-state]').innerHTML = '<b>The map could not load.</b><small>The numbers above still work.</small>'; return; }
    map = L.map($('[data-map]'), { zoomControl: true, attributionControl: true }).setView([34.8, 9.6], 6);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
    }).addTo(map);
    placesLayer = L.layerGroup().addTo(map);
    map.on('click', e => {
      if (pos && !manual && pos.acc <= ROUGH_M) return;     // a good GPS fix is not moved by a stray click
      setPos(e.latlng.lat, e.latlng.lng, 0, true);
    });
  }

  function setPos(lat, lon, acc, isManual) {
    if (isManual) {
      manual = true; bestFix = null;
      if (watchId !== null) { navigator.geolocation.clearWatch(watchId); watchId = null; }
    }
    pos = { lat, lon, acc: isManual ? 0 : acc, manual: !!isManual };
    $('[data-map-state]').hidden = true;
    if (map) {
      if (!meMarker) {
        meCircle = L.circle([lat, lon], { radius: acc || 0, color: '#E70013', weight: 1, fillOpacity: .08, interactive: false }).addTo(map);
        meMarker = L.marker([lat, lon], { draggable: true, zIndexOffset: 800, keyboard: false,
          icon: L.divIcon({ className: 'sos-me', html: '<span></span>', iconSize: [24, 24], iconAnchor: [12, 12] }) })
          .bindTooltip('You are here (drag to correct)').addTo(map);
        meMarker.on('dragend', () => { const ll = meMarker.getLatLng(); setPos(ll.lat, ll.lng, 0, true); });
      } else {
        meMarker.setLatLng([lat, lon]); meCircle.setLatLng([lat, lon]);
      }
      meCircle.setRadius(isManual ? 0 : acc || 0);
    }
    showWhere();
    clearTimeout(nearbyTimer);
    nearbyTimer = setTimeout(loadNearby, lastNearby ? 600 : 0);
    updateSendButton();
    pushPosition();
  }

  function showWhere() {
    const w = $('[data-where]');
    const precision = pos.manual ? 'set by you on the map' : `± ${km(pos.acc)}`;
    w.innerHTML = `<svg class="ico ico-sm"><use href="img/icons.svg#i-pin"/></svg>
      <b>${pos.lat.toFixed(5)}, ${pos.lon.toFixed(5)}</b><span class="muted">${esc(precision)}</span>
      ${pos.manual && 'geolocation' in navigator && window.isSecureContext ? '<button type="button" class="link-btn" data-relocate>Use my GPS again</button>' : ''}`;
    const rough = $('[data-rough]');
    rough.hidden = pos.manual || pos.acc <= ROUGH_M;
    if (!rough.hidden) {
      $('[data-rough-text]').innerHTML = `Your device only gives an <b>approximate position (± ${km(pos.acc)})</b>: computers have no GPS and guess from the Wi-Fi or internet. <b>Drag the red dot</b> or <b>tap the map</b> where you really are, so help goes to the right place.`;
    }
  }

  /* ---------- GPS ---------- */
  function locate() {
    manual = false; bestFix = null;
    if (!('geolocation' in navigator) || !window.isSecureContext) {
      noGps('Location is not available on this connection (it needs https).');
      return;
    }
    if (watchId !== null) navigator.geolocation.clearWatch(watchId);
    watchId = navigator.geolocation.watchPosition(onFix, err => {
      if (pos) return;
      noGps(err.code === 1 ? 'Location refused.' : 'Your position could not be found.');
    }, { enableHighAccuracy: true, maximumAge: 0, timeout: 20000 });
  }
  function onFix(p) {
    if (manual) return;
    const c = p.coords, now = Date.now();
    if (bestFix && c.accuracy > bestFix.acc && now - bestFix.t < 30000) return;   // keep the most precise recent fix
    const refit = !bestFix || (bestFix.acc > ROUGH_M && c.accuracy <= ROUGH_M);
    bestFix = { acc: c.accuracy, t: now };
    setPos(c.latitude, c.longitude, c.accuracy, false);
    if (refit && map) map.setView([c.latitude, c.longitude], c.accuracy > 2000 ? 12 : 15);
  }
  function noGps(why) {
    const s = $('[data-map-state]');
    s.hidden = false;
    s.innerHTML = `<svg class="ico"><use href="img/icons.svg#i-pin"/></svg><b>${esc(why)}</b>
      <small>Tap the map where you are. The numbers above work anyway.</small>
      <button type="button" class="btn btn-ghost btn-sm" data-pick>Place me on the map</button>`;
    updateSendButton();
  }

  /* ---------- nearest help ---------- */
  async function loadNearby() {
    if (!pos) return;
    const cat = $('[name="category"]:checked', root)?.value || 'OTHER';
    const j = await post(D.nearbyUrl, { lat: pos.lat, lon: pos.lon, category: cat }).catch(() => null);
    if (!j || !j.ok) {
      ['hospitals', 'police'].forEach(k => { $(`[data-list="${k}"]`).innerHTML = `<p class="muted" style="margin:0;font-size:14px">${esc(j?.error || 'No connection: call the national numbers above.')}</p>`; });
      return;
    }
    lastNearby = j;
    renderList('hospitals', j.hospitals, 'Hospital');
    renderList('police', j.police, 'Police');
    renderPlaces(j);
    // "call first" only once we know what is happening (a category chosen, or the AI triage)
    if (status?.triage?.call) showCallFirst(status.triage.call);
    else if ($('[name="category"]:checked', root)) showCallFirst(j.order[0]);
  }

  function placeKind(p) {
    return { hospital: 'Hospital', clinic: 'Private clinic', police: 'Police', guard: 'Garde nationale' }[p.type] || '';
  }
  function renderList(key, list, fallbackNum) {
    const box = $(`[data-list="${key}"]`);
    if (!list.length) { box.innerHTML = '<p class="muted" style="margin:0;font-size:14px">None found nearby: call the national number.</p>'; return; }
    box.innerHTML = list.map((p, i) => { const national = key === 'hospitals' ? '190' : (p.type === 'guard' || lastNearby?.rural ? '193' : '197'); return `
      <div class="sos-place${i === 0 ? ' is-first' : ''}">
        <span class="sos-place-n">${i + 1}</span>
        <div class="grow" style="min-width:0">
          <b>${esc(p.n)}</b>${p.er ? ' <span class="badge b-bad">Emergencies</span>' : ''}
          <small>${esc(placeKind(p))} · ${km(p.dist)} · ≈ ${p.drive} min by car</small>
          <div class="flex wrap" style="gap:6px;margin-top:6px">
            ${p.tel ? `<a class="btn btn-module btn-sm" href="tel:${esc(p.tel)}"><svg class="ico ico-sm"><use href="img/icons.svg#i-phone"/></svg>${esc(p.tel)}</a>`
                    : `<a class="btn btn-ghost btn-sm" href="tel:${national}"><svg class="ico ico-sm"><use href="img/icons.svg#i-phone"/></svg>No phone listed · call ${national}</a>`}
            <a class="btn btn-ghost btn-sm" target="_blank" rel="noopener"
               href="https://www.google.com/maps/dir/?api=1&origin=${pos.lat.toFixed(6)},${pos.lon.toFixed(6)}&destination=${(+p.lat).toFixed(6)},${(+p.lon).toFixed(6)}&travelmode=driving"><svg class="ico ico-sm"><use href="img/icons.svg#i-map"/></svg>Directions</a>
          </div>
        </div>
      </div>`; }).join('');
  }
  function renderPlaces(j) {
    if (!map) return;
    placesLayer.clearLayers();
    const pts = [[pos.lat, pos.lon]];
    j.hospitals.forEach((p, i) => { addPlace(p, 'h', i); if (i === 0) pts.push([p.lat, p.lon]); });
    j.police.forEach((p, i) => { addPlace(p, 'p', i); if (i === 0) pts.push([p.lat, p.lon]); });
    if (!pos.manual) map.fitBounds(pts, { padding: [40, 40], maxZoom: 16 });
  }
  function addPlace(p, k, i) {
    L.marker([p.lat, p.lon], { zIndexOffset: i === 0 ? 500 : 300, keyboard: false,
      icon: L.divIcon({ className: `sos-place-pin is-${k}${i === 0 ? ' is-first' : ''}`, html: `<span>${k === 'h' ? 'H' : 'P'}</span>`, iconSize: [28, 28], iconAnchor: [14, 14] }) })
      .bindTooltip(`${esc(p.n)} · ${km(p.dist)}`).addTo(placesLayer);
  }
  function showCallFirst(num) {
    if (!NUMBERS[num]) return;
    const box = $('[data-call-first]');
    box.hidden = false;
    $('[data-call-first-link]').href = 'tel:' + num;
    $('[data-call-first-num]').textContent = num;
    $('[data-call-first-label]').textContent = NUMBERS[num];
    $$('.sos-hotline').forEach(a => a.classList.toggle('is-first', a.dataset.num === num));
  }

  /* ---------- the alert form (CLIENT) ---------- */
  const form = $('[data-sos-form]');
  function updateSendButton() {
    if (!form) return;
    const btn = $('[data-send]', form), label = $('[data-send-label]', form);
    btn.disabled = !pos;
    label.textContent = pos ? (status ? 'Update my alert' : 'Alert the agents now') : 'Place yourself on the map first';
  }
  function showErrors(errors) {
    $$('[data-err]', form).forEach(el => { el.hidden = true; el.textContent = ''; });
    const general = $('[data-form-error]', form);
    general.hidden = true;
    Object.entries(errors || {}).forEach(([k, msg]) => {
      const el = $(`[data-err="${k}"]`, form);
      if (el) { el.hidden = false; el.textContent = msg; } else { general.hidden = false; $('span', general).textContent = msg; }
    });
  }
  form?.addEventListener('change', e => { if (e.target.name === 'category' && pos) loadNearby(); });
  form?.addEventListener('submit', async e => {
    e.preventDefault();
    if (!pos) return;
    const fd = new FormData(form);
    const errors = {};
    if (!fd.get('category')) errors.category = 'Choose what is happening.';
    if (!/^(\+?216)?\s*\d([\s.-]?\d){7}$/.test(String(fd.get('phone') || '').trim())) errors.phone = 'Give a Tunisian phone number (8 digits) so the agents can call you back.';
    showErrors(errors);
    if (Object.keys(errors).length) return;
    const btn = $('[data-send]', form);
    btn.disabled = true; $('[data-send-label]', form).textContent = 'Sending…';
    const j = await post(D.sendUrl, { category: fd.get('category'), message: fd.get('message'), phone: fd.get('phone'),
                                       lat: pos.lat, lon: pos.lon, accuracy: pos.manual ? '' : Math.round(pos.acc) }).catch(() => null);
    if (!j || !j.ok) {
      showErrors(j?.errors || { form: j?.error || 'The alert could not be sent (no connection?). Call the numbers above now.' });
      updateSendButton();
      return;
    }
    lastSent = Date.now();
    status = j;
    toast(j.updated ? 'Your alert was updated.' : `Alert sent to ${j.notified} member${j.notified === 1 ? '' : 's'} of the municipal staff.`);
    showLive();
    enrich();
  });

  /* ---------- the running alert ---------- */
  function showLive() {
    if (!form) return;
    form.hidden = true;
    const live = $('[data-sos-live]');
    live.hidden = false;
    renderStatus();
    clearInterval(pollTimer);
    pollTimer = setInterval(() => pushPosition(true), 10000);
  }
  function renderStatus() {
    const s = status; if (!s) return;
    const live = $('[data-sos-live]');
    const done = s.status === 'DONE';
    live.classList.toggle('is-safe', s.safe || done);
    $('[data-live-title]').textContent = done ? 'Alert closed' : s.safe ? 'You said you are safe' : s.handler ? 'Help is coordinated' : 'Alert sent';
    $('[data-live-sub]').textContent = done ? 'The agents closed this alert.' : s.safe ? 'The agents will check with you, then close it.' : `SOS #${s.reclamation} · keep your phone with you`;
    $('[data-track-sent]').textContent = 'at ' + s.sentAt;
    const set = (k, on) => $(`[data-track="${k}"]`).classList.toggle('is-done', on);
    set('sent', true);
    set('handled', !!s.handler);
    set('done', done);
    $('[data-track-handled]').textContent = s.handler ? `${s.handler} since ${s.handledAt}` : 'Waiting for an agent…';
    $('[data-sharing]').hidden = s.safe || done;
    $('[data-safe-btn]').hidden = s.safe || done;
    $('[data-edit-btn]').hidden = s.safe || done;
    const t = s.triage;
    if (t) {
      $('[data-ai-title]').textContent = t.source === 'AI' ? 'First steps (AI, from your message)' : 'First steps';
      $('[data-tips]').innerHTML = t.steps.map(x => `<li>${esc(x)}</li>`).join('');
      showCallFirst(t.call);
    }
    $('[data-responses]').innerHTML = s.responses.length ? `<h3 class="sos-h3" style="margin-top:14px"><svg class="ico ico-sm"><use href="img/icons.svg#i-reply"/></svg>Messages from the agents</h3>` +
      s.responses.map(r => `<div class="sos-msg"><small>${esc(r.who)} · ${esc(r.at)}</small><span>${esc(r.text)}</span></div>`).join('') : '';
    if (done || s.safe) { clearInterval(pollTimer); pollTimer = s.safe && !done ? setInterval(() => pushPosition(true), 20000) : null; }
  }
  async function enrich() {
    if (enriching || !status) return;
    enriching = true;
    const j = await post(D.enrichUrl, { id: status.id }).catch(() => null);
    enriching = false;
    if (j && j.ok) { status = Object.assign(status, j); renderStatus(); }
    else if (!status.triage) $('[data-tips]').innerHTML = '<li>Stay where it is safe and keep your phone with you.</li><li>Call the number shown above.</li>';
  }
  /* sends the position (at most every 10 s) and reads the status back */
  async function pushPosition(force) {
    if (!status || status.status === 'DONE') return;
    const now = Date.now();
    if (!force && now - lastSent < 10000) return;
    lastSent = now;
    const data = { id: status.id };
    if (pos && !status.safe) Object.assign(data, { lat: pos.lat, lon: pos.lon, accuracy: pos.manual ? '' : Math.round(pos.acc) });
    const j = await post(D.updateUrl, data).catch(() => null);
    if (j && j.ok) {
      const had = status.handler, answers = status.responses.length;
      status = Object.assign(status, j);
      renderStatus();
      if (!had && status.handler) toast(`${status.handler} is handling your alert.`);
      if (status.responses.length > answers) toast('New message from the agents.');
    }
  }

  root.addEventListener('click', async e => {
    if (e.target.closest('[data-relocate]')) { locate(); return; }
    if (e.target.closest('[data-pick]')) { $('[data-map-state]').hidden = true; if (map) setPos(map.getCenter().lat, map.getCenter().lng, 0, true); return; }
    if (e.target.closest('[data-edit-btn]')) {
      form.hidden = false; $('[data-sos-live]').hidden = true;
      const cat = $(`[name="category"][value="${status?.category || ''}"]`, form);
      if (cat) cat.checked = true;
      updateSendButton();
      return;
    }
    if (e.target.closest('[data-safe-btn]')) {
      const ok = await ask({ title: 'You are safe now?', message: 'The agents are told you no longer need help. They may still call you to check.', ok: "Yes, I'm safe", danger: false });
      if (!ok) return;
      const j = await post(D.safeUrl, { id: status.id }).catch(() => null);
      if (j && j.ok) { status = Object.assign(status, j); renderStatus(); toast('Thank you. The agents have been told.'); }
      else toast(j?.error || 'No connection: try again.', 'bad');
    }
  });

  initMap();
  locate();
  if (status && !status.safe && status.status !== 'DONE') { showLive(); if (!status.triage) enrich(); }
  else if (status) { showLive(); }
  updateSendButton();
})();
