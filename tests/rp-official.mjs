// Synthetic confidential RP used only by the private E2E harness.
import {assertSandbox} from './isolation.mjs';
import {randomBytes,createHash,timingSafeEqual} from 'node:crypto';
import https from 'node:https';
import {spawnSync} from 'node:child_process';
assertSandbox(process.cwd());
const provider='https://localhost:18443',origin='https://127.0.0.1:18443';
export function officialRp(env){
 const sessions=new Map();
 const call=(path,method='GET',headers={},body='')=>new Promise((resolve,reject)=>{const r=https.request(provider+path,{method,headers,rejectUnauthorized:false},res=>{let text='';res.on('data',b=>{text+=b;});res.on('end',()=>{try{resolve({status:res.statusCode,body:JSON.parse(text)});}catch{reject(new Error('Invalid synthetic OP response'));}});});r.on('error',reject);r.end(body);});
 return async(req,res)=>{
  if(req.headers.host!=='127.0.0.1:18443')return false;
  const url=new URL(req.url,origin);if(!['/rp-official/start','/oidc/callback','/app','/rp-official/logout'].includes(url.pathname))return false;
  const cookie=/(?:^|;\s*)__Host-test_rp=([a-f0-9]{64})(?:;|$)/.exec(req.headers.cookie||'')?.[1];let session=sessions.get(cookie);
  res.setHeader('Cache-Control','no-store');res.setHeader('Referrer-Policy','no-referrer');
  const redirect=location=>{res.writeHead(303,{Location:location});res.end();};
  try{
   if(url.pathname==='/rp-official/start'){
    if(!session){const id=randomBytes(32).toString('hex');session={csrf:randomBytes(32).toString('hex')};sessions.set(id,session);res.setHeader('Set-Cookie','__Host-test_rp='+id+'; Path=/; Secure; HttpOnly; SameSite=Lax');}
    const tx={state:randomBytes(24).toString('hex'),nonce:randomBytes(24).toString('hex'),verifier:randomBytes(32).toString('base64url')};session.tx=tx;
    const p=new URLSearchParams({client_id:'mutum-web',response_type:'code',scope:'openid email profile',redirect_uri:origin+'/oidc/callback',state:tx.state,nonce:tx.nonce,code_challenge:createHash('sha256').update(tx.verifier).digest('base64url'),code_challenge_method:'S256'});if(['consent','none'].includes(url.searchParams.get('prompt')))p.set('prompt',url.searchParams.get('prompt'));
    redirect(provider+'/oidc/module.php/oidc/authorization?'+p);return true;
   }
   if(url.pathname==='/oidc/callback'){
    const tx=session?.tx;if(session)delete session.tx;
    if(!tx||url.searchParams.get('state')!==tx.state||!url.searchParams.get('code'))throw new Error('Invalid synthetic callback');
    const body=new URLSearchParams({grant_type:'authorization_code',client_id:'mutum-web',redirect_uri:origin+'/oidc/callback',code:url.searchParams.get('code'),code_verifier:tx.verifier}).toString();
    const token=await call('/oidc/module.php/oidc/token','POST',{'Content-Type':'application/x-www-form-urlencoded',Authorization:'Basic '+Buffer.from('mutum-web:'+env.QUATI_TEST_RP_SECRET).toString('base64')},body);if(token.status!==200)throw new Error('Synthetic exchange failed');
    const verified=spawnSync('php',['tests/verify-id-token.php'],{env,input:JSON.stringify({id_token:token.body.id_token,nonce:tx.nonce,audience:'mutum-web'}),encoding:'utf8'});if(verified.status!==0)throw new Error('Synthetic verification failed');
    const info=await call('/oidc/module.php/oidc/userinfo','GET',{Authorization:'Bearer '+token.body.access_token});if(info.status!==200||info.body.sub!==JSON.parse(verified.stdout).sub)throw new Error('Invalid synthetic identity');
    session.auth={token:token.body.access_token,sub:info.body.sub};redirect('/app');return true;
   }
   if(url.pathname==='/rp-official/logout'){
    let body='';for await(const part of req)body+=part;const csrf=new URLSearchParams(body).get('csrf')||'';
    if(req.method!=='POST'||!(req.headers.origin===origin||(req.headers.origin==='null'&&req.headers['sec-fetch-site']==='same-origin'))||!session||csrf.length!==session.csrf.length||!timingSafeEqual(Buffer.from(csrf),Buffer.from(session.csrf)))throw new Error('Invalid synthetic logout');
    delete session.auth;redirect('/app');return true;
   }
   if(!session?.auth){res.writeHead(401,{'Content-Type':'text/html'});res.end('<a href="/rp-official/start">Entrar</a>');return true;}
   const info=await call('/oidc/module.php/oidc/userinfo','GET',{Authorization:'Bearer '+session.auth.token});if(info.status!==200)throw new Error('Synthetic session revoked');
   res.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});res.end('<h1>Minhas empresas</h1><p>Identidade autenticada</p><form method="post" action="/rp-official/logout"><input type="hidden" name="csrf" value="'+session.csrf+'"><button>Sair do produto</button></form><a href="/rp-official/start">Entrar novamente</a>');return true;
  }catch{res.writeHead(400,{'Content-Type':'text/plain; charset=utf-8'});res.end('Falha no RP de teste. Reinicie o acesso.');return true;}
 };
}
