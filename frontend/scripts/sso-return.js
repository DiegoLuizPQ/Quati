// Same-origin, CSRF-protected POST. Tokens remain in the body, never in a URL.
const form = document.querySelector('form[data-sso-return]');
if (form instanceof HTMLFormElement && form.method === 'post' && new URL(form.action).origin === location.origin) {
  let pending = false;
  const button = form.querySelector('button[type="submit"]');
  const unlock = () => { pending = false; if (button) button.disabled = false; };
  form.addEventListener('submit', event => {
    if (pending) { event.preventDefault(); return; }
    pending = true;
    if (button) button.disabled = true;
    setTimeout(unlock, 3500);
  });
  window.addEventListener('pageshow', event => { if (event.persisted) unlock(); });
  // The visible submit button remains available when scripts, cookies or navigation fail.
  try { HTMLFormElement.prototype.requestSubmit.call(form); } catch {}
}
