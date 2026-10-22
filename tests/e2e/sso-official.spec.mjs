import {test,expect,chromium} from '@playwright/test';
import {readFileSync,mkdtempSync} from 'node:fs';
import {spawnSync} from 'node:child_process';
import {randomBytes,createHash} from 'node:crypto';
const op='https://localhost:18443',rp='https://127.0.0.1:18443';
async function login(page,email='official@example.test'){
 await expect(page.getByLabel('E-mail',{exact:true})).toBeVisible();await page.getByLabel('E-mail',{exact:true}).fill(email);await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();
}
function fault(action,request){const r=spawnSync('php',['tests/oidc-fault.php'],{input:JSON.stringify({action,request}),encoding:'utf8'});expect(r.status,r.stderr).toBe(0);return JSON.parse(r.stdout);}
for(const profile of ['normal','anônimo'])test('produto oficial sem cliques intermediários, sessão ativa e logout local: '+profile,async({browser})=>{
 const context=profile==='normal'?await chromium.launchPersistentContext(mkdtempSync(process.cwd()+'/var/profile-'),{headless:true,ignoreHTTPSErrors:true}):await browser.newContext({ignoreHTTPSErrors:true});
 try{
  const page=await context.newPage();let paths=[],processed;
  page.on('request',r=>{const u=new URL(r.url());if(r.isNavigationRequest()){paths.push(u.pathname);expect(u.searchParams.has('ticket')).toBe(false);if(u.searchParams.has('AuthProcId'))processed=u.href;}});
  await page.goto(rp+'/rp-official/start');await login(page);await expect(page).toHaveURL(rp+'/app');await expect(page.getByRole('heading',{name:'Minhas empresas'})).toBeVisible();
  paths=[];await page.getByRole('link',{name:'Entrar novamente'}).click();await expect(page).toHaveURL(rp+'/app');expect(paths).not.toContain('/entrar');expect(processed).toBeTruthy();
  const replay=await context.request.get(processed,{maxRedirects:0});expect(replay.status()).toBe(400);
  await page.getByRole('button',{name:'Sair do produto'}).click();await expect(page.getByRole('link',{name:'Entrar',exact:true})).toBeVisible();paths=[];await page.getByRole('link',{name:'Entrar',exact:true}).click();await expect(page).toHaveURL(rp+'/app');expect(paths).not.toContain('/entrar');
 }finally{await context.close();}
});
test('MFA obrigatório termina antes do retorno automático oficial',async({page})=>{
 await page.goto(rp+'/rp-official/start');await login(page,'mfa-official@example.test');await expect(page.getByRole('heading',{name:'Confirme que é você'})).toBeVisible();expect(page.url()).not.toBe(rp+'/app');const codes=JSON.parse(readFileSync('var/e2e/official-mfa.json','utf8')).recovery;await page.getByLabel('Código do autenticador ou de recuperação').fill(codes[0]);await page.getByRole('button',{name:'Confirmar',exact:true}).click();await expect(page).toHaveURL(rp+'/app');
});
test('prompt consent exige confirmação em cada solicitação oficial mesmo com sessão ativa',async({page})=>{
 await page.goto(rp+'/rp-official/start');await login(page);await expect(page).toHaveURL(rp+'/app');
 for(let i=0;i<2;i++){
  await page.goto(rp+'/rp-official/start?prompt=consent');await expect(page.getByRole('heading',{name:'Continuar para Mutum oficial',exact:true})).toBeVisible();await expect(page.locator('[data-sso-return]')).toHaveCount(0);await page.getByRole('button',{name:'Continuar com esta conta'}).click();await expect(page).toHaveURL(rp+'/app');
 }
});
test('nome e endereço semelhantes ao produto oficial não autorizam cliente externo',async({page})=>{
 await page.goto(rp+'/rp-official/start');await login(page);await expect(page).toHaveURL(rp+'/app');const v=randomBytes(32).toString('base64url');const p=new URLSearchParams({client_id:'test-external',redirect_uri:rp+'/rp-external/callback',response_type:'code',scope:'openid email profile',state:randomBytes(24).toString('hex'),nonce:randomBytes(24).toString('hex'),code_challenge:createHash('sha256').update(v).digest('base64url'),code_challenge_method:'S256',official:'1'});
 await page.goto(op+'/oidc/module.php/oidc/authorization?'+p);await expect(page.getByRole('heading',{name:'Continuar para Mutum de teste',exact:true})).toBeVisible();await expect(page.locator('[data-sso-return]')).toHaveCount(0);await page.getByRole('button',{name:'Continuar com esta conta'}).click();await expect(page).toHaveURL(/\/rp-external\/callback\?/);
});
test('callback fora da política e escopo proibido do cliente oficial falham sem liberar painel',async({page})=>{
 for(const bad of [{redirect_uri:rp+'/disallowed/callback'},{scope:'openid offline_access'}]){
  const v=randomBytes(32).toString('base64url');const p=new URLSearchParams({client_id:'mutum-web',redirect_uri:rp+'/oidc/callback',response_type:'code',scope:'openid email profile',state:randomBytes(24).toString('hex'),nonce:randomBytes(24).toString('hex'),code_challenge:createHash('sha256').update(v).digest('base64url'),code_challenge_method:'S256',...bad});const r=await page.goto(op+'/oidc/module.php/oidc/authorization?'+p);expect(r.status()).toBeGreaterThanOrEqual(400);expect(page.url()).not.toContain('/app');
 }
});
for(const mode of ['revoke','expire-session'])test('nova entrada exige autenticação após '+mode,async({page})=>{
 let request;page.on('request',r=>{if(r.url().endsWith('/quati/resume'))request=new URLSearchParams(r.postData()).get('request');});await page.goto(rp+'/rp-official/start');await login(page);await expect(page).toHaveURL(rp+'/app');expect(request).toBeTruthy();fault(mode,request);await page.goto(rp+'/rp-official/start');await expect(page.getByLabel('E-mail',{exact:true})).toBeVisible();await login(page);await expect(page).toHaveURL(rp+'/app');
});
test('JavaScript bloqueado mantém recuperação por POST e CSRF sem tickets na URL',async({page})=>{
 await page.route('**/assets/app.js*',route=>route.abort());await page.goto(rp+'/rp-official/start');await login(page);const approval=page.locator('[data-sso-return]');await expect(approval).toHaveAttribute('method','post');await expect(approval.locator('[name=_csrf_token]')).toHaveCount(1);await expect(approval.locator('[name=ticket]')).toHaveCount(0);await page.getByRole('button',{name:'Continuar com esta conta'}).click();await expect(page.locator('[data-sso-return] input[name=ticket]')).toHaveCount(1);expect(new URL(page.url()).searchParams.has('ticket')).toBe(false);await page.getByRole('button',{name:'Voltar ao produto'}).click();await expect(page).toHaveURL(rp+'/app');
});

test('prompt none de cliente externo com sessão ativa retorna consent_required sem conceder acesso',async({page})=>{
 await page.goto(rp+'/rp-official/start');await login(page);await expect(page).toHaveURL(rp+'/app');const v=randomBytes(32).toString('base64url'),state=randomBytes(24).toString('hex');const p=new URLSearchParams({client_id:'test-external',redirect_uri:rp+'/rp-external/callback',response_type:'code',scope:'openid',state,nonce:randomBytes(24).toString('hex'),code_challenge:createHash('sha256').update(v).digest('base64url'),code_challenge_method:'S256',prompt:'none'});await page.goto(op+'/oidc/module.php/oidc/authorization?'+p);await expect(page).toHaveURL(/\/rp-external\/callback\?/);const result=new URL(page.url());expect(result.searchParams.get('error')).toBe('consent_required');expect(result.searchParams.get('state')).toBe(state);expect(result.searchParams.has('code')).toBe(false);
});

test('prompt none oficial usa sessão válida e recusa sessão revogada sem abrir formulário de login',async({page})=>{
 let request;const paths=[];page.on('request',r=>{if(r.isNavigationRequest())paths.push(new URL(r.url()).pathname);if(r.url().endsWith('/quati/resume'))request=new URLSearchParams(r.postData()).get('request');});await page.goto(rp+'/rp-official/start');await login(page);await expect(page).toHaveURL(rp+'/app');paths.length=0;await page.goto(rp+'/rp-official/start?prompt=none');await expect(page).toHaveURL(rp+'/app');expect(paths).not.toContain('/entrar');fault('revoke',request);paths.length=0;await page.goto(rp+'/rp-official/start?prompt=none');await expect(page).toHaveURL(/\/oidc\/callback\?error=login_required/);expect(paths).not.toContain('/entrar');await expect(page.getByLabel('E-mail',{exact:true})).toHaveCount(0);
});
