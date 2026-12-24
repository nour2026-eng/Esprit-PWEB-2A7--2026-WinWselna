/* View/js/geo-picker.js — choose the place of an event on a map (back office form + citizen proposals).
   A click (or a drag of the marker) fills latitude / longitude, then the server gives the governorate and the address.
   Works in the CRUD modal too: the marker follows the row being edited (event ww:crud-open). Leaflet 1.9.4 + OpenStreetMap. */
(() => {
  document.querySelectorAll('[data-geo-picker]').forEach(box => {
    const form = box.closest('form'), f = form.elements, hint = box.querySelector('[data-geo-hint]');
    const centres = JSON.parse(box.dataset.centres), firstHint = hint.textContent;
    if (!window.L) { hint.textContent = 'The map could not load. Check the internet connection and reload the page.'; return; }
    const BOUNDS = L.latLngBounds([30.2, 7.5], [37.6, 11.6]);
    const map = L.map(box.querySelector('[data-geo-map]'), { minZoom: 5, maxBounds: BOUNDS.pad(.4) }).fitBounds(BOUNDS);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors' }).addTo(map);
    const icon = L.divIcon({ className: 'evm-pin s-free', html: '<span></span>', iconSize: [30, 38], iconAnchor: [15, 36] });
    let marker = null, asked = 0, autoPlace = '';

    const put = (lat, lon) => {
      if (!marker) {
        marker = L.marker([lat, lon], { draggable: true, icon }).addTo(map);
        marker.on('dragend', () => { const p = marker.getLatLng(); choose(p.lat, p.lng); });
      } else marker.setLatLng([lat, lon]);
    };
    async function choose(lat, lon) {
      if (!BOUNDS.contains([lat, lon])) { WW.toast('This point is outside Tunisia.', 'bad'); if (f.latitude.value) put(+f.latitude.value, +f.longitude.value); return; }
      put(lat, lon);
      f.latitude.value = lat.toFixed(6); f.longitude.value = lon.toFixed(6);
      WW.validateField(f.latitude); box.closest('.field').classList.remove('has-error');
      const turn = ++asked;
      hint.textContent = 'Looking for the address…';
      let j = {};
      try {
        const r = await fetch(box.dataset.url, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ csrf_token: box.dataset.csrf, latitude: f.latitude.value, longitude: f.longitude.value, governorate: '' }) });
        j = await r.json();
      } catch (e) { /* offline: the citizen chooses the governorate himself */ }
      if (turn !== asked) return;                                     // another point was chosen meanwhile
      if (j.error) {                                                  // Algeria or Libya: refused
        WW.toast(j.error, 'bad'); f.latitude.value = f.longitude.value = ''; marker.remove(); marker = null; hint.textContent = firstHint; return;
      }
      if (j.governorate) { f.governorate.value = j.governorate; WW.validateField(f.governorate); }
      if (j.place && (!f.place.value.trim() || f.place.value === autoPlace)) { f.place.value = autoPlace = j.place; WW.validateField(f.place); }
      hint.textContent = j.governorate ? 'Position saved. Check the governorate and the name of the place.' : 'Position saved. Choose the governorate and write the name of the place.';
    }
    map.on('click', e => choose(e.latlng.lat, e.latlng.lng));
    f.governorate.addEventListener('change', () => { const c = centres[f.governorate.value]; if (c && !f.latitude.value) map.setView(c, 11); });

    const sync = () => {
      map.invalidateSize(); asked++; autoPlace = ''; hint.textContent = firstHint;
      if (f.latitude.value && f.longitude.value) { put(+f.latitude.value, +f.longitude.value); map.setView([+f.latitude.value, +f.longitude.value], 14); }
      else { if (marker) { marker.remove(); marker = null; } map.fitBounds(BOUNDS); }
    };
    const modal = box.closest('.modal'), details = box.closest('details');
    if (modal) modal.addEventListener('ww:crud-open', () => setTimeout(sync, 260));       // once the modal has its size
    if (details) details.addEventListener('toggle', () => { if (details.open) sync(); });
    setTimeout(sync, 260);
  });
})();
