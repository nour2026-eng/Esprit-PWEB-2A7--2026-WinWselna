/* View/js/events-calendar.js — month / week / list view of the events (FullCalendar 6). Data: the hidden list of the page. */
(() => {
  const box = document.querySelector('[data-calendar]'), src = document.querySelector('[data-calendar-events]');
  if (!box) return;
  if (!window.FullCalendar) { box.innerHTML = '<p class="muted">The calendar could not load. Check the internet connection and reload the page.</p>'; return; }
  const lang = document.documentElement.lang, t = s => window.WWLang ? WWLang.t(s) : s, small = matchMedia('(max-width:700px)');
  const events = () => [...src.children].map(li => ({
    id: li.dataset.id, title: (li.dataset.icon ? li.dataset.icon + ' ' : '') + li.textContent.trim(), start: li.dataset.start, end: li.dataset.end, url: li.dataset.url,
    classNames: ['evc-ev', 't-' + li.dataset.type, ...(li.dataset.mine ? ['is-mine'] : [])],
  }));
  const start = () => {
    const calendar = new FullCalendar.Calendar(box, {
      initialView: small.matches ? 'listMonth' : 'dayGridMonth', locale: { en: 'en-GB', fr: 'fr-TN', ar: 'ar-TN' }[lang] || 'en-GB', direction: document.documentElement.dir || 'ltr',
      firstDay: 1, height: 'auto', nowIndicator: true, navLinks: false, dayMaxEvents: 3, slotMinTime: '07:00:00', slotMaxTime: '23:00:00', allDaySlot: false,
      eventTimeFormat: { hour: '2-digit', minute: '2-digit', hour12: false }, slotLabelFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
      headerToolbar: { start: 'prev,next today', center: 'title', end: 'dayGridMonth,timeGridWeek,listMonth' },
      buttonText: { today: t('Today'), month: t('Month'), week: t('Week'), list: t('List') }, noEventsContent: t('No event in this period'), moreLinkContent: a => '+' + a.num,
      buttonHints: { prev: t('Previous'), next: t('Next') }, eventDisplay: 'block', events: (info, ok) => ok(events()),
    });
    calendar.render();
    new MutationObserver(() => calendar.refetchEvents()).observe(src, { childList: true, subtree: true, characterData: true });   // titles translated a moment later
  };
  // js/i18n.js is a deferred script: it is ready before DOMContentLoaded
  document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
})();
