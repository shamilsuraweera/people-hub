// "What is in this menu?" opens a role-aware guide rendered by the server.
document.addEventListener('click', e => {
  if (e.target.closest('[data-guide]')) document.getElementById('guide')?.showModal();
});
