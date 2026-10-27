import {spawn,spawnSync} from 'node:child_process';
import {mkdtempSync,mkdirSync,chmodSync,writeFileSync,openSync,closeSync,rmSync,readFileSync,existsSync} from 'node:fs';
import {randomBytes} from 'node:crypto';
import {tmpdir,userInfo} from 'node:os';
import {join} from 'node:path';
import net from 'node:net';
import {setTimeout as delay} from 'node:timers/promises';
export async function startInnoDb(root,env){
 const binary=process.env.QUATI_TEST_MYSQLD||spawnSync('sh',['-c','command -v mysqld || command -v mariadbd'],{encoding:'utf8'}).stdout.trim();
 if(!binary)throw Error('mysqld required; no system service will be installed');
 const version=spawnSync(binary,['--version'],{encoding:'utf8'});if(version.status!==0)throw Error('mysqld unavailable');
 const maria=/mariadb/i.test(version.stdout);
 const directory=mkdtempSync(join(tmpdir(),'quati-innodb-'));chmodSync(directory,0o700);mkdirSync(join(directory,'data'),{mode:0o700});
 const initLog=openSync(join(directory,'init.log'),'wx',0o600);
 const common=['--no-defaults','--user='+userInfo().username,'--datadir='+join(directory,'data')];
 const init=maria?spawnSync('mariadb-install-db',['--no-defaults','--datadir='+join(directory,'data'),'--auth-root-authentication-method=normal','--skip-test-db'],{env,stdio:['ignore',initLog,initLog]}):spawnSync(binary,[...common,'--initialize-insecure'],{env,stdio:['ignore',initLog,initLog]});closeSync(initLog);
 if(init.status!==0)throw Error('private mysql initialization failed; '+directory+'/init.log');
 const port=await new Promise((resolve,reject)=>{const s=net.createServer();s.on('error',reject);s.listen(0,'127.0.0.1',()=>{const p=s.address().port;s.close(()=>resolve(p));});});
 const c={directory,port,guard:randomBytes(32).toString('hex'),password:randomBytes(32).toString('hex')};
 const file=join(directory,'fixture.json');writeFileSync(file,JSON.stringify(c),{mode:0o600});
 const childEnv={...env,QUATI_E2E_MYSQL_FILE:file,QUATI_E2E_MYSQL_GUARD:c.guard};
 const log=openSync(join(directory,'launch.log'),'wx',0o600);
 const server=spawn(binary,[...common,'--socket=','--bind-address=127.0.0.1','--port='+port,'--pid-file='+join(directory,'mysql.pid'),'--log-error='+join(directory,'server.log'),'--innodb-buffer-pool-size=64M','--skip-log-bin','--innodb-print-all-deadlocks=ON',...(maria?[]:['--mysqlx=OFF','--secure-file-priv=NULL'])],{env,stdio:['ignore',log,log]});
 let stopPromise;
 const fixture={env:{QUATI_E2E_MYSQL_FILE:file,QUATI_E2E_MYSQL_GUARD:c.guard},directory,
  capture(){const r=spawnSync('php',[join(root,'tests/innodb-admin.php'),'capture'],{env:childEnv,encoding:'utf8'});if(r.status!==0)throw Error('private mysql capture failed');return JSON.parse(r.stdout);},
  stop(){return stopPromise??=(async()=>{
   if(server.exitCode===null&&server.signalCode===null){const ended=new Promise(r=>server.once('exit',r));server.kill('SIGTERM');const timeout=setTimeout(()=>server.kill('SIGKILL'),5000);await ended;clearTimeout(timeout);}
   closeSync(log);
   // The raw error log is private while the instance runs. Keep only a sanitized topology afterwards.
   const p=join(directory,'server.log');if(existsSync(p)){const lines=readFileSync(p,'utf8').split('\n').filter(s=>!/^\s*\d+: (?:len |SQL )/.test(s)&&!s.includes('hex '));writeFileSync(join(directory,'server-redacted.log'),lines.map(s=>s.replace(/PHYSICAL RECORD:.*/, '[record values omitted]')).join('\n').replace(/'(?:''|[^'])*'/g,"'[redacted]'"),{mode:0o600});rmSync(p);}
   rmSync(join(directory,'fixture.json'),{force:true});rmSync(join(directory,'data'),{recursive:true,force:true});
  })();}
 };
 try{
  let ready=false;
  for(let i=0;i<150;i++){
   if(server.exitCode!==null||server.signalCode!==null)throw Error('private mysql stopped; '+directory+'/server.log');
   const r=spawnSync('php',[join(root,'tests/innodb-admin.php'),'bootstrap'],{env:childEnv,stdio:'ignore'});
   if(r.status===0){ready=true;break;}await delay(200);
  }
  if(!ready)throw Error('private mysql not ready; '+directory+'/server.log');
  return fixture;
 }catch(error){await fixture.stop();throw error;}
}
