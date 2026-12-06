// Theme / accent / sidebar prefs: stored in a cookie the server whitelists and renders into <html data-*>.
const root = document.documentElement;
const KEYS = ['theme', 'accent', 'nav'];

export function savePref(key, value) {
  const cur = {};
  KEYS.forEach(k => { if (root.dataset[k]) cur[k] = root.dataset[k]; });
  if (value === null || value === 'system' || value === 'default') delete cur[key]; else cur[key] = value;
  if (value === null || value === 'system' || value === 'default') delete root.dataset[key]; else root.dataset[key] = value;
  const body = new URLSearchParams(cur).toString();
  document.cookie = 'ph_prefs=' + encodeURIComponent(body) + '; path=/; max-age=31536000; SameSite=Lax';
}

const menu = document.getElementById('appearance-menu');
const trigger = document.querySelector('[data-appearance]');
if (menu && trigger) {
  const sync = () => {
    menu.querySelectorAll('[data-theme-set]').forEach(b => b.setAttribute('aria-pressed', String((root.dataset.theme || 'system') === b.dataset.themeSet)));
    menu.querySelectorAll('[data-accent]').forEach(b => b.setAttribute('aria-pressed', String((root.dataset.accent || 'default') === b.dataset.accent)));
  };
  const close = () => { menu.hidden = true; trigger.setAttribute('aria-expanded', 'false'); };
  trigger.addEventListener('click', () => {
    if (!menu.hidden) return close();
    menu.hidden = false; trigger.setAttribute('aria-expanded', 'true'); sync();
    const r = trigger.getBoundingClientRect();
    const w = menu.offsetWidth, h = menu.offsetHeight;
    menu.style.left = Math.max(8, Math.min(r.left, innerWidth - w - 8)) + 'px';
    menu.style.top = Math.max(8, r.top - h - 8 > 8 ? r.top - h - 8 : r.bottom + 8) + 'px';
    menu.classList.remove('cx-pop'); void menu.offsetWidth; menu.classList.add('cx-pop');
  });
  menu.addEventListener('click', e => {
    const t = e.target.closest('[data-theme-set]'), a = e.target.closest('[data-accent]');
    if (t) savePref('theme', t.dataset.themeSet);
    if (a) savePref('accent', a.dataset.accent);
    sync();
  });
  document.addEventListener('click', e => { if (!menu.hidden && !menu.contains(e.target) && !trigger.contains(e.target)) close(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !menu.hidden) { close(); trigger.focus(); } });
}
