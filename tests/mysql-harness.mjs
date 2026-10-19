import {spawn,spawnSync} from 'node:child_process';import {mkdirSync,existsSync,readFileSync} from 'node:fs';import {resolve} from 'node:path';import {randomBytes} from 'node:crypto';
const dir=resolve('var/mysql-test/run-'+randomBytes(12).toString('hex'));mkdirSync(dir,{recursive:true});
if(!existsSync(dir+'/mysql')){const init=spawnSync('mysqld',['--no-defaults','--initialize-insecure','--user=root','--datadir='+dir,'--log-error='+resolve('var/mysql-init.log')],{stdio:'inherit'});if(init.status!==0)process.exit(1);}
const db=spawn('mysqld',['--no-defaults','--user=root','--datadir='+dir,'--bind-address=127.0.0.1','--port=13306','--socket=','--pid-file='+dir+'/mysql.pid','--log-error='+dir+'/mysql.log','--mysqlx=0','--skip-log-bin','--secure-file-priv=NULL'],{stdio:'ignore'});
try{
 let ready=false;for(let i=0;i<150;i++){const p=spawnSync('php',['-r',"try{$p=new PDO('mysql:host=127.0.0.1;port=13306','root','');$p->exec('CREATE DATABASE IF NOT EXISTS quati_test CHARACTER SET utf8mb4 COLLATE utf8mb4_bin');exit(0);}catch(Throwable){exit(1);}"],{stdio:'ignore'});if(p.status===0){ready=true;break;}await new Promise(r=>setTimeout(r,100));}
 if(!ready){console.error(readFileSync(dir+'/mysql.log','utf8').slice(-3500));process.exitCode=1;}
 else {const env={...process.env,QUATI_TEST_MYSQL_URL:'mysql://root@127.0.0.1:13306/quati_test?charset=utf8mb4'};const test=spawnSync('vendor/bin/phpunit',[],{env,stdio:'inherit'});process.exitCode=test.status??1;}
}finally{if(db.exitCode===null){const closed=new Promise(r=>db.once('close',r));db.kill('SIGTERM');await closed;}}
