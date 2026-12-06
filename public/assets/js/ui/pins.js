// Pin / unpin sidebar rows. The server re-renders the sidebar (pinned rows move to the top), so after the request we
// reload and play a one-time pop on the row that was just pinned.
const KEY = 'ph-pinned';
document.addEventListener('submit', async e => {
  const f = e.target.closest('form[data-pin]');
  if (!f) return;
  e.preventDefault();
  const href = f.querySelector('[name=href]').value;
  const wasPinned = f.querySelector('.pin-btn').getAttribute('aria-pressed') === 'true';
  try {
    const res = await fetch(f.action, { method: 'POST', body: new URLSearchParams(new FormData(f)), headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    if (!res.ok) { const j = await res.json().catch(() => ({})); (await import('./toast.js')).toast(j.error || 'Could not pin that item.', 'error'); return; }
    if (!wasPinned) sessionStorage.setItem(KEY, href);
    location.reload();
  } catch { f.submit(); }
});
const just = sessionStorage.getItem(KEY);
if (just) {
  sessionStorage.removeItem(KEY);
  const a = [...document.querySelectorAll('.nav-link')].find(x => x.getAttribute('href') === just);
  if (a && !matchMedia('(prefers-reduced-motion: reduce)').matches) { a.classList.add('pin-pop'); a.addEventListener('animationend', () => a.classList.remove('pin-pop'), { once: true }); }
}
