// Floating left/right arrows on tables that scroll sideways, so the hidden columns are discoverable without a trackpad.
const ICON = d => '<svg class="i size-4" aria-hidden="true"><use href="/assets/icons.svg#i-chevron_' + d + '"></use></svg>';

function attach(scroller) {
  const card = scroller.closest('.table-card');
  if (!card || card.dataset.arrows) return;
  card.dataset.arrows = '1';
  const mk = dir => {
    const b = document.createElement('button');
    b.type = 'button'; b.className = 'scroll-arrow ' + dir; b.setAttribute('aria-label', 'Scroll table ' + dir);
    b.innerHTML = ICON(dir);
    b.addEventListener('click', () => scroller.scrollBy({ left: (dir === 'left' ? -1 : 1) * scroller.clientWidth * 0.75, behavior: 'smooth' }));
    card.append(b); return b;
  };
  const l = mk('left'), r = mk('right');
  const update = () => {
    const max = scroller.scrollWidth - scroller.clientWidth;
    l.classList.toggle('show', max > 2 && scroller.scrollLeft > 2);
    r.classList.toggle('show', max > 2 && scroller.scrollLeft < max - 2);
    // keep the arrows in the visible part of a tall card
    const rect = card.getBoundingClientRect();
    const mid = Math.min(Math.max(innerHeight / 2 - rect.top, 40), Math.max(rect.height - 40, 40));
    card.style.setProperty('--arrow-y', mid + 'px');
  };
  scroller.addEventListener('scroll', update, { passive: true });
  addEventListener('scroll', () => requestAnimationFrame(update), { passive: true });
  addEventListener('resize', update);
  new ResizeObserver(update).observe(scroller);
  update();
}
document.querySelectorAll('.table-card .cx-scroll-x').forEach(attach);
