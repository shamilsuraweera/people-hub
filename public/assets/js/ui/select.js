// Styled listbox in place of <select> on fine-pointer devices; touch devices keep the native picker.
if (matchMedia('(pointer: fine)').matches) {
  document.querySelectorAll('select.js-select, .filters select').forEach(upgrade);
}
function upgrade(sel) {
  if (sel.multiple || sel.dataset.native !== undefined) return;
  const wrap = document.createElement('div'); wrap.className = 'cx-select';
  const btn = document.createElement('button'); btn.type = 'button'; btn.className = 'cx-select-btn';
  btn.setAttribute('aria-haspopup', 'listbox'); btn.setAttribute('aria-expanded', 'false');
  const list = document.createElement('ul'); list.className = 'cx-listbox'; list.setAttribute('role', 'listbox'); list.hidden = true;
  const label = () => { btn.textContent = sel.selectedOptions[0]?.textContent.trim() || ''; };
  [...sel.options].forEach(o => {
    const li = document.createElement('li'); li.setAttribute('role', 'option'); li.tabIndex = -1;
    li.textContent = o.textContent.trim(); li.dataset.value = o.value;
    li.setAttribute('aria-selected', String(o.selected));
    list.append(li);
  });
  sel.before(wrap); wrap.append(btn, list, sel); sel.hidden = true; sel.tabIndex = -1; label();
  const close = () => { list.hidden = true; btn.setAttribute('aria-expanded', 'false'); };
  const choose = li => {
    sel.value = li.dataset.value; label();
    list.querySelectorAll('li').forEach(x => x.setAttribute('aria-selected', String(x === li)));
    sel.dispatchEvent(new Event('change', { bubbles: true })); close(); btn.focus();
  };
  btn.addEventListener('click', () => {
    if (!list.hidden) return close();
    list.hidden = false; btn.setAttribute('aria-expanded', 'true');
    (list.querySelector('[aria-selected=true]') || list.firstElementChild)?.focus();
  });
  list.addEventListener('click', e => { const li = e.target.closest('li'); if (li) choose(li); });
  list.addEventListener('keydown', e => {
    const li = e.target.closest('li'); if (!li) return;
    if (e.key === 'ArrowDown') { e.preventDefault(); li.nextElementSibling?.focus(); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); li.previousElementSibling?.focus(); }
    else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); choose(li); }
    else if (e.key === 'Escape') { close(); btn.focus(); }
  });
  document.addEventListener('click', e => { if (!wrap.contains(e.target)) close(); });
}
