// Native modal supplies focus containment and makes the rest of the page inert.
const drawer = document.querySelector('[data-account-drawer]');
const opener = document.querySelector('[data-account-nav-open]');
if (drawer instanceof HTMLDialogElement && opener instanceof HTMLButtonElement) {
  const mobile = matchMedia('(max-width: 800px)');
  const avatar = document.querySelector('[data-account-menu]');
  let outsideDown = false;
  const outside = event => {
    const r = drawer.getBoundingClientRect();
    return event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom;
  };
  const close = () => { if (drawer.open) drawer.close(); };
  opener.hidden = false;
  opener.addEventListener('click', () => {
    if (!mobile.matches || drawer.open) return;
    if (avatar instanceof HTMLDetailsElement) avatar.open = false;
    drawer.showModal();
    opener.setAttribute('aria-expanded', 'true');
    document.body.classList.add('has-account-drawer');
  });
  drawer.querySelector('[data-account-nav-close]').addEventListener('click', close);
  drawer.addEventListener('keydown', event => {
    if (event.key !== 'Tab') return;
    const items = [...drawer.querySelectorAll('button:not([disabled]), a[href]')].filter(node => !node.hidden && node.getClientRects().length > 0);
    const first = items[0], last = items[items.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault(); last?.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault(); first?.focus();
    }
  });
  drawer.addEventListener('pointerdown', event => { outsideDown = outside(event); });
  drawer.addEventListener('click', event => {
    if (outsideDown && outside(event)) close();
    outsideDown = false;
    if (event.target.closest('a[href]')) close();
  });
  drawer.addEventListener('close', () => {
    opener.setAttribute('aria-expanded', 'false');
    document.body.classList.remove('has-account-drawer');
    // Native dialog restores focus; desktop resize needs a visible destination.
    if (mobile.matches) opener.focus({preventScroll: true});
    else document.querySelector('.account-topbar .brand')?.focus({preventScroll: true});
  });
  mobile.addEventListener('change', () => { if (!mobile.matches) close(); });
  window.addEventListener('pagehide', close);
  window.addEventListener('pageshow', () => {
    if (!drawer.open) {
      opener.setAttribute('aria-expanded', 'false');
      document.body.classList.remove('has-account-drawer');
    }
  });
}
