import {test,expect} from '@playwright/test';
import {readFileSync} from 'node:fs';
import {createHash} from 'node:crypto';

test('marca Goootech preserva o quati e cabe no computador e celular nos dois temas',async({page,request})=>{
 const originals={light:'abb9e5cc644b5c37d582b2e6512970e1ddcf5d63',dark:'67010234bd9de321959ff31c75b9119a4b30cd5e'};
 expect(readFileSync('frontend/styles/app.css','utf8')).toBe(readFileSync('public/assets/app.css','utf8'));
 for(const [theme,sha] of Object.entries(originals)){
  const symbol=readFileSync('public/assets/brand/symbol-'+theme+'.webp');
  expect(createHash('sha1').update(Buffer.from('blob '+symbol.length+'\0')).update(symbol).digest('hex')).toBe(sha);
  const response=await request.get('/assets/brand/goootech-'+theme+'.svg');expect(response.status()).toBe(200);
  const svg=await response.text();expect(svg).toContain('<title id="brand-title">Goootech</title>');expect(svg).toContain('<path');expect(svg).toContain('id="glyph-G"');expect(svg).toContain('id="glyph-e"');expect((svg.match(/data-letter="o"/g)||[])).toHaveLength(3);expect((svg.match(/<use href="#glyph-/g)||[])).toHaveLength(8);expect(svg).toContain('data-letter="G"');expect(svg).not.toMatch(/<script|<text|<image|<foreignObject|@import|https?:\/\/(?!www\.w3\.org\/2000\/svg)/i);
 }
 const check=async(label)=>{
  for(const [width,height] of [[1440,900],[390,844],[320,740]]){
   await page.setViewportSize({width,height});
   for(const theme of ['light','dark']){
    await page.evaluate(value=>document.documentElement.dataset.theme=value,theme);
    const logo=page.getByRole('img',{name:'Goootech',exact:true});await expect(logo).toHaveCount(1);await expect(logo).toBeVisible();await expect(logo).toHaveAttribute('src',new RegExp('goootech-'+theme+'\\.svg\\?v='));
    for(const image of await page.locator('.brand-lockup img:visible').all())expect(await image.evaluate(n=>n.complete&&n.naturalWidth>0)).toBe(true);
    const bounds=await page.locator('.brand-lockup').boundingBox();expect(bounds.x).toBeGreaterThanOrEqual(0);expect(bounds.x+bounds.width).toBeLessThanOrEqual(width);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    await expect(page.locator('.brand-by')).toHaveCount(0);
    await page.screenshot({path:'var/e2e-results/brand-'+label+'-'+width+'-'+theme+'.png',fullPage:true});
   }
  }
 };
 for(const [label,url] of [['login','/entrar'],['cadastro','/cadastro'],['privacidade','/privacidade']]){await page.goto(url);await check(label);}
 await page.goto('/entrar');await page.getByLabel('E-mail',{exact:true}).fill('claudio@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();await expect(page).toHaveURL(/\/conta$/);await check('conta');
 const response=await page.goto('/marca-rota-inexistente');expect(response.status()).toBe(404);await expect(page.getByRole('img',{name:'Goootech',exact:true})).toBeVisible();
});
