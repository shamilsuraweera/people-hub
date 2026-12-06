// Charts are server-rendered SVG/CSS; this only replays entrance animations when they scroll into view.
const els = document.querySelectorAll('[data-chart]');
if ('IntersectionObserver' in window && els.length) {
  const io = new IntersectionObserver(entries => entries.forEach(en => {
    if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); }
  }), { threshold: 0.2 });
  els.forEach(el => io.observe(el));
} else els.forEach(el => el.classList.add('in'));
