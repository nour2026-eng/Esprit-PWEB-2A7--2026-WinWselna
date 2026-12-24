/* View/js/events-map.js — map of the events (View/frontoffice/events-map.php). Leaflet 1.9.4 + OpenStreetMap.
   One marker per card (green = places free, orange = full, grey = closed); "Near me" (GPS) or a governorate:
   only the events within the chosen distance stay, the closest first. The position never leaves the browser. */
(() => {
  const box = document.querySelector('[data-evm-map]');
  if (!box) return;
  const { $, $$, toast } = WW;
  const cards = $$('[data-ev]'), tools = $('[data-evm-tools]'), list = $('[data-evm-list]'), empty = $('[data-evm-empty]');
  const near = $('[data-near]', tools), gov = $('[data-gov]', tools), radius = $('[data-radius]', tools), reset = $('[data-evm-reset]', tools), count = $('[data-evm-count]', tools);
  const TUNISIA = [[30.2, 7.5], [37.6, 11.6]];
  const meters = (a, b, c, d) => { const r = Math.PI / 180, h = Math.sin((c - a) * r / 2) ** 2 + Math.cos(a * r) * Math.cos(c * r) * Math.sin((d - b) * r / 2) ** 2; return 12742000 * Math.asin(Math.sqrt(h)); };
  const km = m => m < 1000 ? Math.round(m / 10) * 10 + ' m' : (m / 1000).toFixed(m < 10000 ? 1 : 0) + ' km';
  let map = null, me = null, circle = null, origin = null, distance = 25;
  const markers = new Map();

  if (!window.L) box.innerHTML = '<p class="muted" style="padding:24px">The map could not load. The list still works.</p>';
  else {
    map = L.map(box, { scrollWheelZoom: false }).fitBounds(TUNISIA);
    map.on('focus', () => map.scrollWheelZoom.enable()); map.on('blur', () => map.scrollWheelZoom.disable());
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors' }).addTo(map);
    cards.forEach(c => {
      const m = L.marker([+c.dataset.lat, +c.dataset.lon], {
        icon: L.divIcon({ className: 'evm-pin s-' + c.dataset.state, html: `<span>${c.dataset.icon}</span>`, iconSize: [30, 38], iconAnchor: [15, 36], popupAnchor: [0, -32] }),
        title: $('h3', c).textContent.trim(), alt: $('h3', c).textContent.trim() }).addTo(map);
      m.bindPopup(() => { const n = $('.evm-body', c).cloneNode(true); n.classList.add('evm-pop'); return n; }, { minWidth: 220, maxWidth: 280 });   // the translated card
      m.on('popupopen', () => { cards.forEach(x => x.classList.toggle('is-on', x === c)); });
      m.on('popupclose', () => c.classList.remove('is-on'));
      markers.set(c, m);
    });
    fit(cards);
  }
  function fit(shown) {
    if (!map) return;
    const pts = shown.map(c => [+c.dataset.lat, +c.dataset.lon]);
    if (origin) return map.fitBounds(L.latLng(origin.lat, origin.lon).toBounds(distance * 2000), { padding: [10, 10] });
    pts.length ? map.fitBounds(pts, { padding: [40, 40], maxZoom: 13 }) : map.fitBounds(TUNISIA);
  }

  function apply() {
    const shown = [];
    cards.forEach(c => {
      const m = origin ? meters(origin.lat, origin.lon, +c.dataset.lat, +c.dataset.lon) : 0, tag = $('[data-distance]', c);
      // a governorate keeps all its own events, even those far from its main town
      const ok = !origin || m <= distance * 1000 || (origin.gov && c.dataset.governorate === origin.gov);
      c.hidden = !ok; c._m = m; tag.hidden = !origin; if (origin) tag.textContent = km(m);
      if (map) ok ? markers.get(c).addTo(map) : markers.get(c).remove();
      if (ok) shown.push(c);
    });
    [...cards].sort((a, b) => origin ? a._m - b._m : cards.indexOf(a) - cards.indexOf(b)).forEach(c => list.insertBefore(c, empty));
    empty.hidden = shown.length > 0; reset.hidden = !origin; radius.hidden = !origin;
    count.textContent = shown.length + ' events';
    if (map) {
      if (circle) circle.remove(); if (me) me.remove(); circle = me = null;
      if (origin) {
        circle = L.circle([origin.lat, origin.lon], { radius: distance * 1000, color: '#7B5CFF', weight: 1.5, fillOpacity: .06, interactive: false }).addTo(map);
        if (!origin.gov) me = L.marker([origin.lat, origin.lon], { icon: L.divIcon({ className: 'tm-me', html: '<span></span>', iconSize: [22, 22] }), interactive: false }).addTo(map);
      }
    }
    fit(shown);
  }

  near.addEventListener('click', () => {
    if (!navigator.geolocation) return toast('Your browser cannot give your position: choose a governorate.', 'bad');
    near.disabled = true;
    navigator.geolocation.getCurrentPosition(p => {
      near.disabled = false;
      const { latitude: lat, longitude: lon } = p.coords;
      if (lat < 30.2 || lat > 37.6 || lon < 7.5 || lon > 11.6) return toast('You seem to be outside Tunisia: choose a governorate.', 'bad');
      gov.value = ''; origin = { lat, lon }; apply();
    }, () => { near.disabled = false; toast('Position refused or not found: choose a governorate instead.', 'bad'); gov.focus(); }, { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 });
  });
  gov.addEventListener('change', () => { const o = gov.selectedOptions[0]; origin = gov.value ? { lat: +o.dataset.lat, lon: +o.dataset.lon, gov: gov.value } : null; apply(); });
  radius.addEventListener('click', e => {
    const b = e.target.closest('[data-km]'); if (!b) return;
    distance = +b.dataset.km; $$('[data-km]', radius).forEach(x => { x.classList.toggle('active', x === b); x.setAttribute('aria-pressed', x === b); }); apply();
  });
  reset.addEventListener('click', () => { gov.value = ''; origin = null; apply(); });
  list.addEventListener('click', e => {
    const b = e.target.closest('[data-show]'); if (!b || !map) return;
    const c = b.closest('[data-ev]'); map.setView([+c.dataset.lat, +c.dataset.lon], 15); markers.get(c).openPopup();
    if (matchMedia('(max-width:900px)').matches) box.scrollIntoView({ behavior: 'smooth', block: 'center' });
  });
})();
