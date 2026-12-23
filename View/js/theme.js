/* View/js/theme.js — light / dark mode, website and back office.
   Loaded in <head> WITHOUT defer: the mode is set before the page is painted, so a dark page never flashes white
   (the Content-Security-Policy forbids inline scripts, hence a file). The choice is kept in localStorage ('ww-theme').
   The colours themselves are the variables at the top of css/common.css. Event for the scripts that draw: ww:theme. */
(() => {
  const root = document.documentElement, KEY = 'ww-theme';
  const read = (box, k) => { try { return box.getItem(k); } catch (e) { return null; } };          // private mode
  const write = (box, k, v) => { try { box.setItem(k, v); } catch (e) { /* private mode */ } };
  const apply = mode => {
    root.dataset.theme = mode;
    document.querySelectorAll('[data-theme-toggle]').forEach(b => b.setAttribute('aria-pressed', mode === 'dark'));
  };
  apply(read(localStorage, KEY) === 'dark' ? 'dark' : 'light');
  /* less motion: the choice of the system, unless the visitor pressed "Play the animations" ('ww-motion') */
  const less = matchMedia('(prefers-reduced-motion: reduce)').matches, play = read(localStorage, 'ww-motion') === 'on';
  root.classList.toggle('calm', less && !play); root.classList.toggle('motion-on', less && play);
  document.addEventListener('click', e => { const m = e.target.closest('[data-motion]'); if (m) { write(localStorage, 'ww-motion', m.dataset.motion); scrollTo(0, 0); location.reload(); } });
  /* the loading screen is only for the first page of the visit */
  if (read(sessionStorage, 'ww-seen')) root.classList.add('seen');
  write(sessionStorage, 'ww-seen', '1');

  document.addEventListener('DOMContentLoaded', () => apply(root.dataset.theme));
  document.addEventListener('click', e => {
    const b = e.target.closest('[data-theme-toggle]');
    if (!b) return;
    const mode = root.dataset.theme === 'dark' ? 'light' : 'dark', set = () => { apply(mode); window.dispatchEvent(new CustomEvent('ww:theme', { detail: mode })); };
    write(localStorage, KEY, mode);
    if (!document.startViewTransition || root.classList.contains('calm')) return set();
    /* the new colours open in a disc that starts at the button */
    const r = b.getBoundingClientRect();
    root.style.setProperty('--tx', r.left + r.width / 2 + 'px'); root.style.setProperty('--ty', r.top + r.height / 2 + 'px');
    root.classList.add('theme-fx');
    document.startViewTransition(set).finished.finally(() => root.classList.remove('theme-fx'));
  });
  /* the same choice in the other open tabs */
  addEventListener('storage', e => { if (e.key === KEY && e.newValue) apply(e.newValue); });
})();
