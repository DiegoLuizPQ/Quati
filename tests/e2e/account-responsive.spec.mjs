import {test,expect,chromium} from './fixtures.mjs';
import {writeFileSync} from 'node:fs';
const sizes=[[320,568],[375,667],[390,844],[430,932],[600,900],[768,1024],[800,900],[801,900],[1024,768],[1050,900],[1120,900],[1280,800],[1920,1080],[844,390],[640,400]];
async function login(page){
 await page.goto('/entrar');await page.getByLabel('E-mail',{exact:true}).fill('menu-person@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();await expect(page).toHaveURL(/\/conta$/);
}
async function dimensions(page){
 return page.evaluate(()=>{
  const root=document.documentElement;
  const components=[...document.querySelectorAll('.account-sidebar,.account-content,.account-panel,.profile-fields,.profile-field,.account-topbar,.account-nav,.account-edit-form')].filter(el=>el.checkVisibility());
  return {viewport:root.clientWidth,document:root.scrollWidth,body:document.body.scrollWidth,overflowX:getComputedStyle(root).overflowX,bodyOverflowX:getComputedStyle(document.body).overflowX,overflow:components.filter(el=>el.scrollWidth>el.clientWidth+1).map(el=>({selector:el.className,client:el.clientWidth,scroll:el.scrollWidth}))};
 });
}
async function fits(page){const d=await dimensions(page);expect(d.document,JSON.stringify(d)).toBeLessThanOrEqual(d.viewport);expect(d.body).toBeLessThanOrEqual(d.viewport);expect(d.overflow).toEqual([]);expect(['hidden','clip']).not.toContain(d.overflowX);expect(['hidden','clip']).not.toContain(d.bodyOverflowX);return d;}
async function bounds(page,locator){const r=await locator.boundingBox();expect(r).toBeTruthy();const v=page.viewportSize();expect(r.x).toBeGreaterThanOrEqual(-1);expect(r.y).toBeGreaterThanOrEqual(-1);expect(r.x+r.width).toBeLessThanOrEqual(v.width+1);expect(r.y+r.height).toBeLessThanOrEqual(v.height+1);}
for(const section of ['inicio','perfil','seguranca','dispositivos','atividade','privacidade'])test(`conta ${section}: largura real, sidebar, temas e breakpoints sem rolagem horizontal`,async({page})=>{
 await login(page);await page.goto(section==='inicio'?'/conta':'/conta?secao='+section);await page.waitForLoadState('load');
 if(['seguranca','privacidade'].includes(section))await page.locator('.setting').evaluateAll(nodes=>nodes.forEach(n=>n.open=true));
 const metrics=[];
 for(const [width,height] of sizes){
  await page.setViewportSize({width,height});
  for(const theme of ['light','dark']){
   await page.locator('html').evaluate((el,t)=>el.dataset.theme=t,theme);
   metrics.push({width,height,theme,...await fits(page)});
   const opener=page.getByRole('button',{name:'Abrir navegação',exact:true});
   if(width<=800){await expect(opener).toBeVisible();await expect(page.locator('.account-sidebar')).not.toBeVisible();await bounds(page,opener);}
   else {await expect(opener).not.toBeVisible();await expect(page.locator('.account-sidebar')).toBeVisible();await expect(page.locator('.account-nav a')).toHaveCount(3);await expect(page.locator('.account-nav a').nth(2)).toHaveAttribute('href','https://casaplanejada.goootech.net/entrar.php');}
   await bounds(page,page.locator('.account-header-actions .theme-toggle'));await bounds(page,page.getByLabel('Abrir menu da conta'));
   if(section==='perfil'&&[375,1280].includes(width))await page.screenshot({path:`var/e2e-results/account-responsive-${width}-${theme}.png`,fullPage:true,animations:'disabled'});
  }
 }
 writeFileSync(`var/e2e-results/account-${section}-dimensions.json`,JSON.stringify(metrics,null,2));
 await page.setViewportSize({width:375,height:667});
 if(section==='perfil'){
  await page.locator('.profile-field-text>span').first().evaluate(n=>n.textContent='Nome'.repeat(20));
  await page.locator('.profile-field-text>span').nth(1).evaluate(n=>n.textContent='a'.repeat(64)+'@'+'b'.repeat(63)+'.'+'c'.repeat(63)+'.example.test');
  await fits(page);
 }
});
test('editores com nomes e e-mails longos cabem em celular, tablet e reflow de 200%',async({page})=>{
 await login(page);
 for(const editor of ['nome','email']){
  await page.goto('/conta/perfil/'+editor);
  if(editor==='email')await page.locator('.profile-current-email').evaluate(n=>n.textContent='a'.repeat(64)+'@'+'b'.repeat(63)+'.'+'c'.repeat(63)+'.example.test');
  await page.locator(editor==='nome'?'#name':'#new-email').fill(editor==='nome'?'Nome'.repeat(20):'a'.repeat(64)+'@'+'b'.repeat(63)+'.example.test');
  for(const [width,height] of [[320,568],[375,667],[600,900],[801,900],[640,400],[1280,800]]){
   await page.setViewportSize({width,height});await fits(page);
   const form=page.locator('.account-edit-form');expect(await form.evaluate(n=>n.getBoundingClientRect().right<=document.documentElement.clientWidth)).toBe(true);
  }
 }
 await page.goto('/conta?secao=perfil');await page.setViewportSize({width:1280,height:800});
 await page.locator('html').evaluate(el=>el.style.zoom='2');await fits(page);
 await page.locator('html').evaluate(el=>el.style.zoom='');
 // Classic desktop scrollbars occupy layout width; 100vw must not size the dropdown.
 const classic=await chromium.launch({headless:true,ignoreDefaultArgs:['--hide-scrollbars'],args:['--disable-features=OverlayScrollbar']});
 try{
  const context=await classic.newContext({baseURL:'https://localhost:18443',viewport:{width:375,height:667},ignoreHTTPSErrors:true});
  const narrow=await context.newPage();await login(narrow);await narrow.goto('/conta?secao=perfil');
  await narrow.locator('html').evaluate(el=>el.style.overflowY='scroll');
  expect(await narrow.evaluate(()=>document.documentElement.clientWidth<innerWidth)).toBe(true);
  await narrow.getByLabel('Abrir menu da conta').click();const menu=narrow.getByRole('navigation',{name:'Menu da conta',exact:true});await expect(menu).toBeVisible();
  const geometry=await menu.evaluate(el=>({left:el.getBoundingClientRect().left,right:el.getBoundingClientRect().right,viewport:document.documentElement.clientWidth}));
  expect(geometry.left).toBeGreaterThanOrEqual(15);expect(geometry.right).toBeLessThanOrEqual(geometry.viewport-15);await fits(narrow);
  await narrow.screenshot({path:'var/e2e-results/account-classic-scrollbar-menu.png'});
 }finally{await classic.close();}
});
test('drawer: foco modal, Tab, ESC, clique externo e ações',async({page})=>{
 await page.setViewportSize({width:375,height:667});await login(page);await page.waitForLoadState('load');
 const opener=page.getByRole('button',{name:'Abrir navegação',exact:true}),drawer=page.getByRole('dialog',{name:'Menu',exact:true}),close=drawer.getByRole('button',{name:'Fechar navegação'});
 await expect(page.locator('.account-product-mobile,.account-mobile-home,.account-mobile-menu')).toHaveCount(0);
 const avatar=page.getByLabel('Abrir menu da conta');await avatar.click();await expect(page.getByRole('navigation',{name:'Menu da conta',exact:true})).toBeVisible();
 await opener.click();await expect(drawer).toBeVisible();await expect(opener).toHaveAttribute('aria-expanded','true');await expect(close).toBeFocused();await bounds(page,drawer);
 await expect(page.locator('[data-account-menu]')).not.toHaveAttribute('open');
 await expect(drawer.getByRole('link',{name:'Início',exact:true})).toHaveAttribute('aria-current','page');
 await page.locator('#main .account-heading').evaluate(n=>n.tabIndex=0);
 await page.locator('#main .account-heading').focus();await expect(close).toBeFocused();
 for(let i=0;i<7;i++){await page.keyboard.press('Tab');expect(await drawer.evaluate(n=>n.contains(document.activeElement))).toBe(true);}
 await page.keyboard.press('Shift+Tab');expect(await drawer.evaluate(n=>n.contains(document.activeElement))).toBe(true);
 await page.keyboard.press('Escape');await expect(drawer).not.toBeVisible();await expect(opener).toBeFocused();await expect(opener).toHaveAttribute('aria-expanded','false');
 await opener.click();await page.mouse.click(370,300);await expect(drawer).not.toBeVisible();await expect(opener).toBeFocused();
 await opener.click();await close.click();await expect(opener).toBeFocused();
 await page.goto('/conta?secao=perfil');await opener.click();await drawer.getByRole('link',{name:'Início',exact:true}).click();await expect(page).toHaveURL(/\/conta$/);await expect(drawer).not.toBeVisible();
});
// Independent behaviors keep the original 60 s budget; no assertions or viewport coverage removed.
test('drawer: dimensões e temas em todos os breakpoints',async({page})=>{
 await page.setViewportSize({width:375,height:667});await login(page);await page.waitForLoadState('load');
 const opener=page.getByRole('button',{name:'Abrir navegação',exact:true}),drawer=page.getByRole('dialog',{name:'Menu',exact:true});
 for(const [width,height] of [[320,568],[375,667],[390,844],[430,932],[600,900],[768,1024],[800,900],[640,400],[600,280]]){
  await page.setViewportSize({width,height});await opener.click();await bounds(page,drawer);await expect(drawer.getByRole('link',{name:'Gerenciar empresas'})).toBeVisible();
  if(width===375)for(const theme of ['light','dark']){await page.locator('html').evaluate((el,t)=>el.dataset.theme=t,theme);await page.screenshot({path:`var/e2e-results/account-drawer-375-${theme}.png`,animations:'disabled'});}
  await expect(drawer.getByRole('link',{name:'CasaPlanejada'})).toHaveAttribute('href','https://casaplanejada.goootech.net/entrar.php');
  await drawer.getByRole('link',{name:'Gerenciar empresas'}).scrollIntoViewIfNeeded();await bounds(page,drawer.getByRole('link',{name:'Gerenciar empresas'}));
  await page.keyboard.press('Escape');await fits(page);
 }
});
test('drawer: mudança de breakpoint, avatar, tema e movimento reduzido',async({page})=>{
 await page.setViewportSize({width:390,height:844});await login(page);await page.waitForLoadState('load');
 const opener=page.getByRole('button',{name:'Abrir navegação',exact:true}),drawer=page.getByRole('dialog',{name:'Menu',exact:true}),avatar=page.getByLabel('Abrir menu da conta');
 await opener.click();await page.setViewportSize({width:801,height:900});await expect(drawer).not.toBeVisible();await expect(page.locator('.account-topbar>.brand')).toBeFocused();
 await page.setViewportSize({width:375,height:667});await avatar.click();await bounds(page,page.getByRole('navigation',{name:'Menu da conta',exact:true}));await page.keyboard.press('Escape');await expect(avatar).toBeFocused();
 const theme=page.getByRole('button',{name:'Alternar tema claro e escuro'}),before=await page.locator('html').getAttribute('data-theme');await theme.click();expect(await page.locator('html').getAttribute('data-theme')).not.toBe(before);
 await page.emulateMedia({reducedMotion:'reduce'});await opener.click();expect(await drawer.evaluate(n=>getComputedStyle(n).animationName)).toBe('none');await page.keyboard.press('Escape');
});
test('toque e Gerenciar empresas completam o SSO com provedor real isolado',async({browser})=>{
 const context=await browser.newContext({viewport:{width:390,height:844},isMobile:true,hasTouch:true,ignoreHTTPSErrors:true});
 try{
  const page=await context.newPage();await login(page);await page.waitForLoadState('load');
  const opener=page.getByRole('button',{name:'Abrir navegação',exact:true}),drawer=page.getByRole('dialog',{name:'Menu',exact:true});
  await opener.tap();await expect(drawer).toBeVisible();await page.touchscreen.tap(385,400);await expect(drawer).not.toBeVisible();
  // The production href stays exact. Only the sandbox routes it to its confidential test RP.
  await page.route('https://mutum.goootech.net/entrar',route=>route.fulfill({status:302,headers:{location:'https://127.0.0.1:18443/rp-official/start'},body:''}));
  const paths=[];page.on('request',r=>{if(r.isNavigationRequest()){const u=new URL(r.url());if(u.hostname==='localhost')paths.push(u.pathname);expect(u.searchParams.has('ticket')).toBe(false);}});
  await opener.tap();await drawer.getByRole('link',{name:'Gerenciar empresas',exact:true}).tap();await expect(page).toHaveURL('https://127.0.0.1:18443/app');await expect(page.getByRole('heading',{name:'Minhas empresas'})).toBeVisible();expect(paths).not.toContain('/entrar');
 }finally{await context.close();}
});
test('sem JavaScript há navegação móvel agrupada, sem botão inoperante ou links soltos',async({browser})=>{
 const context=await browser.newContext({javaScriptEnabled:false,ignoreHTTPSErrors:true,viewport:{width:320,height:568}});
 try{const page=await context.newPage();await login(page);await expect(page.getByRole('button',{name:'Abrir navegação'})).toHaveCount(0);const nav=page.getByRole('navigation',{name:'Navegação do celular'});await expect(nav).toBeVisible();await expect(nav.getByRole('link')).toHaveCount(3);await expect(nav.getByRole('link',{name:'CasaPlanejada'})).toHaveAttribute('href','https://casaplanejada.goootech.net/entrar.php');await expect(nav.getByRole('link',{name:'Gerenciar empresas'})).toHaveAttribute('href','https://mutum.goootech.net/entrar');await fits(page);}finally{await context.close();}
});
