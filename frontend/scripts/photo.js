const dialog = document.querySelector('[data-photo-dialog]');
if (dialog && typeof dialog.showModal === 'function') {
  const form = dialog.querySelector('[data-photo-form]');
  const file = form.querySelector('[name=photo]');
  const canvas = form.querySelector('[data-photo-preview]');
  const editor = form.querySelector('[data-photo-editor]');
  const slider = form.querySelector('[data-photo-zoom]');
  const status = form.querySelector('[data-photo-status]');
  const submit = form.querySelector('[type=submit]');
  const loading = dialog.querySelector('[data-photo-loading]');
  const context = canvas.getContext('2d');
  let saving = false;
  let bitmap = null, rotated = null, x = .5, y = .5, zoom = 1, rotation = 0, generation = 0, drag = null;
  const clamp = value => Math.max(0, Math.min(1, value));
  const setSaving = value => {
    saving = value; loading.hidden = !value;
    dialog.classList.toggle('is-saving', value);
    if (value) dialog.setAttribute('aria-busy', 'true'); else dialog.removeAttribute('aria-busy');
    dialog.querySelectorAll('form').forEach(item => { item.inert = value; });
    dialog.querySelectorAll('[data-photo-close]').forEach(button => { button.disabled = value; });
  };
  const reset = () => {
    generation++;
    bitmap?.close(); bitmap = null; rotated = null; drag = null;
    x = y = .5; zoom = 1; rotation = 0; slider.value = '1';
    setSaving(false); status.setAttribute('role', 'status');
    form.reset(); dialog.classList.remove('has-photo', 'is-saving'); editor.hidden = true; status.textContent = ''; submit.disabled = true;
    for (const [name, value] of Object.entries({crop_x:.5,crop_y:.5,zoom:1,rotation:0})) form.elements[name].value = value;
    context.clearRect(0, 0, 384, 384);
  };
  document.querySelectorAll('[data-photo-open]').forEach(button => button.addEventListener('click', event => {
    event.preventDefault(); reset(); dialog.showModal();
  }));
  dialog.querySelectorAll('[data-photo-close]').forEach(button => button.addEventListener('click', () => { if (!saving) dialog.close(); }));
  dialog.addEventListener('close', reset);
  dialog.addEventListener('cancel', event => { if (saving) event.preventDefault(); });
  window.addEventListener('pageshow', event => {
    if (event.persisted) { dialog.close(); reset(); }
  });
  const draw = () => {
    if (!rotated) return;
    const size = Math.min(rotated.width, rotated.height) / zoom;
    context.fillStyle = '#fff'; context.fillRect(0, 0, 384, 384);
    context.drawImage(rotated, (rotated.width-size)*x, (rotated.height-size)*y, size, size, 0, 0, 384, 384);
    for (const [name,value] of Object.entries({crop_x:x,crop_y:y,zoom,rotation})) form.elements[name].value = value;
  };
  const orient = () => {
    rotated = document.createElement('canvas');
    rotated.width = rotation % 180 ? bitmap.height : bitmap.width;
    rotated.height = rotation % 180 ? bitmap.width : bitmap.height;
    const ctx = rotated.getContext('2d');
    ctx.translate(rotated.width/2,rotated.height/2); ctx.rotate(rotation*Math.PI/180);
    ctx.drawImage(bitmap,-bitmap.width/2,-bitmap.height/2); draw();
  };
  file.addEventListener('keydown', event => {
    if (event.key !== 'Enter' && event.key !== ' ') return;
    event.preventDefault(); file.click();
  });
  file.addEventListener('change', async () => {
    const token = ++generation;
    bitmap?.close(); bitmap = null; rotated = null; editor.hidden = true; dialog.classList.remove('has-photo');
    const chosen = file.files[0]; submit.disabled = true; status.textContent = '';
    if (!chosen) return;
    if (chosen.size > 4194304 || !/\.(jpe?g|png|webp)$/i.test(chosen.name) || !['image/jpeg','image/png','image/webp'].includes(chosen.type)) {
      status.textContent = 'Escolha uma foto JPG, PNG ou WebP de até 4 MB.'; return;
    }
    try {
      const decoded = await createImageBitmap(chosen, {imageOrientation:'from-image'});
      if (token !== generation) { decoded.close(); return; }
      if (decoded.width < 32 || decoded.height < 32 || decoded.width > 8192 || decoded.height > 8192 || decoded.width*decoded.height > 16000000) {
        decoded.close(); status.textContent = 'Use uma foto com pelo menos 32 pixels por lado e até 16 megapixels.'; return;
      }
      bitmap = decoded; x = y = .5; zoom = 1; rotation = 0; slider.value = '1';
      orient(); editor.hidden = false; dialog.classList.add('has-photo'); submit.disabled = false;
    } catch {
      if (token === generation) status.textContent = 'Não foi possível abrir a foto. Escolha outra imagem.';
    }
  });
  slider.addEventListener('input', () => { zoom = Number(slider.value); draw(); });
  form.querySelector('[data-photo-rotate]').addEventListener('click', () => {
    if (!bitmap) return;
    rotation = (rotation+90)%360; x = y = .5; orient();
  });
  canvas.addEventListener('keydown', event => {
    const moves = {ArrowLeft:[-.03,0],ArrowRight:[.03,0],ArrowUp:[0,-.03],ArrowDown:[0,.03]};
    if (!moves[event.key] || !rotated) return;
    event.preventDefault(); x = clamp(x+moves[event.key][0]); y = clamp(y+moves[event.key][1]); draw();
  });
  canvas.addEventListener('pointerdown', event => {
    if (!rotated) return;
    canvas.setPointerCapture(event.pointerId); drag = [event.clientX,event.clientY,x,y];
  });
  canvas.addEventListener('pointermove', event => {
    if (!drag || !rotated) return;
    const size = Math.min(rotated.width,rotated.height)/zoom;
    const scale = size/canvas.getBoundingClientRect().width;
    if (rotated.width > size) x = clamp(drag[2]-(event.clientX-drag[0])*scale/(rotated.width-size));
    if (rotated.height > size) y = clamp(drag[3]-(event.clientY-drag[1])*scale/(rotated.height-size));
    draw();
  });
  for (const type of ['pointerup','pointercancel','lostpointercapture']) canvas.addEventListener(type, () => { drag = null; });
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (saving) return;
    if (!bitmap) { status.textContent = 'Escolha uma foto válida.'; return; }
    const body = new FormData(form);
    submit.disabled = true; status.textContent = ''; setSaving(true);
    loading.focus({preventScroll: true}); dialog.scrollTop = 0;
    try {
      // Do not follow the redirect here: its GET would consume the success/error toast.
      const response = await fetch(form.action, {method:'POST', body, credentials:'same-origin', mode:'same-origin', redirect:'manual'});
      if (response.type !== 'opaqueredirect') throw new Error('Upload did not redirect');
      window.location.assign('/conta?secao=perfil');
    } catch {
      setSaving(false); submit.disabled = false;
      status.setAttribute('role', 'alert'); status.tabIndex = -1;
      status.textContent = 'Não foi possível salvar a foto. Tente novamente.'; status.focus();
    }
  });
}
