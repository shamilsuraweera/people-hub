// Flash messages arrive as .alert[data-toast] in the page; show them as toasts (the alert is removed once shown).
const host = document.createElement('div');
host.className = 'toasts';
host.setAttribute('aria-live', 'polite');
document.body.append(host);

const ICON = { success: 'i-checkmark_circle', error: 'i-error_circle' };

export function toast(msg, type = 'success') {
  const t = document.createElement('div');
  t.className = 'toast is-' + type;
  t.innerHTML = '<svg class="i size-4" aria-hidden="true"><use href="/assets/icons.svg#' + (ICON[type] || ICON.success) + '"></use></svg><p></p>';
  t.querySelector('p').textContent = msg;
  host.append(t);
  setTimeout(() => { t.style.transition = 'opacity 200ms'; t.style.opacity = '0'; setTimeout(() => t.remove(), 220); }, type === 'error' ? 7000 : 4000);
}
document.querySelectorAll('.alert[data-toast]').forEach(a => {
  toast(a.textContent.trim(), a.dataset.toast);
  a.remove();
});
