// Sidebar: collapse (desktop), slide-in panel (phone), and the gliding active highlight.
import { savePref } from './prefs.js';

const root = document.documentElement;
const nav = document.querySelector('.nav');
const mq = matchMedia('(max-width: 767.98px)');

// Gliding highlight: one element that moves to the active row.
if (nav) {
  const glide = document.createElement('div');
  glide.className = 'nav-glide';
  nav.prepend(glide);
  const move = (instant) => {
    const a = nav.querySelector('.nav-link[aria-current="page"]');
    if (!a) { glide.classList.remove('ready'); return; }
    if (instant) glide.style.transition = 'none';
    // Rows sit inside .nav-row wrappers, so measure against the nav instead of trusting offsetTop.
    const y = a.getBoundingClientRect().top - nav.getBoundingClientRect().top + nav.scrollTop;
    glide.style.setProperty('--glide-y', y + 'px');
    glide.style.height = a.offsetHeight + 'px';
    glide.classList.add('ready');
    if (instant) { glide.offsetHeight; glide.style.transition = ''; }
  };
  requestAnimationFrame(() => move(true));
  addEventListener('resize', () => move(true));
  new ResizeObserver(() => move(true)).observe(nav);
  nav.querySelector('[aria-current="page"]')?.classList.add('just-active');
  // Hovering gives feedback, but the highlight only follows navigation (a full page load).
  root.addEventListener('transitionend', e => { if (e.target.matches('.sidebar')) move(true); });
}

function setOpen(open) {
  if (open) root.setAttribute('data-nav-open', ''); else root.removeAttribute('data-nav-open');
  document.querySelectorAll('[data-nav-toggle]').forEach(b => b.setAttribute('aria-expanded', String(open)));
}
document.addEventListener('click', e => {
  if (e.target.closest('[data-nav-toggle]')) setOpen(!root.hasAttribute('data-nav-open'));
  else if (e.target.closest('.scrim')) setOpen(false);
  else if (e.target.closest('[data-nav-collapse]')) {
    const collapsed = root.dataset.nav === 'collapsed';
    if (collapsed) delete root.dataset.nav; else root.dataset.nav = 'collapsed';
    savePref('nav', collapsed ? null : 'collapsed');
  }
});
document.addEventListener('keydown', e => { if (e.key === 'Escape') setOpen(false); });
mq.addEventListener('change', () => setOpen(false));

// Swipe left on the open panel to close it.
let x0 = null;
const side = document.querySelector('.sidebar');
side?.addEventListener('touchstart', e => { x0 = e.touches[0].clientX; }, { passive: true });
side?.addEventListener('touchend', e => {
  if (x0 !== null && x0 - e.changedTouches[0].clientX > 60) setOpen(false);
  x0 = null;
});
