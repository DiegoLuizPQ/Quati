import {test,expect} from './fixtures.mjs';
import {randomBytes,createHash} from 'node:crypto';
import {spawnSync} from 'node:child_process';
import {readFileSync,readdirSync} from 'node:fs';
const base='https://localhost:18443',endpoint=base+'/oidc/module.php/quati/';
const privateScopes='openid email profile goootech:cpf goootech:avatar';
const fixtures=()=>JSON.parse(readFileSync('var/e2e/profile-users.json','utf8'));
async function login(page,email='profile-owner@example.test'){
 await page.getByLabel('E-mail',{exact:true}).fill(email);await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();
}
async function issue(page,{email='profile-owner@example.test',scope=privateScopes,client='mutum-web'}={}){
 const verifier=randomBytes(32).toString('base64url'),nonce=randomBytes(24).toString('hex'),state=randomBytes(24).toString('hex');
 const redirect=client==='mutum-web'?'https://127.0.0.1:18443/oidc/callback':'https://127.0.0.1:18443/rp-external/callback';
 // Synthetic RP callback captured by the test backend; no OIDC tokens enter browser JS.
 const callback=page.route('https://127.0.0.1:18443/oidc/callback?*',route=>route.fulfill({status:200,contentType:'text/plain',body:'Callback do teste'}));await callback;
 const p=new URLSearchParams({client_id:client,response_type:'code',scope,redirect_uri:redirect,state,nonce,code_challenge:createHash('sha256').update(verifier).digest('base64url'),code_challenge_method:'S256'});
 await page.goto(base+'/oidc/module.php/oidc/authorization?'+p);
 if(new URL(page.url()).pathname==='/entrar')await login(page,email);
 if(client!=='mutum-web')await page.getByRole('button',{name:'Continuar com esta conta'}).click();
 await expect(page).toHaveURL(new RegExp('/'+(client==='mutum-web'?'oidc':'rp-external')+'/callback\\?'));
 const cb=new URL(page.url());expect(cb.searchParams.get('state')).toBe(state);
 const {secret}=JSON.parse(readFileSync('var/e2e/client-secret.json','utf8'));
 const r=await page.request.post(base+'/oidc/module.php/oidc/token',{headers:{Authorization:'Basic '+Buffer.from(client+':'+secret).toString('base64')},form:{grant_type:'authorization_code',client_id:client,code:cb.searchParams.get('code'),redirect_uri:redirect,code_verifier:verifier}});expect(r.status(),await r.text()).toBe(200);
 const tokens=await r.json();const verify=spawnSync('php',['tests/verify-id-token.php'],{input:JSON.stringify({id_token:tokens.id_token,nonce,audience:client}),encoding:'utf8'});expect(verify.status,verify.stderr).toBe(0);return tokens;
}
const auth=token=>({Authorization:'Bearer '+token});
function fault(action,token,extra={}){const r=spawnSync('php',['tests/profile-fault.php'],{input:JSON.stringify({action,token,...extra}),encoding:'utf8'});expect(r.status,r.stderr).toBe(0);return JSON.parse(r.stdout);}
const jwt=t=>JSON.parse(Buffer.from(t.split('.')[1],'base64url'));
async function photo(page,color){
 const image=spawnSync('php',['-r','$i=imagecreatetruecolor(80,80);imagefill($i,0,0,'+color+');imagepng($i);'],{encoding:null});expect(image.status).toBe(0);
 await page.goto(base+'/conta?secao=perfil');await page.getByRole('link',{name:'Alterar foto do perfil'}).click();const dialog=page.getByRole('dialog',{name:'Foto do perfil'});await dialog.getByLabel('Escolher foto').setInputFiles({name:'perfil.png',mimeType:'image/png',buffer:image.stdout});await dialog.getByRole('button',{name:'Salvar foto'}).click();await expect(page.getByRole('status')).toContainText('Foto atualizada.');
}
test('perfil oficial com escopos privados preserva SSO e não vaza CPF em tokens, userinfo, URLs ou logs',async({page})=>{
 const urls=[];page.on('request',r=>urls.push(r.url()));const tokens=await issue(page);const owner=fixtures()['profile-owner@example.test'];
 const response=await page.request.get(endpoint+'profile',{headers:auth(tokens.access_token)});expect(response.status()).toBe(200);expect(await response.json()).toEqual({iss:base,sub:owner.id,cpf:owner.cpf,cpf_verified:false});expect(response.headers()['cache-control']).toContain('no-store');expect(response.headers()['access-control-allow-origin']).toBeUndefined();
 for(const token of [tokens.access_token,tokens.id_token]){const claims=jwt(token);expect(claims.cpf).toBeUndefined();expect(claims.picture).toBeUndefined();expect(JSON.stringify(claims)).not.toContain(owner.cpf);}
 const info=await page.request.get(base+'/oidc/module.php/oidc/userinfo',{headers:auth(tokens.access_token)});expect(info.status()).toBe(200);expect((await info.json()).sub).toBe(owner.id);expect(await info.text()).not.toContain(owner.cpf);
  expect((await info.json()).picture).toBeUndefined();
  if(process.env.QUATI_E2E_MYSQL_FILE)expect(fault('stored-cpf',tokens.access_token,{cpf:owner.cpf}).contains_cpf).toBe(false);
  else expect(readFileSync(readFileSync('var/e2e/op-db-path.txt','utf8')).includes(Buffer.from(owner.cpf))).toBe(false);
 expect(urls.join('\n')).not.toContain(owner.cpf);expect(urls.join('\n')).not.toContain(tokens.access_token);expect(JSON.stringify(await page.context().cookies())).not.toContain(owner.cpf);
 for(const file of readdirSync('var/private/security').filter(f=>f.endsWith('.jsonl')))expect(readFileSync('var/private/security/'+file,'utf8')).not.toContain(owner.cpf);
});
test('tokens sem escopo, externos, inválidos, expirados, issuer e audience incorretos não acessam dados',async({page})=>{
 const minimal=await issue(page,{scope:'openid email profile'});
 for(const path of ['profile','avatar'])expect((await page.request.get(endpoint+path,{headers:auth(minimal.access_token)})).status()).toBe(403);
 const forgedScopes=fault('scope',minimal.access_token).token;expect((await page.request.get(endpoint+'profile',{headers:auth(forgedScopes)})).status()).toBe(401);
 const external=await issue(page,{client:'test-external',scope:'openid email profile'});for(const path of ['profile','avatar'])expect((await page.request.get(endpoint+path,{headers:auth(external.access_token)})).status()).toBe(403);
 const tokens=await issue(page);
 for(const token of ['invalid-token',tokens.id_token,...['issuer','audience','subject','expired'].map(mode=>fault(mode,tokens.access_token).token)])for(const path of ['profile','avatar']){const r=await page.request.get(endpoint+path,{headers:auth(token)});expect(r.status()).toBe(401);expect(await r.json()).toEqual({error:'invalid_token'});}
});
test('cliente externo não pode solicitar os escopos internos e não recebe consentimento para CPF',async({page})=>{
 const p=new URLSearchParams({client_id:'test-external',response_type:'code',scope:privateScopes,redirect_uri:'https://127.0.0.1:18443/rp-external/callback',state:randomBytes(24).toString('hex'),nonce:randomBytes(24).toString('hex'),code_challenge:'a'.repeat(43),code_challenge_method:'S256'});
 const denied=await page.goto(base+'/oidc/module.php/oidc/authorization?'+p);expect(denied.status()).toBe(400);expect(page.url()).not.toContain('/sso/autorizar');expect(page.url()).not.toContain('/conta');
});
test('foto nova, trocada, removida e isolamento entre contas sem seletores de usuário',async({page,browser})=>{
 const tokens=await issue(page);const headers=auth(tokens.access_token);let missing=await page.request.get(endpoint+'avatar',{headers});expect(missing.status()).toBe(404);expect(await missing.json()).toEqual({error:'avatar_not_found'});
 await photo(page,16711680);const red=await page.request.get(endpoint+'avatar',{headers});expect(red.status()).toBe(200);expect(red.headers()['content-type']).toBe('image/jpeg');expect(red.headers()['cache-control']).toContain('no-store');expect(red.headers().etag).toBeUndefined();expect((await red.body()).length).toBeLessThanOrEqual(1048576);
 const other=await browser.newContext({ignoreHTTPSErrors:true});try{const second=await other.newPage();const otherTokens=await issue(second,{email:'profile-other@example.test'});expect((await second.request.get(endpoint+'avatar',{headers:auth(otherTokens.access_token)})).status()).toBe(404);const info=await second.request.get(endpoint+'profile',{headers:auth(otherTokens.access_token)});expect((await info.json()).cpf).toBe(fixtures()['profile-other@example.test'].cpf);}finally{await other.close();}
 for(const query of ['?sub='+fixtures()['profile-other@example.test'].id,'?user_id='+fixtures()['profile-owner@example.test'].id,'?cpf=123','?email=other@example.test','?access_token='+tokens.access_token])expect((await page.request.get(endpoint+'avatar'+query,{headers})).status()).toBe(400);
 await photo(page,255);const blue=await page.request.get(endpoint+'avatar',{headers:{...headers,'If-None-Match':'*','If-Modified-Since':new Date().toUTCString()}});expect(blue.status()).toBe(200);expect(await blue.body()).not.toEqual(await red.body());
 await page.getByRole('link',{name:'Alterar foto do perfil'}).click();await page.getByRole('dialog',{name:'Foto do perfil'}).getByRole('button',{name:'Remover foto'}).click();await expect(page.getByRole('status')).toContainText('Foto removida.');missing=await page.request.get(endpoint+'avatar',{headers});expect(missing.status()).toBe(404);
});
test('sessão revogada, token revogado, vínculo expirado e cliente desabilitado falham imediatamente',async({page})=>{
 let tokens=await issue(page);fault('disable-client',tokens.access_token);try{expect((await page.request.get(endpoint+'profile',{headers:auth(tokens.access_token)})).status()).toBe(401);}finally{fault('enable-client',tokens.access_token);}
 fault('revoke-token',tokens.access_token);expect((await page.request.get(endpoint+'profile',{headers:auth(tokens.access_token)})).status()).toBe(401);
 tokens=await issue(page);fault('expire-binding',tokens.access_token);expect((await page.request.get(endpoint+'avatar',{headers:auth(tokens.access_token)})).status()).toBe(401);
 tokens=await issue(page);await page.goto(base+'/conta?secao=dispositivos');await page.getByRole('button',{name:'Encerrar',exact:true}).first().click();for(const path of ['profile','avatar'])expect((await page.request.get(endpoint+path,{headers:auth(tokens.access_token)})).status()).toBe(401);
});
test('recursos privados não aceitam cookies de portal, Origin, navegador ou token em parâmetros',async({page})=>{
 const tokens=await issue(page);for(const path of ['profile','avatar']){expect((await page.request.get(endpoint+path)).status()).toBe(401);for(const headers of [{...auth(tokens.access_token),Origin:'https://mutum.goootech.net'},{...auth(tokens.access_token),'Sec-Fetch-Mode':'cors'}])expect((await page.request.get(endpoint+path,{headers})).status()).toBe(400);expect((await page.request.post(endpoint+path,{headers:auth(tokens.access_token)})).status()).toBe(400);}
});
test('Gerenciar empresas segue o mesmo endereço fixo no desktop e no drawer com foco visível',async({page})=>{
 await page.goto(base+'/entrar');await login(page);await page.goto(base+'/conta');
 for(const width of [1440,390,320]){
  await page.setViewportSize({width,height:900});
  if(width<=800)await page.getByRole('button',{name:'Abrir navegação',exact:true}).click();
  const link=page.locator((width>800?'.account-nav':'.account-drawer-nav')+' a[href="https://mutum.goootech.net/entrar"]');
  await expect(link).toBeVisible();await link.focus();await page.keyboard.press('Shift+Tab');await page.keyboard.press('Tab');await expect(link).toBeFocused();
  expect(await link.evaluate(n=>getComputedStyle(n).outlineStyle)).not.toBe('none');
  expect(await link.getAttribute('href')).toBe('https://mutum.goootech.net/entrar');
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
  await page.screenshot({path:'var/e2e-results/central-navigation-'+width+'.png',fullPage:true});
  if(width<=800)await page.keyboard.press('Escape');
 }
 await page.route('https://mutum.goootech.net/entrar',r=>r.fulfill({status:200,body:'Entrada do produto'}));
 await page.getByRole('button',{name:'Abrir navegação',exact:true}).click();
 await page.locator('.account-drawer-nav a[href="https://mutum.goootech.net/entrar"]').click();
 await expect(page).toHaveURL('https://mutum.goootech.net/entrar');
});

test('escopos de CPF e foto são independentes e consentimento explícito continua obrigatório quando solicitado',async({page})=>{
 const cpf=await issue(page,{scope:'openid goootech:cpf'});expect((await page.request.get(endpoint+'profile',{headers:auth(cpf.access_token)})).status()).toBe(200);expect((await page.request.get(endpoint+'avatar',{headers:auth(cpf.access_token)})).status()).toBe(403);
 const avatar=await issue(page,{scope:'openid goootech:avatar'});expect((await page.request.get(endpoint+'profile',{headers:auth(avatar.access_token)})).status()).toBe(403);expect((await page.request.get(endpoint+'avatar',{headers:auth(avatar.access_token)})).status()).toBe(404);
 const verifier=randomBytes(32).toString('base64url');const p=new URLSearchParams({client_id:'mutum-web',response_type:'code',scope:privateScopes,prompt:'consent',redirect_uri:'https://127.0.0.1:18443/oidc/callback',state:randomBytes(24).toString('hex'),nonce:randomBytes(24).toString('hex'),code_challenge:createHash('sha256').update(verifier).digest('base64url'),code_challenge_method:'S256'});await page.goto(base+'/oidc/module.php/oidc/authorization?'+p);await expect(page.getByRole('heading',{name:'Continuar para Mutum oficial',exact:true})).toBeVisible();await expect(page.locator('[data-sso-return]')).toHaveCount(0);await expect(page.locator('.single-panel li')).toContainText(['Identificador da conta','E-mail confirmado','Nome','CPF cadastrado (sem verificação documental)','Foto do perfil']);await page.getByRole('button',{name:'Continuar com esta conta'}).click();await expect(page).toHaveURL(/\/oidc\/callback\?/);
});
