// Native details remains usable without JavaScript; no remote profile requests.
const accountMenu = document.querySelector('[data-account-menu]');
if (accountMenu) {
  const trigger = accountMenu.querySelector('summary');
  const sync = () => trigger.setAttribute('aria-expanded', String(accountMenu.open));
  const close = (restoreFocus = false) => {
    accountMenu.open = false;
    sync();
    if (restoreFocus) trigger.focus();
  };
  sync();
  accountMenu.addEventListener('toggle', sync);
  document.addEventListener('pointerdown', event => {
    if (accountMenu.open && !accountMenu.contains(event.target)) close();
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && accountMenu.open) {
      event.preventDefault();
      close(true);
    }
  });
  document.addEventListener('focusin', event => {
    if (accountMenu.open && !accountMenu.contains(event.target)) close();
  });
}
