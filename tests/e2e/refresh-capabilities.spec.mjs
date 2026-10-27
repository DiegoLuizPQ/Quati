import {test,expect} from './fixtures.mjs';
import {randomBytes,createHash} from 'node:crypto';
import {readFileSync} from 'node:fs';
const base='https://localhost:18443';
test('caracterização do motor real: rotação não garante consumo único, família ou vínculo central',async({page})=>{
 const verifier=randomBytes(32).toString('base64url'),state=randomBytes(24).toString('hex'),nonce=randomBytes(24).toString('hex');
 const redirect='https://127.0.0.1:18443/oidc/callback';
 await page.route(redirect+'?*',route=>route.fulfill({status:200,body:'Callback sintético'}));
 const query=new URLSearchParams({client_id:'mutum-web',response_type:'code',scope:'openid email profile goootech:cpf goootech:avatar',redirect_uri:redirect,state,nonce,code_challenge_method:'S256',code_challenge:createHash('sha256').update(verifier).digest('base64url')});
 await page.goto(base+'/oidc/module.php/oidc/authorization?'+query);
 await page.getByLabel('E-mail',{exact:true}).fill('profile-owner@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();
 await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();
 await expect(page).toHaveURL(/\/oidc\/callback\?/);
 const callback=new URL(page.url());expect(callback.searchParams.get('state')).toBe(state);
 const {secret}=JSON.parse(readFileSync('var/e2e/client-secret.json','utf8'));
 const authorization='Basic '+Buffer.from('mutum-web:'+secret).toString('base64');
 const response=await page.request.post(base+'/oidc/module.php/oidc/token',{headers:{Authorization:authorization},form:{grant_type:'authorization_code',client_id:'mutum-web',code:callback.searchParams.get('code'),redirect_uri:redirect,code_verifier:verifier}});
 expect(response.status()).toBe(200);const tokens=await response.json();expect(tokens.refresh_token).toBeUndefined();expect(tokens.expires_in).toBeLessThanOrEqual(300);
 const probe=await page.request.post(base+'/_test/refresh-capabilities',{headers:{Authorization:'Bearer '+tokens.access_token}});
 expect(probe.status(),await probe.text()).toBe(200);
 // These are characterized gaps, NOT acceptance tests for a safe refresh feature.
 expect(await probe.json()).toEqual({native_rotation:true,old_token_rejected:true,descendant_survives_replay:true,simultaneous_successes:2,central_binding_rejected:true,native_refresh_survives_central_revocation:true});
 for(const client_id of ['mutum-web','test-rp','test-external']){
  const blocked=await page.request.post(base+'/oidc/module.php/oidc/token',{headers:{Authorization:authorization},form:{grant_type:'refresh_token',client_id,refresh_token:'synthetic-unused'}});
  expect(blocked.status()).toBe(400);
 }
 const discovery=await page.request.get(base+'/oidc/module.php/oidc/.well-known/openid-configuration');
 expect((await discovery.json()).grant_types_supported).toEqual(['authorization_code']);
 const revoked=await page.request.get(base+'/oidc/module.php/oidc/userinfo',{headers:{Authorization:'Bearer '+tokens.access_token}});
 expect(revoked.status()).toBe(401);
});
