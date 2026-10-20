import {test,expect} from '@playwright/test';
import {randomBytes,createHash} from 'node:crypto';
import {spawnSync} from 'node:child_process';
test('OIDC real: discovery, Code + PKCE, identidade e rejeição de replay',async({page,request})=>{
 const discovery=await request.get('/oidc/module.php/oidc/.well-known/openid-configuration');expect(discovery.status(),await discovery.text()).toBe(200);const d=await discovery.json();expect(d.issuer).toBe('https://localhost:18443');expect(d.response_types_supported).toEqual(['code']);expect(d.code_challenge_methods_supported).toEqual(['S256']);
 const verifier=randomBytes(32).toString('base64url');const state=randomBytes(24).toString('hex');const nonce=randomBytes(24).toString('hex');
 const params=new URLSearchParams({client_id:'test-rp',response_type:'code',scope:'openid email profile',redirect_uri:'https://localhost:18443/rp/callback',state,nonce,code_challenge:createHash('sha256').update(verifier).digest('base64url'),code_challenge_method:'S256'});
 await page.goto(d.authorization_endpoint+'?'+params);await expect(page).toHaveURL(/\/entrar$/);await page.getByLabel('E-mail',{exact:true}).fill('claudio@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();await expect(page).toHaveURL(/\/sso\/autorizar/);await expect(page.getByRole('heading',{name:'Continuar para RP de teste',exact:true})).toBeVisible();await expect(page.locator('.single-panel .hint')).toHaveText('https://localhost:18443');await expect(page.locator('.single-panel li')).toHaveText(['Identificador da conta','E-mail confirmado','Nome']);await page.screenshot({path:'var/e2e-results/sso-registered-client.png',fullPage:true});await page.getByRole('button',{name:'Continuar com esta conta'}).click();await page.getByRole('button',{name:'Voltar ao produto'}).click();await expect(page).toHaveURL(/\/rp\/callback\?/);
 const callback=new URL(page.url());expect(callback.searchParams.get('state')).toBe(state);const code=callback.searchParams.get('code');expect(code).toBeTruthy();
 const body={grant_type:'authorization_code',client_id:'test-rp',redirect_uri:'https://localhost:18443/rp/callback',code,code_verifier:verifier};const tokenResponse=await request.post(d.token_endpoint,{form:body});expect(tokenResponse.status()).toBe(200);const tokens=await tokenResponse.json();expect(tokens.id_token).toBeTruthy();expect(tokens.refresh_token).toBeUndefined();
 const checked=spawnSync('php',['tests/verify-id-token.php'],{input:JSON.stringify({id_token:tokens.id_token,nonce}),encoding:'utf8'});expect(checked.status,checked.stderr).toBe(0);const constraints=spawnSync('php',['tests/token-constraints.php'],{encoding:'utf8'});expect(constraints.status,constraints.stderr).toBe(0);
 const claims=JSON.parse(checked.stdout);expect(claims.iss).toBe(d.issuer);expect(claims.sub).toMatch(/^[a-f0-9]{32}$/);
 const info=await request.get(d.userinfo_endpoint,{headers:{Authorization:'Bearer '+tokens.access_token}});expect(info.status()).toBe(200);expect((await info.json()).sub).toBe(claims.sub);
 const idAsAccess=await request.get(d.userinfo_endpoint,{headers:{Authorization:'Bearer '+tokens.id_token}});expect(idAsAccess.status()).toBe(401);
 // Second registered app uses the existing Quati/OP session; no password form is shown.
 const v2=randomBytes(32).toString('base64url'),n2=randomBytes(24).toString('hex'),s2=randomBytes(24).toString('hex');
 const p2=new URLSearchParams({client_id:'test-rp-two',response_type:'code',scope:'openid email profile',redirect_uri:'https://localhost:18443/rp-two/callback',state:s2,nonce:n2,code_challenge:createHash('sha256').update(v2).digest('base64url'),code_challenge_method:'S256'});
 await page.goto(d.authorization_endpoint+'?'+p2);await expect(page).toHaveURL(/\/rp-two\/callback\?/);const c2=new URL(page.url());expect(c2.searchParams.get('state')).toBe(s2);
 const t2=await request.post(d.token_endpoint,{form:{grant_type:'authorization_code',client_id:'test-rp-two',redirect_uri:'https://localhost:18443/rp-two/callback',code:c2.searchParams.get('code'),code_verifier:v2}});expect(t2.status()).toBe(200);const tokens2=await t2.json();
 const checked2=spawnSync('php',['tests/verify-id-token.php'],{input:JSON.stringify({id_token:tokens2.id_token,nonce:n2,audience:'test-rp-two'}),encoding:'utf8'});expect(checked2.status,checked2.stderr).toBe(0);expect(JSON.parse(checked2.stdout).sub).toBe(claims.sub);
 const info2=await request.get(d.userinfo_endpoint,{headers:{Authorization:'Bearer '+tokens2.access_token}});expect(info2.status()).toBe(200);expect((await info2.json()).email).toBe('claudio@example.test');
 await page.goto('/conta?secao=dispositivos');await page.getByRole('button',{name:'Encerrar',exact:true}).first().click();
 const revoked=await request.get(d.userinfo_endpoint,{headers:{Authorization:'Bearer '+tokens2.access_token}});expect(revoked.status()).toBe(401);
 const replay=await request.post(d.token_endpoint,{form:body});expect(replay.status()).toBeGreaterThanOrEqual(400);

});
test('OIDC recusa implicit, PKCE plain, callback não registrado e refresh',async({request})=>{
 const base={client_id:'test-rp',response_type:'code',scope:'openid',state:'s'.repeat(32),nonce:'n'.repeat(32),code_challenge:'a'.repeat(43),code_challenge_method:'S256',redirect_uri:'https://localhost:18443/rp/callback'};
 for(const bad of [{response_type:'token'},{code_challenge_method:'plain'},{redirect_uri:'https://attacker.example/callback'}]){const response=await request.get('/oidc/module.php/oidc/authorization',{params:{...base,...bad},maxRedirects:0});expect(response.status()).toBeGreaterThanOrEqual(400);}
 const refresh=await request.post('/oidc/module.php/oidc/token',{form:{grant_type:'refresh_token',refresh_token:'invalid',client_id:'test-rp'}});expect(refresh.status()).toBe(400);
});

test('OIDC S256 rejeita code_verifier incorreto',async({page,request})=>{
 const verifier=randomBytes(32).toString('base64url');const params=new URLSearchParams({client_id:'test-rp',response_type:'code',scope:'openid',redirect_uri:'https://localhost:18443/rp/callback',state:randomBytes(24).toString('hex'),nonce:randomBytes(24).toString('hex'),code_challenge:createHash('sha256').update(verifier).digest('base64url'),code_challenge_method:'S256'});
 await page.goto('/oidc/module.php/oidc/authorization?'+params);await page.getByLabel('E-mail',{exact:true}).fill('claudio@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();await page.getByRole('button',{name:'Continuar com esta conta'}).click();await page.getByRole('button',{name:'Voltar ao produto'}).click();await expect(page).toHaveURL(/\/rp\/callback\?/);
 const code=new URL(page.url()).searchParams.get('code');const response=await request.post('/oidc/module.php/oidc/token',{form:{grant_type:'authorization_code',client_id:'test-rp',redirect_uri:'https://localhost:18443/rp/callback',code,code_verifier:randomBytes(32).toString('base64url')}});expect(response.status()).toBeGreaterThanOrEqual(400);const answer=await response.json();expect(answer.access_token).toBeUndefined();
});
