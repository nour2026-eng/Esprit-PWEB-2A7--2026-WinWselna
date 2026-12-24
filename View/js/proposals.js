/* View/js/proposals.js — votes without reloading the page (the forms also work without JavaScript). */
(() => {
  const { $, toast } = WW;
  document.addEventListener('submit', async e => {
    const f = e.target; if (!f.matches('[data-vote]')) return;
    e.preventDefault();
    const btn = $('button', f), card = f.closest('.evp');
    btn.disabled = true;
    let r = null;
    try { r = await (await fetch(f.action, { method: 'POST', body: new FormData(f), credentials: 'same-origin', headers: { Accept: 'application/json' } })).json(); } catch (x) { /* offline */ }
    btn.disabled = false;
    if (!r || !r.ok) return toast((r && r.error) || 'Your vote could not be saved. Please try again.', 'bad');
    const on = r.voted;
    f.elements.on.value = on ? 0 : 1; btn.setAttribute('aria-pressed', on);
    btn.innerHTML = WW.icon(on ? 'check' : 'up', 'ico ico-sm') + `<span>${on ? 'Voted' : 'Vote'}</span>`;
    $('[data-votes]', card).textContent = r.votes;
    $('.progress>i', card).style.setProperty('--v', Math.min(100, Math.round(r.votes / +f.dataset.goal * 100)) + '%');
    if (r.closed) { btn.disabled = true; toast('Enough votes! The administration will now decide.'); } else toast(on ? 'Thank you, your vote is counted.' : 'Your vote was withdrawn.');
  });
  const box = $('details#propose'), open = () => { if (box && location.hash === '#propose') { box.open = true; box.scrollIntoView({ block: 'start' }); } };
  addEventListener('hashchange', open); open();
})();
