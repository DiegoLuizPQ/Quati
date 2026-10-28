import {test} from 'node:test';
import assert from 'node:assert/strict';
import {mkdtempSync,writeFileSync,chmodSync,rmSync} from 'node:fs';
import {join} from 'node:path';
import {tmpdir} from 'node:os';
import {spawnSync} from 'node:child_process';
import {readMySqlFixture} from './mysql-environment.mjs';

test('InnoDB fixture refuses missing/private-marker failures without connecting',()=>{
 const saved={file:process.env.QUATI_E2E_MYSQL_FILE,guard:process.env.QUATI_E2E_MYSQL_GUARD};
 const dir=mkdtempSync(join(tmpdir(),'quati-innodb-'));chmodSync(dir,0o700);
 try{
  process.env.QUATI_E2E_MYSQL_FILE=join(dir,'fixture.json');process.env.QUATI_E2E_MYSQL_GUARD='a'.repeat(64);
  assert.throws(()=>readMySqlFixture());
  writeFileSync(join(dir,'fixture.json'),JSON.stringify({directory:dir,port:3306,guard:'b'.repeat(64),password:'c'.repeat(64)}),{mode:0o600});
  assert.throws(()=>readMySqlFixture(),/invalid private mysql marker/);
  writeFileSync(join(dir,'fixture.json'),JSON.stringify({directory:dir,port:3306,guard:'a'.repeat(64),password:'c'.repeat(64)}));
  chmodSync(join(dir,'fixture.json'),0o644);assert.throws(()=>readMySqlFixture(),/private mysql fixture required/);
 }finally{
  for(const [k,v] of [['QUATI_E2E_MYSQL_FILE',saved.file],['QUATI_E2E_MYSQL_GUARD',saved.guard]]){if(v===undefined)delete process.env[k];else process.env[k]=v;}
  rmSync(dir,{recursive:true});
 }
});
test('InnoDB admin refuses unguarded invocation before database operations',()=>{
 const r=spawnSync('php',['tests/innodb-admin.php','capture'],{encoding:'utf8',env:{PATH:process.env.PATH,PHPRC:process.env.PHPRC||'',LD_LIBRARY_PATH:process.env.LD_LIBRARY_PATH||''}});
 assert.notEqual(r.status,0);assert.match(r.stderr,/innodb_fixture_failed/);assert.equal(r.stdout,'');
});
