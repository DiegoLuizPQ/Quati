import {test,expect} from '@playwright/test';
import {spawnSync} from 'node:child_process';
import {readFileSync} from 'node:fs';

test('e-mails: HTML responsivo, marca, botões, modo escuro e leitura sem imagens',async({page,request})=>{
 const preview=spawnSync('php',['tests/preview-mails.php','https://localhost:18443'],{encoding:'utf8'});expect(preview.status,preview.stderr).toBe(0);
 const image=await request.get('/assets/brand/email-goootech-v1.png');expect(image.status()).toBe(200);expect(image.headers()['content-type']).toContain('image/png');
 const samples=['verify','reset','activate','email','password','email-changed','email-requested','mfa-enabled','mfa-disabled'];
 for(const name of samples){
  const html=readFileSync('var/mail-previews/'+name+'.html','utf8');const text=readFileSync('var/mail-previews/'+name+'.txt','utf8');expect(text).toContain('Quati — um produto Goootech');
  for(const [width,theme] of [[1440,'light'],[390,'light'],[320,'dark']]){
   await page.setViewportSize({width,height:1100});await page.emulateMedia({colorScheme:theme});await page.setContent(html);
   await expect(page.getByRole('heading',{level:1})).toBeVisible();const logo=page.getByRole('img',{name:'Goootech — Quati'});await expect(logo).toBeVisible();await expect.poll(()=>logo.evaluate(n=>n.complete&&n.naturalWidth===390)).toBe(true);
   expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
   expect(await page.locator('script,iframe,form,link[rel=stylesheet]').count()).toBe(0);
   for(const img of await page.locator('img').all())expect(await img.getAttribute('src')).not.toContain('token');
   const links=await page.locator('a').evaluateAll(nodes=>nodes.map(n=>n.href));for(const url of links)expect(url).toMatch(/^https:\/\/localhost:18443\//);
   if(['verify','reset','activate','email'].includes(name)){
    const actions=page.locator('a[href*="#token="]');await expect(actions).toHaveCount(2);expect((await actions.first().boundingBox()).height).toBeGreaterThanOrEqual(44);expect(text).toContain(await actions.first().getAttribute('href'));
   }else await expect(page.locator('a[href*="#token="]')).toHaveCount(0);
   await page.screenshot({path:`var/e2e-results/mail-${name}-${width}-${theme}.png`,fullPage:true});
  }
 }
 await page.route('**/assets/brand/*.png',route=>route.abort());await page.setContent(readFileSync('var/mail-previews/reset.html','utf8'));
 await expect(page.getByRole('heading',{name:'Redefina sua senha'})).toBeVisible();await expect(page.getByRole('link',{name:'Redefinir minha senha',exact:true})).toBeVisible();expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
 await page.screenshot({path:'var/e2e-results/mail-images-blocked.png',fullPage:true});
});
