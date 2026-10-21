// Progressive enhancement: native forms remain usable without JavaScript.
const dialog = document.querySelector('[data-reauth-dialog]');
if (dialog && typeof dialog.showModal === 'function') {
  const auth = dialog.querySelector('[data-reauth-form]');
  const slot = dialog.querySelector('[data-reauth-slot]');
  const state = dialog.querySelector('[data-reauth-state]');
  const message = dialog.querySelector('[data-reauth-message]');
  const error = dialog.querySelector('[data-reauth-error]');
  let pending = null;
  let busy = false;
  let step = 'password';
  const back = dialog.querySelector('[data-reauth-back]');
  const setStep = value => {
    step = value;
    const password = pending.proof.querySelector('[name=current_password]');
    const otp = pending.proof.querySelector('[name=otp]');
    password.closest('label').hidden = value !== 'password'; password.disabled = value !== 'password';
    if (otp) { otp.closest('label').hidden = value !== 'otp'; otp.disabled = value !== 'otp'; }
    back.hidden = value !== 'otp';
    auth.querySelector('[data-reauth-cancel]').hidden = value === 'otp';
    const progress = dialog.querySelector('[data-reauth-step]'); progress.hidden = !otp; progress.textContent = `Etapa ${value === 'password' ? 1 : 2} de 2`;
    dialog.querySelector('[data-reauth-help]').textContent = value === 'password' ? 'Digite a senha da sua conta.' : 'Abra seu aplicativo autenticador e digite o código.';
    auth.querySelector('[type=submit]').textContent = value === 'password' && otp ? 'Avançar' : 'Confirmar';
    (value === 'password' ? password : otp)?.focus();
  };
  back.addEventListener('click', () => { if (busy || !pending) return; clear(pending.proof); pending.challenge = null; error.hidden = true; setStep('password'); });
  const inputs = proof => [...proof.querySelectorAll('input')];
  const clear = proof => inputs(proof).forEach(input => { input.value = ''; });
  const close = () => { if (!busy) dialog.close(); };
  for (const button of dialog.querySelectorAll('[data-reauth-cancel]')) button.addEventListener('click', close);
  dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
  dialog.addEventListener('close', () => {
    if (!pending) return;
    const {proof, marker, trigger} = pending;
    clear(proof); proof.hidden = true; inputs(proof).forEach(input => { input.disabled = true; });
    marker.after(proof); pending = null; trigger?.focus({preventScroll:true});
  });
  const setBusy = value => {
    busy = value; dialog.setAttribute('aria-busy', String(value));
    for (const button of dialog.querySelectorAll('[data-reauth-cancel], [data-reauth-back]')) button.disabled = value;
    auth.hidden = value; state.hidden = !value;
  };
  for (const proof of document.querySelectorAll('[data-reauth-proof]')) {
    const form = proof.closest('form');
    const marker = document.createComment('confirmation fields'); proof.before(marker);
    proof.hidden = true; inputs(proof).forEach(input => { input.disabled = true; });
    form.addEventListener('submit', event => {
      event.preventDefault();
      if (pending || busy || !form.reportValidity()) return;
      form.querySelector('[name="_reauth_ticket"]')?.remove();
      pending = {form, proof, marker, trigger: event.submitter};
      slot.append(proof); clear(proof); proof.hidden = false; inputs(proof).forEach(input => { input.disabled = false; });
      error.hidden = true; error.textContent = ''; dialog.classList.remove('is-verified'); setBusy(false);
      dialog.querySelector('[data-reauth-context]').textContent = event.submitter?.textContent.trim() || 'Continuar';
      dialog.showModal(); setStep('password');
    });
  }
  auth.addEventListener('submit', async event => {
    event.preventDefault();
    if (busy || !pending || !auth.reportValidity()) return;
    const {form, proof} = pending;
    const body = new FormData(form);
    for (const [name,value] of new FormData(auth)) body.set(name,value);
    body.set('_reauth_action', new URL(form.action).pathname);
    body.set('_reauth_stage', step);
    if (step === 'otp') body.set('_reauth_challenge', pending.challenge || '');
    error.hidden = true; message.textContent = step === 'password' ? 'Verificando senha…' : 'Verificando código…'; setBusy(true); state.focus();
    try {
      const response = await fetch('/conta/autenticar', {method:'POST', body, credentials:'same-origin', mode:'same-origin', redirect:'error', headers:{Accept:'application/json'}});
      const result = response.headers.get('content-type')?.includes('application/json') ? await response.json() : null;
      clear(proof);
      if (response.ok && result?.step === 'otp' && /^[a-f0-9]{64}$/.test(result.challenge ?? '')) {
        pending.challenge = result.challenge; setBusy(false); setStep('otp'); return;
      }
      if (result?.restart) { pending.challenge = null; setStep('password'); }
      if (!response.ok || !/^[a-f0-9]{64}$/.test(result?.ticket ?? '')) {
        const fallback = response.status === 403 ? 'Atualize a página e confirme sua identidade novamente.' : response.status === 429 ? 'Muitas tentativas. Aguarde antes de tentar novamente.' : 'Não foi possível confirmar. Tente novamente.';
        throw new Error(result?.error || fallback);
      }
      // This green state confirms identity only; the original action still runs server-side.
      dialog.classList.add('is-verified'); message.textContent = 'Identidade confirmada'; dialog.setAttribute('aria-busy', 'false');
      const ticket = document.createElement('input'); ticket.type = 'hidden'; ticket.name = '_reauth_ticket'; ticket.value = result.ticket; form.append(ticket);
      await new Promise(resolve => setTimeout(resolve, 700));
      HTMLFormElement.prototype.submit.call(form);
      busy = false; dialog.close();
    } catch (failure) {
      clear(proof); setBusy(false); dialog.classList.remove('is-verified');
      error.textContent = failure instanceof TypeError ? 'Não foi possível conectar. Tente novamente.' : failure.message;
      error.hidden = false; error.focus();
    }
  });
}
