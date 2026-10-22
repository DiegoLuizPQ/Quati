// Same-origin, CSRF-protected POST. Tokens remain in the body, never in a URL.
const form = document.querySelector('form[data-sso-return]');
if (form instanceof HTMLFormElement && form.method === 'post' && new URL(form.action).origin === location.origin) {
  let pending = false;
  let timer;
  const button = form.querySelector('button[type="submit"]');
  const recovery = form.querySelector('[data-sso-recovery]');
  const unlock = () => {
    pending = false;
    if (button) button.disabled = false;
    recovery?.classList.add('is-available');
  };
  form.addEventListener('submit', event => {
    if (pending) { event.preventDefault(); return; }
    pending = true;
    if (button) button.disabled = true;
    clearTimeout(timer);
    timer = setTimeout(unlock, 8000);
  });
  window.addEventListener('pageshow', event => { if (event.persisted) unlock(); });
  // CSS exposes recovery after eight seconds even if this module is blocked.
  try { HTMLFormElement.prototype.requestSubmit.call(form); } catch { unlock(); }
}
