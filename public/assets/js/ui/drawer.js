// Drawers: any [data-drawer] link opens its page content in a side panel. They stack (up to three, older ones peek out to the
// left), resize by dragging the left edge (or with the arrow keys on it), and Esc closes the top one.
import { labelTables } from './tables.js';

const MAX = 3, MIN_W = 22 * 16, KEY = 'ph-drawer-w';
const stack = [];
let scrim, opener = new WeakMap();

const width = () => Math.min(parseInt(localStorage.getItem(KEY) || '', 10) || 32 * 16, innerWidth);
const setWidth = (el, px) => {
  const w = Math.max(MIN_W, Math.min(px, innerWidth * 0.9));
  el.style.setProperty('--w', w + 'px');
  localStorage.setItem(KEY, String(Math.round(w)));
};

function layout() {
  stack.forEach((d, i) => {
    d.style.setProperty('--depth', String(stack.length - 1 - i));
    d.style.setProperty('--i', String(i));
    d.classList.toggle('covered', i < stack.length - 1);
  });
  if (!stack.length && scrim) { scrim.classList.remove('open'); const s = scrim; scrim = null; setTimeout(() => s.remove(), 260); }
}

function close(d = stack[stack.length - 1]) {
  if (!d) return;
  stack.splice(stack.indexOf(d), 1);
  d.classList.remove('open');
  setTimeout(() => d.remove(), 340);
  layout();
  opener.get(d)?.focus?.();
}

export async function openDrawer(url, title, from) {
  if (stack.length >= MAX) close(stack[0] === stack[stack.length - 1] ? undefined : stack[stack.length - 1]);
  if (!scrim) {
    scrim = document.createElement('div'); scrim.className = 'drawer-scrim';
    scrim.addEventListener('click', () => close());
    document.body.append(scrim); requestAnimationFrame(() => scrim?.classList.add('open'));
  }
  const d = document.createElement('aside');
  d.className = 'drawer'; d.setAttribute('role', 'dialog'); d.setAttribute('aria-label', title || 'Details');
  d.innerHTML = '<div class="drawer-grip" role="separator" aria-orientation="vertical" aria-label="Resize panel" tabindex="0"></div>' +
    '<header class="drawer-head"><h2></h2><button class="btn btn-ghost btn-icon" type="button" aria-label="Close panel" data-drawer-close>' +
    '<svg class="i size-5" aria-hidden="true"><use href="/assets/icons.svg#i-dismiss"></use></svg></button></header><div class="drawer-body"><p class="muted">Loading…</p></div>';
  d.querySelector('h2').textContent = title || 'Details';
  setWidth(d, width());
  opener.set(d, from);
  document.body.append(d);
  stack.push(d); layout();
  requestAnimationFrame(() => d.classList.add('open'));
  d.querySelector('[data-drawer-close]').focus();

  const grip = d.querySelector('.drawer-grip');
  grip.addEventListener('pointerdown', e => {
    grip.setPointerCapture(e.pointerId); d.classList.add('resizing');
    const move = ev => setWidth(d, innerWidth - ev.clientX - parseFloat(getComputedStyle(d).right || '0'));
    const up = () => { d.classList.remove('resizing'); grip.removeEventListener('pointermove', move); grip.removeEventListener('pointerup', up); };
    grip.addEventListener('pointermove', move); grip.addEventListener('pointerup', up);
  });
  grip.addEventListener('keydown', e => {
    if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') { e.preventDefault(); setWidth(d, d.offsetWidth + (e.key === 'ArrowLeft' ? 24 : -24)); }
  });

  try {
    const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Drawer': '1' } });
    const body = d.querySelector('.drawer-body');
    if (!res.ok) { body.innerHTML = '<p class="muted">This could not be opened (you may not have access).</p>'; return; }
    body.innerHTML = await res.text();
    body.querySelector('h1')?.remove();           // the drawer header already carries the title
    labelTables(body);
  } catch { d.querySelector('.drawer-body').innerHTML = '<p class="muted">Network error.</p>'; }
}

document.addEventListener('click', e => {
  const x = e.target.closest('[data-drawer-close]');
  if (x) { close(x.closest('.drawer')); return; }
  const a = e.target.closest('[data-drawer]');
  if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
  e.preventDefault();
  openDrawer(a.getAttribute('href') || a.dataset.drawer, a.dataset.title || a.getAttribute('aria-label') || a.textContent.trim(), a);
});
document.addEventListener('keydown', e => { if (e.key === 'Escape' && stack.length && !document.querySelector('dialog[open]')) close(); });
