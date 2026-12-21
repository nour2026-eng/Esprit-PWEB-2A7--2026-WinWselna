/* =========================================================
   Win Wselna? — Win Transport LIVE MAP (View/frontoffice/transport-map.php)
   Leaflet map of the metro / TGM / trains of Tunisia (OpenStreetMap data from index.php?action=transport_network).

   VEHICLES ARE SIMULATED from the timetable (no free real-time feed exists for Transtu / SNCFT):
     one departure every <frequency> minutes during service hours (frequency of the transport_lines row matched with
     the route, else the default of its mode), top speed + acceleration + stop time of the mode. A trip is a list of
     segments between stops, each one "accelerate → cruise → brake" (trapezoid). Positions depend only on the time of
     day in Tunis (UTC+1, no summer time), corrected with the server clock: every visitor sees the same vehicles.
     DISRUPTED line → slower and longer stops · SUSPENDED line → no vehicle.

   Everything coming from OpenStreetMap (station / line names) is escaped before it is written in the page.
   ========================================================= */
(() => {
  const root = document.querySelector('[data-transit-map]');
  if (!root) return;
  const $ = (s, r = root) => r.querySelector(s);
  const $$ = (s, r = root) => [...r.querySelectorAll(s)];
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const stateBox = $('[data-map-state]');
  const showState = (title, text) => {
    stateBox.hidden = false;
    stateBox.querySelector('h3').textContent = title;
    stateBox.querySelector('p').textContent = text;
  };

  if (!window.L) {
    showState('The map could not be loaded', 'The map library did not load (no Internet connection?). Reload the page to try again.');
    return;
  }

  const TZ_OFFSET = 3600;                          // Tunisia: UTC+1 all year
  const WALK_M_PER_MIN = 80;                       // ~5 km/h
  const MODE_GROUP = { metro: 'metro', tgm: 'tgm', rfr: 'rfr', suburb: 'train', mainline: 'train' };
  let clockOffset = 0, net, modes, map, routes = [], stations = [];
  const shown = { metro: true, tgm: true, rfr: true, train: true };
  const vehicleLayer = L.layerGroup(), nearLayer = L.layerGroup();
  const vehicleMarkers = new Map();                // "route|dir|departure" → marker
  let selectedStation = null, openVehicle = null, userPos = null, watchId = null, pickByClick = false, userMarker = null, userCircle = null;

  const nowMs = () => Date.now() + clockOffset;
  const todSeconds = () => ((nowMs() / 1000 + TZ_OFFSET) % 86400 + 86400) % 86400;
  const hhmm = s => { s = ((Math.round(s) % 86400) + 86400) % 86400; return String(Math.floor(s / 3600)).padStart(2, '0') + ':' + String(Math.floor(s / 60) % 60).padStart(2, '0'); };
  const km = m => m < 1000 ? Math.round(m / 10) * 10 + ' m' : (m / 1000).toFixed(m < 10000 ? 1 : 0) + ' km';
  const minutes = s => { const m = Math.max(0, Math.round(s / 60)); return m < 1 ? 'now' : m < 60 ? m + ' min' : Math.floor(m / 60) + ' h ' + String(m % 60).padStart(2, '0'); };
  const meters = (a, b, c, d) => {
    const R = 6371000, p1 = a * Math.PI / 180, p2 = c * Math.PI / 180, dp = p2 - p1, dl = (d - b) * Math.PI / 180;
    const h = Math.sin(dp / 2) ** 2 + Math.cos(p1) * Math.cos(p2) * Math.sin(dl / 2) ** 2;
    return 2 * R * Math.asin(Math.min(1, Math.sqrt(h)));
  };

  // ==============================================================
  // 1. TIMETABLE of a route in one direction
  // ==============================================================
  /** Segment run: accelerate (a) up to vmax, cruise, brake (a). Returns {t, vp, ta, tc} (seconds, m/s). */
  function profile(s, v, a) {
    if (s <= 0) return { t: 0, vp: 0, ta: 0, tc: 0 };
    const vp = Math.min(v, Math.sqrt(a * s)), ta = vp / a, tc = Math.max(0, (s - vp * vp / a) / v);
    return { t: 2 * ta + tc, vp, ta, tc };
  }
  /** Distance travelled and speed after u seconds on a segment */
  function along(seg, u, a) {
    const { vp, ta, tc, t } = seg.p;
    if (u < ta) return [0.5 * a * u * u, a * u];
    if (u < ta + tc) return [0.5 * a * ta * ta + vp * (u - ta), vp];
    const w = Math.max(0, t - u);
    return [seg.len - 0.5 * a * w * w, a * w];
  }

  function buildTrip(route, dir) {
    const m = modes[route.mode], line = route.line;
    const disrupted = line && line.status === 'DISRUPTED';
    const v = m.vmax / 3.6 * (disrupted ? 0.6 : 1), a = m.accel, dwell = m.dwell * (disrupted ? 1.8 : 1);
    const L = route.length;
    // stops in the travel order, with their distance along the track in this direction
    const stops = (dir > 0 ? route.stops : route.stops.slice().reverse()).map(st => ({ s: st.s, d: dir > 0 ? st.d : L - st.d }));
    const arr = [0], dep = [0], segs = [];
    for (let k = 0; k < stops.length - 1; k++) {
      const len = stops[k + 1].d - stops[k].d, p = profile(len, v, a);
      segs.push({ len, p });
      arr.push(dep[k] + p.t);
      dep.push(arr[k + 1] + (k + 1 < stops.length - 1 ? dwell : 0));
    }
    const headway = (line && line.frequency ? line.frequency : m.headway) * 60;
    const first = m.start * 60 + (dir < 0 ? headway / 2 : 0);     // the return trips are shifted by half a headway
    const deps = [];
    for (let t = first; t <= m.end * 60; t += headway) deps.push(t);
    return { route, dir, a, stops, arr, dep, segs, T: arr[arr.length - 1], deps, suspended: !!(line && line.status === 'SUSPENDED') };
  }

  /** State of the vehicle that left the first stop at departure time "start", at the time of day "tod" (or null). */
  function vehicleAt(trip, start, tod) {
    const tau = tod - start;
    if (tau < 0 || tau > trip.T || trip.suspended) return null;
    let k = 0;
    while (k < trip.segs.length - 1 && tau >= trip.arr[k + 1]) k++;
    let d, speed, atStop = null, next = k + 1;
    if (tau < trip.dep[k]) { d = trip.stops[k].d; speed = 0; atStop = k; next = k + 1; }                  // stopped at k
    else if (tau >= trip.arr[k + 1]) { d = trip.stops[k + 1].d; speed = 0; atStop = k + 1; next = k + 2; }  // stopped at k+1
    else { const [x, sp] = along(trip.segs[k], tau - trip.dep[k], trip.a); d = trip.stops[k].d + x; speed = sp; }
    return { tau, d, speed, atStop, next: Math.min(next, trip.stops.length - 1), start };
  }

  /** Point of the route track at distance d (in the travel direction of the trip) */
  function pointAt(trip, d) {
    const r = trip.route, cum = r._cum, path = r.path;
    if (trip.dir < 0) d = r.length - d;
    d = Math.max(0, Math.min(cum[cum.length - 1], d));
    let lo = 0, hi = cum.length - 1;
    while (hi - lo > 1) { const mid = (lo + hi) >> 1; if (cum[mid] <= d) lo = mid; else hi = mid; }
    const seg = cum[hi] - cum[lo], u = seg > 0 ? (d - cum[lo]) / seg : 0;
    return [path[lo][0] + (path[hi][0] - path[lo][0]) * u, path[lo][1] + (path[hi][1] - path[lo][1]) * u];
  }

  const visible = route => shown[MODE_GROUP[route.mode]];
  const lineLabel = r => r.mode === 'metro' ? 'Metro ' + r.ref : r.mode === 'tgm' ? 'TGM' : r.mode === 'rfr' ? 'RFR ' + r.ref
    : r.mode === 'suburb' ? 'Southern suburb train' : 'Train ' + r.from + ' – ' + r.to;
  const shortLabel = r => r.mode === 'metro' || r.mode === 'rfr' ? r.ref : r.mode === 'tgm' ? 'T' : '';
  const badge = (r, text) => `<span class="tm-line" style="--c:${esc(r.colour)}">${esc(text || lineLabel(r))}</span>`;

  // ==============================================================
  // 2. LOAD the data and draw the map
  // ==============================================================
  fetch(root.dataset.url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
    .then(r => r.json())
    .then(init)
    .catch(() => showState('The map data could not be loaded', 'Check your connection and reload the page.'));

  function init(data) {
    if (!data.ok || !data.network) {
      showState('The map is not available yet', 'The station data has not been downloaded on this server.');
      return;
    }
    clockOffset = data.now - Date.now();
    net = data.network; modes = data.modes; stations = net.stations;
    stateBox.hidden = true;

    map = L.map('transit-map', { preferCanvas: true, zoomControl: true, minZoom: 6 }).setView([36.80, 10.18], 12);
    // free OpenStreetMap tiles (usage policy: attribution, normal browsing only — no bulk download)
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(map);

    // routes: track, cumulative distances, the two directions
    net.routes.forEach(r => {
      const cum = [0];
      for (let i = 1; i < r.path.length; i++) cum.push(cum[i - 1] + meters(r.path[i - 1][0], r.path[i - 1][1], r.path[i][0], r.path[i][1]));
      r._cum = cum;
      r.trips = [buildTrip(r, 1)].concat(r.both ? [buildTrip(r, -1)] : []);
      const off = r.line && r.line.status === 'SUSPENDED';
      r._poly = L.polyline(r.path, { color: off ? '#8A97A8' : r.colour, weight: r.mode === 'mainline' ? 3 : 4, opacity: .85, dashArray: off ? '6 8' : null })
        .bindTooltip(esc(lineLabel(r)) + (r.line ? ' · ' + esc(r.line.statusLabel) : ''), { sticky: true });
      routes.push(r);
    });
    // stations
    stations.forEach((s, i) => {
      s.i = i;
      const r0 = net.routes[s.routes[0]];
      s._groups = [...new Set(s.routes.map(ri => MODE_GROUP[net.routes[ri].mode]))];
      s._marker = L.circleMarker([s.lat, s.lon], { radius: s.routes.length > 2 ? 6 : 4.5, color: r0 ? r0.colour : '#0B2545', weight: 2.5, fillColor: '#fff', fillOpacity: 1, bubblingMouseEvents: false })
        .bindTooltip(esc(s.name), { direction: 'top', offset: [0, -4] })
        .on('click', () => selectStation(i, true));
    });
    vehicleLayer.addTo(map); nearLayer.addTo(map);
    redrawLayers();
    buildLegend();
    fillPlanner();
    map.on('click', e => { if (pickByClick) setUser(e.latlng.lat, e.latlng.lng, 0, false, true); });
    map.on('moveend', tick);                       // vehicles of the new area appear at once
    tick();
    setInterval(tick, 1000);
    // the saved data is old: ask the server to download it again from OpenStreetMap (in the background)
    if (data.stale && root.dataset.refreshUrl) {
      const body = new URLSearchParams({ csrf_token: root.dataset.csrf });
      fetch(root.dataset.refreshUrl, { method: 'POST', body, credentials: 'same-origin' }).catch(() => {});
    }
  }

  function redrawLayers() {
    routes.forEach(r => { if (visible(r)) r._poly.addTo(map); else r._poly.remove(); });
    stations.forEach(s => { if (s._groups.some(g => shown[g])) s._marker.addTo(map); else s._marker.remove(); });
    // stations above the lines
    stations.forEach(s => { if (map.hasLayer(s._marker)) s._marker.bringToFront(); });
  }

  function buildLegend() {
    const seen = new Set(), items = [];
    routes.forEach(r => {
      const key = r.mode === 'mainline' ? 'mainline' : r.mode + r.ref;
      if (seen.has(key)) return;
      seen.add(key);
      const label = r.mode === 'mainline' ? 'Main lines (SNCFT)' : lineLabel(r);
      const status = r.line && r.line.status !== 'ACTIVE' ? ` <span class="badge ${esc(r.line.badge)}">${esc(r.line.statusLabel)}</span>` : '';
      items.push(`<span><span class="tm-dot" style="--c:${esc(r.colour)}"></span>${esc(label)}${status}</span>`);
    });
    $('[data-legend]').innerHTML = items.join('');
  }

  // mode chips
  $$('[data-mode]').forEach(chip => chip.addEventListener('click', () => {
    const m = chip.dataset.mode;
    shown[m] = !shown[m];
    chip.classList.toggle('active', shown[m]);
    chip.setAttribute('aria-pressed', shown[m] ? 'true' : 'false');
    if (!map) return;
    redrawLayers();
    if (userPos) showNearest();
    tick();
  }));

  // ==============================================================
  // 3. EVERY SECOND: vehicles, clock, open panels
  // ==============================================================
  function vehicleIcon(r) {
    const txt = shortLabel(r);
    const inner = txt ? esc(txt) : '<svg class="ico"><use href="img/icons.svg#i-transport"/></svg>';
    return L.divIcon({ className: 'tm-veh', html: `<span style="--c:${esc(r.colour)}">${inner}</span>`, iconSize: [24, 24], iconAnchor: [12, 12] });
  }

  function vehiclePopup(trip, v) {
    const r = trip.route, last = trip.stops[trip.stops.length - 1], nextStop = trip.stops[v.next];
    const speed = Math.round(v.speed * 3.6);
    const state = v.atStop !== null && v.speed === 0
      ? `Stopped at <b>${esc(stations[trip.stops[v.atStop].s].name)}</b>`
      : `<b class="tm-speed">${speed} km/h</b>`;
    const toNext = trip.arr[v.next] - v.tau, toEnd = trip.T - v.tau;
    return `<div class="tm-pop">${badge(r)}<p style="margin:6px 0 4px">towards <b>${esc(stations[last.s].name)}</b></p>
      <p style="margin:0">${state}</p>
      <p class="muted" style="margin:4px 0 0">Next stop: ${esc(stations[nextStop.s].name)} · ${minutes(toNext)}<br>
      Terminus at ${hhmm(v.start + trip.T)} (${minutes(toEnd)})</p>
      <small class="muted">Estimated from the timetable</small></div>`;
  }

  function tick() {
    if (!map) return;
    const tod = todSeconds();
    const clock = $('[data-clock]');
    if (clock) clock.textContent = hhmm(tod) + ':' + String(Math.floor(tod) % 60).padStart(2, '0');
    const alive = new Set(), bounds = map.getBounds().pad(0.3);
    routes.forEach(r => {
      if (!visible(r)) return;
      r.trips.forEach(trip => trip.deps.forEach(start => {
        const v = vehicleAt(trip, start, tod);
        if (!v) return;
        const key = r.id + '|' + trip.dir + '|' + start, pos = pointAt(trip, v.d);
        if (!bounds.contains(pos) && !(openVehicle && openVehicle.key === key)) return;   // off screen: not drawn
        alive.add(key);
        let mk = vehicleMarkers.get(key);
        if (!mk) {
          mk = L.marker(pos, { icon: vehicleIcon(r), keyboard: false, zIndexOffset: 500 }).addTo(vehicleLayer);
          mk.bindPopup('', { closeButton: true, autoPan: false });
          mk.on('popupopen', () => {
            openVehicle = { key, trip, start };
            mk.setPopupContent(vehiclePopup(trip, vehicleAt(trip, start, todSeconds()) || v));
            map.panInside(mk.getLatLng(), { paddingTopLeft: [40, 200], paddingBottomRight: [40, 20] });   // room for the popup (once)
          });
          mk.on('popupclose', () => { if (openVehicle && openVehicle.key === key) openVehicle = null; });
          vehicleMarkers.set(key, mk);
        } else {
          mk.setLatLng(pos);
        }
        if (openVehicle && openVehicle.key === key) mk.setPopupContent(vehiclePopup(trip, v));
      }));
    });
    vehicleMarkers.forEach((mk, key) => { if (!alive.has(key)) { vehicleLayer.removeLayer(mk); vehicleMarkers.delete(key); } });
    if (selectedStation !== null) renderArrivals();
    renderPlan();
  }

  // ==============================================================
  // 4. A STATION: next arrivals (speed and distance of the vehicle coming)
  // ==============================================================
  /** Next passages at station si: [{trip, k, start, eta (s), v (vehicle state or null)}] sorted by time */
  function passages(si, tod, perTrip = 2) {
    const out = [];
    routes.forEach(r => {
      if (!visible(r) || !stations[si].routes.includes(routes.indexOf(r))) return;
      r.trips.forEach(trip => {
        const k = trip.stops.findIndex(st => st.s === si);
        if (k < 0 || k === trip.stops.length - 1) return;           // terminus of this direction: no departure from it
        let n = 0;
        for (const start of trip.deps) {
          const at = start + trip.dep[k];
          if (at < tod - 20) continue;
          out.push({ trip, k, start, eta: at - tod, v: vehicleAt(trip, start, tod) });
          if (++n >= perTrip) break;
        }
      });
    });
    return out.sort((a, b) => a.eta - b.eta);
  }

  /** fromMap: the station was clicked on the map (show its card) · otherwise from a list (move the map to it) */
  function selectStation(si, fromMap) {
    selectedStation = si;
    const s = stations[si], card = $('[data-station-card]');
    card.hidden = false;
    $('[data-station-name]', card).textContent = s.name;
    const lines = [...new Map(s.routes.map(ri => net.routes[ri]).map(r => [r.mode + r.ref + (r.mode === 'mainline' ? r.id : ''), r])).values()];
    $('[data-station-lines]', card).innerHTML = lines.map(r => {
      const st = r.line && r.line.status !== 'ACTIVE' ? ` <span class="badge ${esc(r.line.badge)}">${esc(r.line.statusLabel)}</span>` : '';
      const buy = r.line && r.line.bookable ? ` <a class="tm-buy" href="${esc(root.dataset.buyUrl + '&buy=' + r.line.id)}#line-results">Buy a ticket</a>` : '';
      return `<span class="tm-line-row">${badge(r)}${st}${buy}</span>`;
    }).join('');
    renderArrivals();
    if (fromMap) card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    else map.flyTo([s.lat, s.lon], Math.max(map.getZoom(), 14), { duration: .6 });
  }
  $('[data-station-close]').addEventListener('click', () => { selectedStation = null; $('[data-station-card]').hidden = true; });

  function renderArrivals() {
    const box = $('[data-station-arrivals]'), tod = todSeconds(), list = passages(selectedStation, tod).slice(0, 6);
    if (!list.length) {
      const first = Math.min(...Object.values(modes).map(m => m.start));
      box.innerHTML = `<p class="muted" style="font-size:13.5px;margin:10px 0 0">No departure in the coming hours from this station (service from ${hhmm(first * 60)}), or the line is suspended.</p>`;
      return;
    }
    box.innerHTML = list.map(p => {
      const r = p.trip.route, last = stations[p.trip.stops[p.trip.stops.length - 1].s].name;
      let coming;
      if (p.v) {
        const away = p.trip.stops[p.k].d - p.v.d;
        coming = p.v.atStop === p.k ? 'At the platform now'
          : away <= 0 ? 'Leaving'
          : p.v.atStop !== null && p.v.speed === 0 ? `Stopped at ${esc(stations[p.trip.stops[p.v.atStop].s].name)} · ${km(away)} away`
          : `Coming at <b>${Math.round(p.v.speed * 3.6)} km/h</b> · ${km(away)} away`;
      } else {
        coming = `Leaves ${esc(stations[p.trip.stops[0].s].name)} at ${hhmm(p.start)}`;
      }
      return `<div class="list-row tm-arrival"><div class="grow">${badge(r, shortLabel(r) ? lineLabel(r) : 'Train')}
        <h4>towards ${esc(last)}</h4><small>${coming}</small></div>
        <div class="tm-eta"><b>${minutes(p.eta)}</b><small>${hhmm(p.start + p.trip.dep[p.k])}</small></div></div>`;
    }).join('');
  }

  // ==============================================================
  // 5. PLAN A TRIP between two stations (direct lines)
  // ==============================================================
  const planForm = $('[data-plan]'), fromSel = planForm.elements.from, toSel = planForm.elements.to;
  function fillPlanner() {
    const opts = stations.map(s => ({ i: s.i, label: s.name + ' · ' + s._groups.map(g => ({ metro: 'Metro', tgm: 'TGM', rfr: 'RFR', train: 'Train' }[g])).join(', ') }))
      .sort((a, b) => a.label.localeCompare(b.label, 'fr'));
    const html = opts.map(o => `<option value="${o.i}">${esc(o.label)}</option>`).join('');
    fromSel.insertAdjacentHTML('beforeend', html);
    toSel.insertAdjacentHTML('beforeend', html);
  }
  planForm.addEventListener('change', renderPlan);
  // a station the person picks themself: no longer replaced by the nearest one
  planForm.addEventListener('change', e => { if (e.isTrusted && e.target === fromSel) delete fromSel.dataset.auto; });
  $('[data-plan-swap]').addEventListener('click', () => delete fromSel.dataset.auto);
  $('[data-plan-swap]').addEventListener('click', () => { const f = fromSel.value; fromSel.value = toSel.value; toSel.value = f; renderPlan(); });
  $$('[data-plan-set]').forEach(b => b.addEventListener('click', () => {
    if (selectedStation === null) return;
    if (b.dataset.planSet === 'from') delete fromSel.dataset.auto;
    (b.dataset.planSet === 'from' ? fromSel : toSel).value = String(selectedStation);
    renderPlan();
    planForm.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }));

  let planKey = '';
  function renderPlan() {
    const box = $('[data-plan-results]');
    if (!map || fromSel.value === '' || toSel.value === '') { box.innerHTML = ''; planKey = ''; return; }
    const a = +fromSel.value, b = +toSel.value, tod = todSeconds();
    if (a === b) { box.innerHTML = '<p class="muted" style="font-size:13.5px;margin:0">Choose two different stations.</p>'; return; }
    const options = [];
    routes.forEach(r => {
      if (!visible(r)) return;
      r.trips.forEach(trip => {
        const ka = trip.stops.findIndex(st => st.s === a), kb = trip.stops.findIndex(st => st.s === b);
        if (ka < 0 || kb <= ka) return;
        const start = trip.deps.find(s => s + trip.dep[ka] >= tod - 20);
        if (start === undefined) return;
        options.push({ trip, ka, kb, start, board: start + trip.dep[ka], arrive: start + trip.arr[kb], v: vehicleAt(trip, start, tod) });
      });
    });
    if (!options.length) {
      const hub = interchange(a, b);
      box.innerHTML = hub !== null
        ? `<p class="muted" style="font-size:13.5px;margin:0">No direct line between these stations. Change at <b>${esc(stations[hub].name)}</b>: plan the two parts one after the other.</p>`
        : '<p class="muted" style="font-size:13.5px;margin:0">No trip found between these stations right now: no line links them, or the service has ended for today.</p>';
      return;
    }
    options.sort((x, y) => x.arrive - y.arrive);
    box.innerHTML = options.slice(0, 3).map((o, n) => {
      const r = o.trip.route, last = stations[o.trip.stops[o.trip.stops.length - 1].s].name;
      const away = o.v ? o.trip.stops[o.ka].d - o.v.d : null;
      const coming = o.v && away > 0 && o.v.speed === 0 && o.v.atStop !== null ? `Vehicle stopped at ${esc(stations[o.trip.stops[o.v.atStop].s].name)}, ${km(away)} away`
        : o.v && away > 0 ? `Vehicle ${km(away)} away at <b>${Math.round(o.v.speed * 3.6)} km/h</b>`
        : o.v ? 'Vehicle at the platform' : `Leaves ${esc(stations[o.trip.stops[0].s].name)} at ${hhmm(o.start)}`;
      return `<div class="list-row tm-arrival"><div class="grow">${badge(r)}
        <h4>Board at ${hhmm(o.board)} <span class="muted">(${minutes(o.board - tod)})</span></h4>
        <small>towards ${esc(last)} · arrive ${hhmm(o.arrive)} · ${minutes(o.arrive - o.board)} ride, ${o.kb - o.ka} stop${o.kb - o.ka > 1 ? 's' : ''}<br>${coming}</small></div>
        <button class="btn btn-ghost btn-sm" type="button" data-show-option="${n}">Show</button></div>`;
    }).join('');
    $$('[data-show-option]', box).forEach(btn => btn.addEventListener('click', () => {
      const o = options[+btn.dataset.showOption];
      if (o.v) {
        const key = o.trip.route.id + '|' + o.trip.dir + '|' + o.start;
        map.flyTo(pointAt(o.trip, o.v.d), Math.max(map.getZoom(), 14), { duration: .6 });
        setTimeout(() => { tick(); const mk = vehicleMarkers.get(key); if (mk) mk.openPopup(); }, 700);
      } else {
        const s = stations[a]; map.flyTo([s.lat, s.lon], 14, { duration: .6 });
      }
    }));
  }

  /** A station served by a route from a AND by a route to b (one change), or null */
  function interchange(a, b) {
    const fromA = new Set(), toB = new Set();
    routes.forEach(r => r.trips.forEach(trip => {
      const ka = trip.stops.findIndex(st => st.s === a), kb = trip.stops.findIndex(st => st.s === b);
      if (ka >= 0) trip.stops.slice(ka + 1).forEach(st => fromA.add(st.s));
      if (kb > 0) trip.stops.slice(0, kb).forEach(st => toB.add(st.s));
    }));
    for (const s of fromA) if (toB.has(s)) return s;
    return null;
  }

  // ==============================================================
  // 6. GPS: where am I, and the closest stations
  // ==============================================================
  const nearBox = $('[data-near]');
  const nearMsg = (html) => { nearBox.innerHTML = html; };

  $$('[data-locate]').forEach(btn => btn.addEventListener('click', locate));
  function locate() {
    if (!map) return;
    if (!('geolocation' in navigator) || !window.isSecureContext) {
      pickByClick = true;
      nearMsg('<p class="muted" style="font-size:13.5px;margin:0">Location is not available here (it needs https or localhost). <b>Click the map</b> where you are instead.</p>');
      return;
    }
    nearMsg('<p class="muted" style="font-size:13.5px;margin:0">Looking for your position…</p>');
    if (watchId !== null) navigator.geolocation.clearWatch(watchId);
    manualPos = false; bestFix = null;
    // maximumAge 0: never an old cached position; the watch keeps refining while the GPS warms up
    watchId = navigator.geolocation.watchPosition(onFix,
      err => {
        if (userPos) return;   // a later timeout once a position is shown: keep it
        pickByClick = true;
        nearMsg(`<p class="muted" style="font-size:13.5px;margin:0">${err.code === 1 ? 'Location refused.' : 'Your position could not be found.'}
          Allow the location in your browser, or <b>click the map</b> where you are.</p>`);
      },
      { enableHighAccuracy: true, maximumAge: 0, timeout: 20000 });
  }

  /* A computer has no GPS chip: the browser then guesses from the Wi-Fi / IP address, often kilometres away.
     Keep the most precise fix, say how precise it is, and let the person correct it (drag the dot or click the map). */
  const ROUGH_M = 250;
  let bestFix = null, manualPos = false;
  function onFix(p) {
    if (manualPos) return;                      // the person placed themself: the device does not move them back
    const c = p.coords, now = Date.now();
    if (bestFix && c.accuracy > bestFix.acc && now - bestFix.t < 30000) return;   // a coarser fix does not replace a precise recent one
    const refit = !bestFix || (bestFix.acc > ROUGH_M && c.accuracy <= ROUGH_M);
    bestFix = { acc: c.accuracy, t: now };
    setUser(c.latitude, c.longitude, c.accuracy, refit);
  }

  function setUser(lat, lon, accuracy, fit, manual) {
    if (manual) {
      manualPos = true; bestFix = null;
      if (watchId !== null) { navigator.geolocation.clearWatch(watchId); watchId = null; }
    }
    userPos = { lat, lon, acc: manual ? 0 : accuracy };
    pickByClick = manual || accuracy > ROUGH_M;   // a rough position can be corrected by clicking the map
    if (!userMarker) {
      userCircle = L.circle([lat, lon], { radius: accuracy || 0, color: '#2F6FDB', weight: 1, fillOpacity: .08, interactive: false }).addTo(map);
      userMarker = L.marker([lat, lon], { draggable: true, zIndexOffset: 600, keyboard: false,
        icon: L.divIcon({ className: 'tm-me', html: '<span></span>', iconSize: [22, 22], iconAnchor: [11, 11] }) })
        .bindTooltip('You are here (drag to correct)').addTo(map);
      userMarker.on('dragend', () => { const ll = userMarker.getLatLng(); setUser(ll.lat, ll.lng, 0, false, true); });
    } else {
      userMarker.setLatLng([lat, lon]); userCircle.setLatLng([lat, lon]);
    }
    userCircle.setRadius(manual ? 0 : accuracy || 0);
    const badge = $('[data-near-badge]');
    badge.hidden = false;
    badge.textContent = manual ? 'Set by you' : accuracy > ROUGH_M ? `± ${km(accuracy)}` : 'GPS';
    showNearest(fit);
  }

  function showNearest(fit) {
    nearLayer.clearLayers();
    const list = stations.filter(s => s._groups.some(g => shown[g]))
      .map(s => ({ s, d: meters(userPos.lat, userPos.lon, s.lat, s.lon) }))
      .sort((x, y) => x.d - y.d).slice(0, 3);
    if (!list.length) { nearMsg('<p class="muted" style="font-size:13.5px;margin:0">Turn on a mode above to see the stations near you.</p>'); return; }
    list.forEach((n, idx) => {
      L.marker([n.s.lat, n.s.lon], { icon: L.divIcon({ className: 'tm-near', html: `<span>${idx + 1}</span>`, iconSize: [30, 30], iconAnchor: [15, 15] }), zIndexOffset: 400 })
        .bindTooltip(esc(n.s.name)).on('click', () => selectStation(n.s.i, true)).addTo(nearLayer);
    });
    const far = list[0].d > 30000;
    const rough = !manualPos && userPos.acc > ROUGH_M
      ? `<p class="alert alert-warn tm-rough"><svg class="ico ico-sm"><use href="img/icons.svg#i-locate"/></svg><span>Your device only gives an <b>approximate position (± ${km(userPos.acc)})</b>: computers have no GPS and guess from the Wi-Fi or internet connection. <b>Drag the blue dot</b> or <b>click the map</b> where you really are.</span></p>`
      : manualPos ? `<p class="muted" style="font-size:13px;margin:0 0 6px">Position set by you. <button class="link-btn" type="button" data-locate>Use my location again</button></p>` : '';
    nearMsg(rough + (far ? `<p class="muted" style="font-size:13px;margin:0 0 6px">You seem far from the rail network.</p>` : '') + list.map((n, idx) => `
      <div class="list-row tm-near-row">
        <span class="tm-rank">${idx + 1}</span>
        <div class="grow"><h4>${esc(n.s.name)}</h4><small>${km(n.d)}${n.d < 5000 ? ' · ' + Math.max(1, Math.round(n.d / WALK_M_PER_MIN)) + ' min walk' : ''} · ${n.s._groups.map(g => ({ metro: 'Metro', tgm: 'TGM', rfr: 'RFR', train: 'Train' }[g])).join(', ')}</small></div>
        <button class="btn btn-ghost btn-sm" type="button" data-near-station="${n.s.i}">Departures</button>
      </div>`).join(''));
    $$('[data-near-station]', nearBox).forEach(b => b.addEventListener('click', () => selectStation(+b.dataset.nearStation, false)));
    $$('[data-locate]', nearBox).forEach(b => b.addEventListener('click', locate));
    // the planner's "From" follows the position until the person picks a station themself
    if (fromSel.value === '' || fromSel.dataset.auto === '1') {
      if (fromSel.value !== String(list[0].s.i)) { fromSel.value = String(list[0].s.i); renderPlan(); }
      fromSel.dataset.auto = '1';
    }
    if (fit) {
      const b = L.latLngBounds([[userPos.lat, userPos.lon], ...list.map(n => [n.s.lat, n.s.lon])]);
      if (userPos.acc > ROUGH_M) b.extend(userCircle.getBounds());   // a rough position: show the whole area it may be in
      map.fitBounds(b.pad(0.3), { maxZoom: 15 });
    }
  }

})();
