// Runs existing validators with synthetic configuration in a private, inactive worktree.
import {existsSync,lstatSync,readdirSync,realpathSync,mkdirSync} from 'node:fs';
import {basename,join} from 'node:path';
import {fileURLToPath} from 'node:url';
import {randomBytes} from 'node:crypto';
import {spawnSync} from 'node:child_process';
try {
 const root=realpathSync(fileURLToPath(new URL('../',import.meta.url)));
 if(realpathSync(process.cwd())!==root || !basename(root).startsWith('refresh-study-') || !existsSync(join(root,'.git')) || !lstatSync(join(root,'.git')).isFile() || readdirSync(root).some(n=>n.startsWith('.env')&&n!=='.env.example')) throw Error('Use um worktree privado refresh-study-<SHA>, sem .env ou configurações locais.');
 for(const dir of ['config','oidc/config']) if(readdirSync(join(root,dir)).some(n=>/\.local\.(php|ya?ml)$/.test(n))) throw Error('Configuração local recusada na cópia de estudo.');
 if(process.versions.node.split('.')[0]!=='22') throw Error('Node 22 obrigatório para este procedimento.');
 const env={};
 for(const key of ['PATH','HOME','LANG','LC_ALL','TZ','LD_LIBRARY_PATH','PHPRC','PHP_INI_SCAN_DIR','PLAYWRIGHT_BROWSERS_PATH','CI','TERM']) if(process.env[key]!==undefined) env[key]=process.env[key];
 const php=spawnSync('php',['-r','echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION." ".date_default_timezone_get();'],{env,encoding:'utf8'});
 if(php.status!==0 || !/^8\.3 (UTC|Etc\/UTC|GMT)$/.test(php.stdout)) throw Error('Exige PHP 8.3 em UTC no runtime de testes; confira o ambiente, sem alterar serviços.');
 const random=()=>randomBytes(32).toString('hex');
 const keys=()=>JSON.stringify({v1:randomBytes(32).toString('base64')});
 mkdirSync(join(root,'var'),{recursive:true,mode:0o700});
 Object.assign(env,{APP_ENV:'prod',APP_DEBUG:'0',APP_SECRET:random(),APP_ORIGIN:'https://auth.quati.test',DATABASE_URL:'sqlite:///'+join(root,'var/study-lint.sqlite'),DATA_KEYS:keys(),DATA_ACTIVE_KEY:'v1',MFA_KEYS:keys(),MFA_ACTIVE_KEY:'v1',EMAIL_INDEX_KEY:randomBytes(32).toString('base64'),MAILER_DSN:'null://null',MAIL_FROM:'study@example.test',CHECK_BREACHED_PASSWORDS:'0',SSO_ENABLED:'0'});
 const result=spawnSync(process.execPath,['tests/validate.mjs'],{cwd:root,env,stdio:'inherit'});
 if(result.status!==0) process.exitCode=result.status||1;
 else console.log('Estudo validado. Nenhum recurso ativado; refresh público continua bloqueado.');
} catch(error) {
 console.error(error.message);
 process.exitCode=1;
}
