const dialog = document.querySelector('[data-email-cancel-dialog]');
if (dialog && typeof dialog.showModal === 'function') {
  let trigger;
  for (const link of document.querySelectorAll('[data-email-cancel-open]')) link.addEventListener('click', event => {
    event.preventDefault(); trigger = link; dialog.showModal();
    dialog.querySelector('a[data-email-cancel-close]').focus();
  });
  for (const button of dialog.querySelectorAll('[data-email-cancel-close]')) button.addEventListener('click', event => {
    event.preventDefault();
    if (dialog.getAttribute('aria-busy') !== 'true') dialog.close();
  });
  dialog.addEventListener('cancel', event => { if (dialog.getAttribute('aria-busy') === 'true') event.preventDefault(); });
  dialog.addEventListener('close', () => trigger?.focus({preventScroll:true}));
}
for (const form of document.querySelectorAll('[data-email-cancel-form]')) form.addEventListener('submit', event => {
  if (form.dataset.submitting) { event.preventDefault(); return; }
  form.dataset.submitting = 'true';
  const button = form.querySelector('[type=submit]'); button.disabled = true; button.textContent = 'Cancelando…';
  form.closest('dialog')?.setAttribute('aria-busy', 'true');
});
