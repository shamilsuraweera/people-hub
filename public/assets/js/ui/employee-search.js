import { labelTables } from './tables.js';

// Live employee search over AJAX (progressive enhancement: the form works without JS).
(function () {
  const form = document.getElementById('filters');
  const rows = document.getElementById('rows');
  if (!form || !rows) return;

  let timer, controller;
  async function load() {
    const params = new URLSearchParams(new FormData(form));
    [...params.keys()].forEach(k => params.get(k) === '' && params.delete(k));
    controller?.abort();
    controller = new AbortController();
    try {
      const res = await fetch('/employees?' + params, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        signal: controller.signal,
      });
      if (!res.ok) throw new Error(res.status);
      const data = await res.json();
      rows.innerHTML = data.html;
      labelTables(rows.closest('table') || rows);
      document.getElementById('total').textContent = '(' + data.total + ')';
      document.getElementById('pager').innerHTML =
        '<span class="muted">Page ' + data.page + ' of ' + data.pages + '</span>';
      history.replaceState(null, '', '/employees' + (params.toString() ? '?' + params : ''));
    } catch (e) {
      if (e.name !== 'AbortError') form.submit(); // fall back to a normal request
    }
  }
  form.addEventListener('submit', e => { e.preventDefault(); load(); });
  form.q.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(load, 250); });
  form.dept.addEventListener('change', load);
  form.status.addEventListener('change', load);
})();
