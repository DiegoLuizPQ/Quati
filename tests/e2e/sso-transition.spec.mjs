import {test,expect} from './fixtures.mjs';
const rp='https://127.0.0.1:18443';
async function login(page){
 await page.goto(rp+'/rp-official/start');
 await page.getByLabel('E-mail',{exact:true}).fill('official@example.test');
 await page.getByRole('button',{name:'Avançar',exact:true}).click();
 await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');
 await page.getByRole('button',{name:'Entrar na minha conta'}).click({noWaitAfter:true});
}
test('transição sem script: loading central, mobile, temas, movimento reduzido e fallback por POST',async({page})=>{
 await page.route('**/assets/app.js*',route=>route.abort());
 await page.setViewportSize({width:390,height:844});
 await login(page);
 const form=page.locator('[data-sso-return]'),button=form.getByRole('button',{name:'Continuar',exact:true});
 await expect(form).toHaveAttribute('method','post');
 await expect(page.getByRole('heading',{name:'Conectando…'})).toBeVisible();
 await expect(button).toBeHidden();
 await expect(form.locator('[name=_csrf_token]')).toHaveCount(1);
 const spinner=page.locator('.sso-spinner');const box=await spinner.boundingBox();expect(await spinner.evaluate(el=>getComputedStyle(el).width)).toBe('80px');
 expect(Math.abs(box.x+box.width/2-195)).toBeLessThan(2);
 await page.emulateMedia({reducedMotion:'reduce'});
 expect(await spinner.evaluate(el=>getComputedStyle(el).animationName)).toBe('none');
 for(const size of [{width:320,height:480},{width:768,height:1024},{width:1440,height:900}]){
  await page.setViewportSize(size);
  for(const theme of ['light','dark']){
   await page.locator('html').evaluate((el,t)=>el.dataset.theme=t,theme);
   expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
  }
 }
 await page.setViewportSize({width:390,height:844});
 await expect(button).toBeVisible({timeout:12000});
 await page.screenshot({path:'var/e2e-results/sso-transition-mobile-recovery.png'});
 await button.focus();await expect(button).toBeFocused();await button.click();
 await expect(page.locator('[data-sso-return] input[name=ticket]')).toHaveCount(1);
 expect(new URL(page.url()).searchParams.has('ticket')).toBe(false);
 await expect(page.getByRole('button',{name:'Continuar',exact:true})).toBeHidden();
 await page.getByRole('button',{name:'Continuar',exact:true}).click({timeout:12000});
 await expect(page).toHaveURL(rp+'/app');
});
test('retorno automático lento oculta botão e mantém rótulo estável até recuperação',async({page})=>{
 // Cancel only the synthetic automatic approval navigation, so the current document
 // remains inspectable while the real module handles submit locking and its timer.
 await page.addInitScript(()=>{
  const hold=event=>{if(event.target instanceof HTMLFormElement && event.target.matches('[data-sso-return]') && event.target.action.endsWith('/sso/autorizar'))event.preventDefault();};
  document.addEventListener('submit',hold,true);
  window.__releaseSsoTest=()=>document.removeEventListener('submit',hold,true);
 });
 await login(page);
 const button=page.locator('[data-sso-return] button[type=submit]');
 await expect(button).toBeDisabled();await expect(button).toBeHidden();
 await expect(button).toHaveText('Continuar');
 await page.screenshot({path:'var/e2e-results/sso-transition-desktop-loading.png'});
 await expect(button).toBeVisible({timeout:12000});await expect(button).toBeEnabled();
 await expect(button).toHaveText('Continuar');
 await page.evaluate(()=>window.__releaseSsoTest());
 await button.click();await expect(page).toHaveURL(rp+'/app');
});
test('JavaScript desativado mantém alternativa manual acessível',async({browser})=>{
 const context=await browser.newContext({javaScriptEnabled:false,reducedMotion:'reduce',ignoreHTTPSErrors:true,viewport:{width:320,height:568}});
 try{
  const page=await context.newPage();await login(page);
  const button=page.getByRole('button',{name:'Continuar',exact:true});
  await expect(button).toBeHidden();await expect(button).toBeVisible({timeout:12000});
  await button.click();await expect(page.locator('[data-sso-return] input[name=ticket]')).toHaveCount(1);
  await page.waitForLoadState('load');
  await expect(button).toBeVisible({timeout:12000});
  await button.click();await expect(page).toHaveURL(rp+'/app');
 }finally{await context.close();}
});
