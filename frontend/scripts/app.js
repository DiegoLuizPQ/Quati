import './account-navigation.js';
import './sso-return.js';
import QRCode from 'qrcode';
import './photo.js';
import './account-menu.js';
import './reauth.js';
import './cancel-email.js';
const root=document.documentElement;
let saved=null;try{saved=localStorage.getItem('quati-theme');}catch{}
root.dataset.theme=['light','dark'].includes(saved)?saved:(matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light');
document.querySelector('[data-theme-toggle]')?.addEventListener('click',()=>{root.dataset.theme=root.dataset.theme==='dark'?'light':'dark';try{localStorage.setItem('quati-theme',root.dataset.theme);}catch{}});
for(const button of document.querySelectorAll('[data-password]'))button.addEventListener('click',()=>{const input=document.getElementById(button.dataset.password);if(!input)return;const show=input.type==='password';input.type=show?'text':'password';button.textContent=show?'Ocultar':'Mostrar';button.setAttribute('aria-label',show?'Ocultar senha':'Mostrar senha');});
const tokenInput=document.querySelector('[data-token-input]');if(tokenInput){const token=new URLSearchParams(location.hash.slice(1)).get('token');history.replaceState(null,'',location.pathname);if(token&&/^[a-f0-9]{64}$/.test(token))tokenInput.value=token;const valid=/^[a-f0-9]{64}$/.test(tokenInput.value);const button=document.querySelector('[data-token-form] button[type=submit]');if(button)button.disabled=!valid;const message=document.querySelector('[data-token-message]');if(message&&valid)message.textContent='Este link é de uso único. Confirme apenas se você solicitou esta ação.';}
for(const canvas of document.querySelectorAll('[data-qr]')){QRCode.toCanvas(canvas,canvas.dataset.qr,{width:220,margin:2,color:{dark:'#153052',light:'#FFFFFF'}},()=>{});canvas.removeAttribute('data-qr');}

for (const toast of document.querySelectorAll('[data-toast]')) {
  const close = toast.querySelector('[data-toast-close]');
  if (close) close.hidden = false;
  let remaining = Number(toast.dataset.toastTimeout) || 6000;
  let timer = null;
  let started = 0;
  let hovering = false;
  const pause = () => {
    if (timer === null) return;
    clearTimeout(timer);
    timer = null;
    remaining = Math.max(0, remaining - (Date.now() - started));
  };
  const dismiss = () => {
    pause();
    document.removeEventListener('visibilitychange', resume);
    // Restore keyboard focus when the user closes the notification with its button.
    if (toast.contains(document.activeElement)) {
      const target = document.querySelector('[autofocus]')
        ?? document.querySelector('#main input:not([type="hidden"]):not([disabled])')
        ?? document.querySelector('#main a, #main button');
      target?.focus({ preventScroll: true });
    }
    toast.remove();
  };
  const resume = () => {
    if (!toast.isConnected) return;
    if (document.hidden || hovering || toast.contains(document.activeElement)) {
      pause();
      return;
    }
    if (timer !== null) return;
    started = Date.now();
    timer = setTimeout(dismiss, remaining);
  };
  toast.addEventListener('pointerenter', () => { hovering = true; pause(); });
  toast.addEventListener('pointerleave', () => { hovering = false; resume(); });
  toast.addEventListener('focusin', pause);
  toast.addEventListener('focusout', () => queueMicrotask(resume));
  close?.addEventListener('click', dismiss);
  document.addEventListener('visibilitychange', resume);
  resume();
}
