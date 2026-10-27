// Deliberately restricted to an inactive private worktree; never bootstrap a live .env.
import {spawnSync} from 'node:child_process';
import {randomBytes} from 'node:crypto';
import {existsSync,lstatSync,statSync,realpathSync,mkdirSync,writeFileSync} from 'node:fs';
import {basename,join} from 'node:path';
import {fileURLToPath} from 'node:url';
import {isolatedEnvironment} from './isolation.mjs';
process.umask(0o077);
const root=realpathSync(fileURLToPath(new URL('../',import.meta.url)));
const git=(...args)=>spawnSync('git',args,{cwd:root,encoding:'utf8'});
const refuse=()=>{console.error('RECUSADO: use uma worktree privada e inativa continuity-study-<SHA>, sem .env ou configuração local.');process.exit(1);};
if(realpathSync(process.cwd())!==root || !/^continuity-study-[a-f0-9]{40}$/.test(basename(root)) || !existsSync(join(root,'.git')) || !lstatSync(join(root,'.git')).isFile() || (statSync(root).mode&0o077)!==0 || (process.getuid&&statSync(root).uid!==process.getuid()) || git('rev-parse','HEAD').stdout.trim()!==basename(root).slice('continuity-study-'.length) || git('status','--porcelain').stdout.trim() || existsSync(join(root,'.env')) || existsSync(join(root,'.env.local')) || existsSync(join(root,'oidc/config/config.local.php')) || existsSync(join(root,'oidc/config/module_oidc.local.php'))) refuse();
if(process.versions.node.split('.')[0]!=='22')throw new Error('Node 22 required');
const env=isolatedEnvironment({root:'',token:''});delete env.QUATI_E2E_ROOT;delete env.QUATI_E2E_TOKEN;
const php=spawnSync('php',['-r','echo PHP_MAJOR_VERSION,".",PHP_MINOR_VERSION," ",date_default_timezone_get();'],{env,encoding:'utf8'});
if(php.status!==0||php.stdout.trim()!=='8.3 UTC')throw new Error('PHP 8.3 UTC required');
const library=process.env.QUATI_TEST_FAKETIME_LIBRARY||'/usr/lib/x86_64-linux-gnu/faketime/libfaketime.so.1';
if(!existsSync(library))throw new Error('libfaketime required; no automatic package/service changes');
env.QUATI_TEST_FAKETIME_LIBRARY=library;
if(process.argv.includes('--with-innodb')&&process.env.QUATI_TEST_MYSQLD)env.QUATI_TEST_MYSQLD=process.env.QUATI_TEST_MYSQLD;
const directory=join(root,'var/continuity-study');mkdirSync(directory,{recursive:true,mode:0o700});
const key=()=>randomBytes(32).toString('base64');
Object.assign(env,{APP_ENV:'prod',APP_DEBUG:'0',SSO_ENABLED:'0',QUATI_OIDC_CONTINUITY:'0',APP_SECRET:randomBytes(32).toString('hex'),APP_ORIGIN:'https://study.example.test',DATABASE_URL:'sqlite:///'+join(directory,'lint.sqlite'),DATA_KEYS:JSON.stringify({v1:key()}),DATA_ACTIVE_KEY:'v1',MFA_KEYS:JSON.stringify({v1:key()}),MFA_ACTIVE_KEY:'v1',EMAIL_INDEX_KEY:key(),MAILER_DSN:'null://null',MAIL_FROM:'study@example.test',CHECK_BREACHED_PASSWORDS:'0'});
const commands=[['tests/validate.mjs'],['tests/run-e2e.mjs','--quati-prod','--quati-continuity','continuity'],['tests/run-e2e.mjs','--quati-prod','--quati-continuity-compatibility','sso-official','central-profile']];
if(process.argv.includes('--with-innodb'))commands.push(
 ['tests/run-e2e.mjs','--quati-prod','--quati-continuity','--quati-innodb','continuity'],
 ['tests/run-e2e.mjs','--quati-prod','--quati-continuity-compatibility','--quati-innodb','sso-official','central-profile'],
 ['tests/run-e2e.mjs','--quati-prod','--quati-continuity-compatibility','--quati-innodb','continuity','--grep','independent PHP workers','--repeat-each=100']
);
for(const args of commands){
 const result=spawnSync(process.execPath,args,{cwd:root,env,stdio:'inherit'});
 if(result.status!==0)process.exit(result.status||1);
}
if(git('status','--porcelain').stdout.trim())refuse();
writeFileSync(join(directory,'approved.json'),JSON.stringify({version:'0.1.39',php:php.stdout.trim(),node:process.version,base:git('rev-parse','HEAD').stdout.trim(),production_activated:false,innodb:process.argv.includes('--with-innodb')}),{mode:0o600});
console.log('APROVADO: regressão padrão e continuidade isolada. Produção preservada; Mutum não modificado.');
