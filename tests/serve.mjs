import {readMySqlFixture} from './mysql-environment.mjs';
import {assertSandbox} from './isolation.mjs';
import {spawn,spawnSync} from 'node:child_process';
import {randomBytes,generateKeyPairSync} from 'node:crypto';
import {mkdirSync,readFileSync,rmSync,writeFileSync,chmodSync,renameSync,readdirSync} from 'node:fs';
import {officialRp} from './rp-official.mjs';
import https from 'node:https';import http from 'node:http';import {resolve} from 'node:path';
assertSandbox(process.cwd());
process.umask(0o077);
mkdirSync('var/e2e',{recursive:true});rmSync('var/cache/dev',{recursive:true,force:true});rmSync('var/e2e/db.sqlite',{force:true});rmSync('var/e2e/op.sqlite',{force:true});
writeFileSync('config/oidc-trusted-clients.php',"<?php return ['mutum-web'=>['redirect_uris'=>['https://127.0.0.1:18443/oidc/callback'],'scopes'=>['openid','email','profile','goootech:cpf','goootech:avatar']]];\n",{mode:0o600});
if(process.env.QUATI_E2E_CONTINUITY==='1')writeFileSync('config/oidc-trusted-clients.php',"<?php return ['mutum-web'=>['redirect_uris'=>['https://127.0.0.1:18443/oidc/callback'],'scopes'=>['openid','email','profile','goootech:cpf','goootech:avatar','goootech:session']]];\n",{mode:0o600});
const run=randomBytes(12).toString('hex');
const appEnv=process.env.QUATI_E2E_APP_ENV==='prod'?'prod':'dev';
const env={...process.env,APP_ENV:appEnv,QUATI_OIDC_CONTINUITY:process.env.QUATI_E2E_CONTINUITY==='1'?'1':'0',APP_DEBUG:'0',SSO_ENABLED:'1',SSP_SECRET_SALT:randomBytes(32).toString('hex'),SSP_ADMIN_PASSWORD_HASH:'disabled-admin',OIDC_DATABASE_DSN:'sqlite:'+resolve('var/e2e/op-'+run+'.sqlite'),OIDC_DATABASE_USER:'',OIDC_DATABASE_PASSWORD:'',SIMPLESAMLPHP_CONFIG_DIR:resolve('oidc/config'),QUATI_ROOT:resolve('.'),APP_ORIGIN:'https://localhost:18443',APP_SECRET:randomBytes(32).toString('hex'),DATABASE_URL:'sqlite:///'+resolve('var/e2e/db-'+run+'.sqlite'),DATA_KEYS:JSON.stringify({v1:randomBytes(32).toString('base64')}),DATA_ACTIVE_KEY:'v1',MFA_KEYS:JSON.stringify({v1:randomBytes(32).toString('base64')}),MFA_ACTIVE_KEY:'v1',EMAIL_INDEX_KEY:randomBytes(32).toString('base64'),MAILER_DSN:'null://null',MAIL_FROM:'account@example.test',CHECK_BREACHED_PASSWORDS:'0'};
if(process.env.QUATI_E2E_MYSQL_FILE){const mysql=readMySqlFixture();Object.assign(env,{DATABASE_URL:`mysql://root:${mysql.password}@127.0.0.1:${mysql.port}/quati_test_portal?charset=utf8mb4`,OIDC_DATABASE_DSN:`mysql:host=127.0.0.1;port=${mysql.port};dbname=quati_test_oidc;charset=utf8mb4`,OIDC_DATABASE_USER:'root',OIDC_DATABASE_PASSWORD:mysql.password});}
if(process.env.QUATI_E2E_CONTINUITY==='1'&&process.env.QUATI_E2E_CLOCK_LIBRARY){
 const epoch=Math.floor(Date.now()/1000);writeFileSync('var/e2e/clock-base.txt',String(epoch));
 writeFileSync('var/e2e/clock.txt',new Date(epoch*1000).toISOString().slice(0,19).replace('T',' '));
 Object.assign(env,{LD_PRELOAD:process.env.QUATI_E2E_CLOCK_LIBRARY,FAKETIME_TIMESTAMP_FILE:resolve('var/e2e/clock.txt'),FAKETIME_NO_CACHE:'1',FAKETIME_DONT_FAKE_MONOTONIC:'1',TZ:'UTC'});
}
if(process.env.QUATI_E2E_CONTINUITY==='1')writeFileSync('var/e2e/continuity-environment.json',JSON.stringify(env),{mode:0o600});
writeFileSync('var/e2e/session-db-path.txt',resolve('var/e2e/db-'+run+'.sqlite'));
writeFileSync('var/e2e/op-db-path.txt',resolve('var/e2e/op-'+run+'.sqlite'));
for(const args of [['bin/console','cache:clear','--env='+appEnv,'--no-debug','--no-warmup'],['bin/migrate','migrations:migrate','--no-interaction'],['tests/seed.php']]){const r=spawnSync('php',args,{env,stdio:'inherit'});if(r.status!==0)process.exit(1);}
mkdirSync('var/tmp',{recursive:true,mode:0o700});
for(const dir of ['cache','log','data','sessions','cert'])mkdirSync('oidc/var/'+dir,{recursive:true});
const pair=generateKeyPairSync('rsa',{modulusLength:3072,publicKeyEncoding:{type:'spki',format:'pem'},privateKeyEncoding:{type:'pkcs8',format:'pem'}});
for(const [file,value] of [['oidc_module.key',pair.privateKey],['oidc_module.crt',pair.publicKey]]){const temp='oidc/var/cert/'+file+'.tmp';writeFileSync(temp,value,{mode:0o600});renameSync(temp,'oidc/var/cert/'+file);}
writeFileSync('var/e2e/client.json',JSON.stringify({client_id:'test-rp',name:'RP de teste',redirect_uris:['https://localhost:18443/rp/callback']}));
env.QUATI_TEST_RP_SECRET=randomBytes(32).toString('hex');
writeFileSync('var/e2e/client-external.json',JSON.stringify({client_id:'test-external',name:'Mutum de teste',redirect_uris:['https://127.0.0.1:18443/rp-external/callback'],secret_env:'QUATI_TEST_RP_SECRET'}));
writeFileSync('var/e2e/client-secret.json',JSON.stringify({secret:env.QUATI_TEST_RP_SECRET}),{mode:0o600});
writeFileSync('var/e2e/client-official.json',JSON.stringify({client_id:'mutum-web',name:'Mutum oficial',redirect_uris:['https://127.0.0.1:18443/oidc/callback','https://127.0.0.1:18443/disallowed/callback'],secret_env:'QUATI_TEST_RP_SECRET'}));
writeFileSync('var/e2e/client-two.json',JSON.stringify({client_id:'test-rp-two',name:'Segundo RP de teste',redirect_uris:['https://localhost:18443/rp-two/callback']}));
for(const args of [['bin/install-oidc'],['oidc/vendor/simplesamlphp/simplesamlphp/modules/oidc/bin/install.php'],['bin/register-oidc-client','var/e2e/client.json'],['bin/register-oidc-client','var/e2e/client-two.json'],['bin/register-oidc-client','var/e2e/client-external.json'],['bin/register-oidc-client','var/e2e/client-official.json']]){const r=spawnSync('php',args,{env,stdio:'inherit'});if(r.status!==0)process.exit(1);}
for(const mode of ['--check','--apply']){const grant=spawnSync('php',['bin/authorize-mutum-profile',mode],{env,encoding:'utf8'});if(grant.status!==0){console.error(grant.stdout);process.exit(1);}writeFileSync('var/e2e/profile-grant'+mode+'.json',grant.stdout,{mode:0o600});}
if(process.env.QUATI_E2E_CONTINUITY==='1'){const grant=spawnSync('php',['tests/continuity-fixture.php'],{env,stdio:'inherit'});if(grant.status!==0)process.exit(1);}
const externalFixture=spawnSync('php',['tests/profile-registration.php'],{env,stdio:'inherit'});if(externalFixture.status!==0)process.exit(1);
const trust=spawnSync('php',['bin/check-oidc-trust'],{env,encoding:'utf8'});if(trust.status!==0){console.error('Registro OIDC e política não correspondem.');process.exit(1);}writeFileSync('var/e2e/oidc-trust.json',trust.stdout,{mode:0o600});
const sessionsBefore=readdirSync('oidc/var/sessions').sort().join('\n');
const diagnostic=spawnSync('php',['bin/diagnose-oidc','--events'],{env,encoding:'utf8'});if(diagnostic.status!==0){console.error('Diagnóstico OIDC isolado falhou.');process.exit(1);}if(readdirSync('oidc/var/sessions').sort().join('\n')!==sessionsBefore){console.error('Diagnóstico criou sessão indevidamente.');process.exit(1);}writeFileSync('var/e2e/oidc-diagnostic.json',diagnostic.stdout,{mode:0o600});
spawnSync('openssl',['req','-x509','-newkey','rsa:2048','-nodes','-days','1','-keyout','var/e2e/test.key','-out','var/e2e/test.crt','-subj','/CN=localhost','-addext','subjectAltName=DNS:localhost'],{stdio:'ignore'});
const php=spawn('php',['-d','upload_tmp_dir='+resolve('var/tmp'),'-d','sys_temp_dir='+resolve('var/tmp'),'-S','127.0.0.1:18080','tests/router.php'],{env,stdio:['ignore','ignore','inherit']});
const rp=officialRp(env);
const server=https.createServer({key:readFileSync('var/e2e/test.key'),cert:readFileSync('var/e2e/test.crt')},async(req,res)=>{if(await rp(req,res))return;const proxy=http.request({hostname:'127.0.0.1',port:18080,path:req.url,method:req.method,headers:req.headers},up=>{if(process.env.QUATI_E2E_CONTINUITY==='1'&&req.headers['x-test-delay']==='1'){let chunks=[];up.on('data',b=>chunks.push(b));up.on('end',()=>setTimeout(()=>{res.writeHead(up.statusCode,up.headers);res.end(Buffer.concat(chunks));},6000));}else{res.writeHead(up.statusCode,up.headers);up.pipe(res);}});proxy.on('error',()=>{res.writeHead(503);res.end('starting');});req.pipe(proxy);});
server.listen(18443,'127.0.0.1',()=>console.log('Harness de teste em https://localhost:18443'));
const stop=()=>{php.kill();server.close();process.exit(0);};process.on('SIGTERM',stop);process.on('SIGINT',stop);
