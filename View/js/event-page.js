/* View/js/event-page.js — small map of the place of an event (Leaflet 1.9.4 + OpenStreetMap). */
(() => {
  const box = document.querySelector('[data-mini-map]');
  if (!box) return;
  if (!window.L) { box.remove(); return; }
  const at = [+box.dataset.lat, +box.dataset.lon], map = L.map(box, { scrollWheelZoom: false }).setView(at, 14);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors' }).addTo(map);
  L.marker(at, { interactive: false, keyboard: false, icon: L.divIcon({ className: 'evm-pin s-free', html: '<span></span>', iconSize: [30, 38], iconAnchor: [15, 36] }) }).addTo(map);
})();
