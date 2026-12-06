// Appearance prefs. The html data-* attributes are the source of truth in the page; they are mirrored to a cookie (instant,
// read by the server on the next page) and saved to the account (so they follow the person to other browsers).
const root = document.documentElement;
const KEYS = ['theme', 'palette', 'accent', 'font', 'text', 'density', 'corners', 'icons', 'motion', 'nav'];
const csrf = () => document.querySelector('meta[name=csrf]')?.content || '';
let timer;

function current() {
  const cur = {};
  KEYS.forEach(k => { if (root.dataset[k]) cur[k] = root.dataset[k]; });
  return cur;
}

function persist() {
  const cur = current();
  document.cookie = 'ph_prefs=' + encodeURIComponent(new URLSearchParams(cur).toString()) + '; path=/; max-age=31536000; SameSite=Lax';
  clearTimeout(timer);
  const state = document.getElementById('save-state');
  if (state) state.textContent = 'Saving…';
  timer = setTimeout(async () => {
    try {
      const body = new URLSearchParams(cur);
      KEYS.forEach(k => { if (!(k in cur)) body.set(k, ''); }); // empty = back to default
      body.set('_csrf', csrf());
      const res = await fetch('/account/appearance', { method: 'POST', body, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      if (state) state.textContent = res.ok ? 'Saved' : 'Could not save to your account (kept on this browser)';
    } catch { if (state) state.textContent = 'Offline: kept on this browser'; }
  }, 350);
}

const isDefault = v => v === null || v === '' || v === 'system' || v === 'default';

export function savePref(key, value) {
  if (isDefault(value)) delete root.dataset[key]; else root.dataset[key] = value;
  if (key === 'icons') applyIcons();
  persist();
}

// "Menu icons: Filled" applies to every row at once; the selected row is always filled.
function applyIcons() {
  const filled = root.dataset.icons === 'filled';
  document.querySelectorAll('.nav-link').forEach(a => {
    const use = a.querySelector('use'); if (!use) return;
    const base = use.getAttribute('href').replace(/-filled$/, '');
    use.setAttribute('href', filled || a.hasAttribute('aria-current') ? base + '-filled' : base);
  });
}

// Quick menu (theme + accent) in the sidebar footer.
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

// Appearance screen: every radio applies live and saves.
const form = document.querySelector('form[data-autosave]');
form?.addEventListener('change', e => {
  const r = e.target.closest('input[type=radio]');
  if (r) savePref(r.name, r.value);
});
// "Reset" posts normally (the server clears the stored prefs and the cookie), so no JS needed for it.
