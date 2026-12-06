// data-confirm="Question?" on a <form> asks first; data-prompt="Reason?" + data-prompt-field="reason" asks for text.
// Replaces inline onsubmit handlers, which the CSP blocks.
let dlg;
function build() {
  dlg = document.createElement('dialog');
  dlg.className = 'cx-modal';
  dlg.innerHTML = '<form method="dialog"><div class="cx-modal-body"><h2></h2><p class="muted msg"></p>' +
    '<label class="prompt-wrap" hidden><span class="sr-only">Reason</span><input type="text" class="prompt-input"></label></div>' +
    '<div class="cx-modal-actions"><button class="btn" value="cancel">Cancel</button><button class="btn btn-primary" value="ok">Confirm</button></div></form>';
  document.body.append(dlg);
}
function ask({ title, text, prompt, danger }) {
  dlg ||= build() || dlg;
  dlg.querySelector('h2').textContent = title;
  dlg.querySelector('.msg').textContent = text || '';
  const wrap = dlg.querySelector('.prompt-wrap'), input = dlg.querySelector('.prompt-input');
  wrap.hidden = !prompt; input.value = ''; input.placeholder = prompt || '';
  const ok = dlg.querySelector('[value=ok]');
  ok.className = 'btn ' + (danger ? 'btn-danger' : 'btn-primary');
  return new Promise(resolve => {
    dlg.addEventListener('close', () => resolve(dlg.returnValue === 'ok' ? (prompt ? input.value.trim() : true) : null), { once: true });
    dlg.returnValue = '';
    dlg.showModal();
    (prompt ? input : ok).focus();
  });
}
document.addEventListener('submit', async e => {
  const f = e.target;
  if (!(f instanceof HTMLFormElement) || f.dataset.confirmed) return;
  const confirmMsg = f.dataset.confirm, promptMsg = f.dataset.prompt;
  if (!confirmMsg && !promptMsg) return;
  e.preventDefault();
  const r = await ask({ title: confirmMsg || promptMsg, prompt: promptMsg, danger: f.hasAttribute('data-danger') });
  if (r === null || (promptMsg && r === '')) return;
  if (promptMsg) {
    let field = f.elements[f.dataset.promptField || 'reason'];
    if (!field) { field = document.createElement('input'); field.type = 'hidden'; field.name = f.dataset.promptField || 'reason'; f.append(field); }
    field.value = r;
  }
  f.dataset.confirmed = '1';
  (e.submitter ? f.requestSubmit(e.submitter) : f.requestSubmit());
});
