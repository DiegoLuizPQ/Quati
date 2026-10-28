import {test,expect} from './fixtures.mjs';
import {spawnSync,spawn} from 'node:child_process';
import {randomBytes,createHash} from 'node:crypto';
import {readFileSync,writeFileSync} from 'node:fs';
const origin='https://localhost:18443';
test.skip(process.env.QUATI_E2E_CONTINUITY!=='1','Use --quati-continuity for the private clock-controlled suite');
const env=()=>JSON.parse(readFileSync('var/e2e/continuity-environment.json','utf8'));
const base=()=>Number(readFileSync('var/e2e/clock-base.txt','utf8'));
function clock(seconds){writeFileSync('var/e2e/clock.txt',new Date((base()+seconds)*1000).toISOString().slice(0,19).replace('T',' '));}
test.beforeEach(()=>{if(process.env.QUATI_E2E_CLOCK_LIBRARY)clock(0);});
const claims=token=>JSON.parse(Buffer.from(token.split('.')[1],'base64url'));
function state(action,token){const r=spawnSync('php',['tests/continuity-state.php'],{env:env(),input:JSON.stringify({action,token}),encoding:'utf8'});expect(r.status,r.stderr).toBe(0);return JSON.parse(r.stdout);}
async function issue(page,email='profile-owner@example.test'){
 const verifier=randomBytes(32).toString('base64url'),nonce=randomBytes(24).toString('hex'),state=randomBytes(24).toString('hex');
 await page.route('https://127.0.0.1:18443/oidc/callback?*',r=>r.fulfill({status:200,body:'Callback'}));
 const q=new URLSearchParams({client_id:'mutum-web',response_type:'code',scope:'openid email profile goootech:cpf goootech:avatar goootech:session',redirect_uri:'https://127.0.0.1:18443/oidc/callback',state,nonce,code_challenge_method:'S256',code_challenge:createHash('sha256').update(verifier).digest('base64url')});
 await page.goto(origin+'/oidc/module.php/oidc/authorization?'+q);await page.getByLabel('E-mail',{exact:true}).fill(email);await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();
 if(email==='mfa-official@example.test'){await expect(page.getByRole('heading',{name:'Confirme que é você'})).toBeVisible();await page.getByLabel('Código do autenticador ou de recuperação').fill(JSON.parse(readFileSync('var/e2e/official-mfa.json','utf8')).recovery[0]);await page.getByRole('button',{name:'Confirmar',exact:true}).click();}
 await expect(page).toHaveURL(/\/oidc\/callback\?/);
 const secret=JSON.parse(readFileSync('var/e2e/client-secret.json','utf8')).secret;
 const header={Authorization:'Basic '+Buffer.from('mutum-web:'+secret).toString('base64')};
 const r=await page.request.post(origin+'/oidc/module.php/oidc/token',{headers:header,form:{grant_type:'authorization_code',code:new URL(page.url()).searchParams.get('code'),client_id:'mutum-web',redirect_uri:'https://127.0.0.1:18443/oidc/callback',code_verifier:verifier}});
 expect(r.status()).toBe(200);const tokens=await r.json();expect(typeof tokens.refresh_token).toBe('string');expect(tokens.expires_in).toBe(300);expect(claims(tokens.access_token).exp-claims(tokens.access_token).iat).toBe(300);return {tokens,header};
}
test('native continuity rotation and replay',async({page})=>{
 const {tokens,header}=await issue(page);
 const call=t=>page.request.post(origin+'/oidc/module.php/oidc/token',{headers:header,form:{grant_type:'refresh_token',refresh_token:t}});
 const r=await call(tokens.refresh_token);expect(r.status()).toBe(200);const next=await r.json();expect(next.refresh_token).not.toBe(tokens.refresh_token);expect(next.expires_in).toBeLessThanOrEqual(300);
 expect((await call(tokens.refresh_token)).status()).toBe(400);
 expect((await call(next.refresh_token)).status()).toBe(400);
 expect(state('revoked-bindings',tokens.refresh_token).unrevoked_bindings).toBe(0);
 expect((await page.request.get(origin+'/oidc/module.php/oidc/userinfo',{headers:{Authorization:'Bearer '+next.access_token}})).status()).toBe(401);
});

const renew=(page,header,token,scope)=>page.request.post(origin+'/oidc/module.php/oidc/token',{headers:header,form:{grant_type:'refresh_token',refresh_token:token,...(scope?{scope}:{})}});
async function rotated(page,header,tokens){const r=await renew(page,header,tokens.refresh_token);expect(r.status()).toBe(200);const next=await r.json();expect(claims(next.access_token).sub).toBe(claims(tokens.access_token).sub);expect(next.id_token).toBeUndefined();expect(next.session_expires_at).toBe(tokens.session_expires_at);return next;}
async function signal(page,header,tokens){const c=await page.request.post(origin+'/oidc/module.php/quati/activity-challenge',{headers:header,form:{access_token:tokens.access_token}});expect(c.status()).toBe(200);const challenge=(await c.json()).challenge;const r=await page.request.post(origin+'/oidc/module.php/quati/activity',{headers:header,form:{access_token:tokens.access_token,challenge}});expect(r.status()).toBe(200);return {challenge,result:await r.json()};}
const userinfo=(page,tokens)=>page.request.get(origin+'/oidc/module.php/oidc/userinfo',{headers:{Authorization:'Bearer '+tokens.access_token}});
function worker(input){return new Promise((resolve,reject)=>{const p=spawn('php',['tests/continuity-worker.php'],{env:env(),stdio:['pipe','pipe','pipe']});let out='',err='';p.stdout.on('data',b=>out+=b);p.stderr.on('data',b=>err+=b);p.on('error',reject);p.on('close',code=>{if(code!==0)reject(new Error('isolated worker failed: '+err));else try{const result=JSON.parse(out);for(const line of err.split('\n')){try{const d=JSON.parse(line);if(d.stage==='continuity_renew'&&typeof d.error_class==='string')result.failure_class=/^(?:Doctrine\\DBAL\\Exception\\(?:DeadlockException|LockWaitTimeoutException)|App\\Service\\OidcContinuityReplay|RuntimeException|League\\OAuth2\\Server\\Exception\\OAuthServerException)$/.test(d.error_class)?d.error_class:'unclassified';}catch{}}resolve(result);}catch{reject(new Error('invalid worker response'));}});p.stdin.end(JSON.stringify(input));});}
test('idle 5/15/30/59: refresh alone never counts as human activity, expires exactly at 60',async({page})=>{
 const {tokens:initial,header}=await issue(page);let tokens=initial;
 for(const minute of [5,15,30,59]){clock(minute*60);expect((await userinfo(page,tokens)).status()).toBe(401);tokens=await rotated(page,header,tokens);const s=state('inspect',tokens.refresh_token);expect(Number(s.session.last_seen)).toBe(base());expect(s.human_at).toBe(base());expect((await userinfo(page,tokens)).status()).toBe(200);}
 clock(3600);expect(claims(tokens.access_token).exp).toBeGreaterThan(base()+3600);expect((await renew(page,header,tokens.refresh_token)).status()).toBe(400);expect((await userinfo(page,tokens)).status()).toBe(401);
});
test('human work at 5/15/30/59, return after 59 idle minutes, then expiry at 60',async({page})=>{
 const {tokens:initial,header}=await issue(page);let tokens=initial;
 for(const minute of [5,15,30,59]){clock(minute*60);tokens=await rotated(page,header,tokens);const s=await signal(page,header,tokens);expect(s.result.idle_deadline).toBe(base()+minute*60+3600);expect(Number(state('inspect',tokens.refresh_token).session.last_seen)).toBe(base()+minute*60);}
 clock(59*60+3540);tokens=await rotated(page,header,tokens);expect((await userinfo(page,tokens)).status()).toBe(200);
 clock(59*60+3600);expect((await renew(page,header,tokens.refresh_token)).status()).toBe(400);expect((await userinfo(page,tokens)).status()).toBe(401);
});
test('12-hour absolute cap holds even with ongoing work and native token expiry is capped',async({page})=>{
 const {tokens:initial,header}=await issue(page);let tokens=initial;
 for(let minute=30;minute<=690;minute+=30){clock(minute*60);tokens=await rotated(page,header,tokens);await signal(page,header,tokens);}
 clock(43140);tokens=await rotated(page,header,tokens);const s=await signal(page,header,tokens);expect(s.result.idle_deadline).toBe(base()+43200);expect(tokens.expires_in).toBe(60);expect(claims(tokens.access_token).exp).toBe(base()+43200);
 clock(43200);expect((await renew(page,header,tokens.refresh_token)).status()).toBe(400);expect((await userinfo(page,tokens)).status()).toBe(401);
});
test('independent PHP workers: one winner, replay revokes winner and the entire family',async({page})=>{
 const {tokens,header}=await issue(page);const barrier='continuity-race-'+randomBytes(12).toString('hex');const results=await Promise.all([worker({token:tokens.refresh_token,barrier}),worker({token:tokens.refresh_token,barrier})]);expect(results[0].pid).not.toBe(results[1].pid);expect(results.map(r=>r.status).sort(),results.map(r=>r.failure_class||'none').join(', ')).toEqual([200,400]);const winner=results.find(r=>r.status===200).body;expect((await renew(page,header,winner.refresh_token)).status()).toBe(400);expect((await userinfo(page,winner)).status()).toBe(401);
});
for(const action of ['revoke','credentials','block'])test('central '+action+' rejects renewal and current access',async({page})=>{
 const {tokens,header}=await issue(page);try{if(action==='revoke'){await page.goto(origin+'/conta');await page.getByLabel('Abrir menu da conta').click();await page.getByRole('button',{name:'Sair',exact:true}).click();await expect(page).toHaveURL(/\/entrar$/);}else state(action,tokens.refresh_token);expect((await renew(page,header,tokens.refresh_token)).status()).toBe(400);expect((await userinfo(page,tokens)).status()).toBe(401);}finally{if(action==='block')state('unblock',tokens.refresh_token);}
});
test('invalid client, unsupported scope and modified token cannot revoke a legitimate family',async({page})=>{
 const {tokens,header}=await issue(page);const bad={Authorization:'Basic '+Buffer.from('mutum-web:'+'wrong'.repeat(12)).toString('base64')};expect((await renew(page,bad,tokens.refresh_token)).status()).toBe(401);expect(state('inspect',tokens.refresh_token).revoked).toBe(false);
 expect((await worker({token:tokens.refresh_token,fault:'policy-deny'})).status).toBe(401);expect(state('inspect',tokens.refresh_token).revoked).toBe(false);
 const external={Authorization:'Basic '+Buffer.from('test-external:'+JSON.parse(readFileSync('var/e2e/client-secret.json','utf8')).secret).toString('base64')};expect((await renew(page,external,tokens.refresh_token)).status()).toBe(401);
 expect((await renew(page,header,tokens.refresh_token,'openid email offline_access')).status()).toBe(400);expect((await renew(page,header,tokens.refresh_token+'x')).status()).toBe(400);const next=await rotated(page,header,tokens);expect((await userinfo(page,next)).status()).toBe(200);
 const subsetResponse=await renew(page,header,next.refresh_token,'openid goootech:session');expect(subsetResponse.status()).toBe(200);const subset=await subsetResponse.json();expect(claims(subset.access_token).scopes).toEqual(['openid','goootech:session']);
 expect((await page.request.get(origin+'/oidc/module.php/quati/profile',{headers:{Authorization:'Bearer '+subset.access_token}})).status()).toBe(403);
 expect((await renew(page,header,subset.refresh_token,'openid goootech:session goootech:cpf')).status()).toBe(400);await rotated(page,header,subset);
});
test('activity challenge binds client/access and is one-use; no client timestamps or user IDs',async({page})=>{
 const {tokens,header}=await issue(page);clock(30);const {challenge}=await signal(page,header,tokens);clock(60);
 const replay=await page.request.post(origin+'/oidc/module.php/quati/activity',{headers:header,form:{access_token:tokens.access_token,challenge}});expect(replay.status()).toBe(400);expect(Number(state('inspect',tokens.refresh_token).session.last_seen)).toBe(base()+30);
 const forged=await page.request.post(origin+'/oidc/module.php/quati/activity',{headers:header,form:{access_token:tokens.access_token,challenge,timestamp:String(base()+10000),subject:'another-user'}});expect(forged.status()).toBe(400);
});
for(const side of ['central','native'])test(side+' database unavailable rolls back consumption and fails closed',async({page})=>{
 const {tokens,header}=await issue(page);try{state(side+'-failure',tokens.refresh_token);expect((await renew(page,header,tokens.refresh_token)).status()).toBe(503);}finally{state(side+'-restore',tokens.refresh_token);}const next=await rotated(page,header,tokens);expect((await userinfo(page,next)).status()).toBe(200);
});
test('lost central commit after native commit never publishes orphan access or returns credentials',async({page})=>{
 const {tokens,header}=await issue(page);const result=await worker({token:tokens.refresh_token,fault:'central-commit'});expect(result.status).toBe(503);expect(result.body.access_token).toBeUndefined();expect(state('inspect',tokens.refresh_token).token.consumed_at).toBe(null);expect(result.unpublished_native_access).toBeGreaterThan(0);expect(result.unpublished_access_denied).toBe(true);expect((await renew(page,header,tokens.refresh_token)).status()).toBe(400);expect((await userinfo(page,tokens)).status()).toBe(401);
});
test('timeout after provider commit is ambiguous: no blind retry; explicit replay closes family',async({page})=>{
 const {tokens,header}=await issue(page);let timeout=false;try{await page.request.post(origin+'/oidc/module.php/oidc/token',{timeout:3000,headers:{...header,'X-Test-Delay':'1'},form:{grant_type:'refresh_token',refresh_token:tokens.refresh_token}});}catch{timeout=true;}expect(timeout).toBe(true);await expect.poll(()=>state('inspect',tokens.refresh_token).token.consumed_at).not.toBe(null);expect((await renew(page,header,tokens.refresh_token)).status()).toBe(400);expect(state('inspect',tokens.refresh_token).revoked).toBe(true);
});

test('browser user change cannot rebind the old backend credential',async({page})=>{
 const first=await issue(page);const secondPage=await (await page.context().browser().newContext({ignoreHTTPSErrors:true})).newPage();
 try{const second=await issue(secondPage,'profile-other@example.test');expect(claims(first.tokens.access_token).sub).not.toBe(claims(second.tokens.access_token).sub);const next=await rotated(secondPage,first.header,first.tokens);expect(claims(next.access_token).sub).toBe(claims(first.tokens.access_token).sub);}finally{await secondPage.context().close();}
});
test('rollback command revokes access bindings durably before disabling the feature',async({page})=>{
 const {tokens,header}=await issue(page);const result=spawnSync('php',['bin/oidc-continuity','--revoke-all'],{env:env(),encoding:'utf8'});expect(result.status).toBe(0);expect(JSON.parse(result.stdout).revoked_families).toBeGreaterThan(0);expect(state('revoked-bindings',tokens.refresh_token).unrevoked_bindings).toBe(0);expect((await renew(page,header,tokens.refresh_token)).status()).toBe(400);expect((await userinfo(page,tokens)).status()).toBe(401);
});

test('MFA completes before initial credentials; renewal cannot create a fresh authentication',async({page})=>{
 const {tokens,header}=await issue(page,'mfa-official@example.test');expect(typeof tokens.id_token).toBe('string');clock(300);const next=await rotated(page,header,tokens);expect(next.id_token).toBeUndefined();expect((await userinfo(page,next)).status()).toBe(200);
});
