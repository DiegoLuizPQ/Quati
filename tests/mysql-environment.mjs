import {readFileSync,realpathSync,statSync,lstatSync} from 'node:fs';
import {basename,dirname,join} from 'node:path';
import {tmpdir} from 'node:os';
export function readMySqlFixture(){
 const file=process.env.QUATI_E2E_MYSQL_FILE,dir=realpathSync(dirname(file));
 if(dirname(dir)!==realpathSync(tmpdir())||!/^quati-innodb-[A-Za-z0-9]+$/.test(basename(dir))||basename(file)!=='fixture.json'||lstatSync(file).isSymbolicLink()||(statSync(dir).mode&0o077)||(statSync(file).mode&0o077))throw Error('private mysql fixture required');
 const c=JSON.parse(readFileSync(join(dir,'fixture.json'),'utf8'));
 if(!/^[a-f0-9]{64}$/.test(c.guard||'')||!/^[a-f0-9]{64}$/.test(c.password||'')||c.directory!==dir||c.guard!==process.env.QUATI_E2E_MYSQL_GUARD||!Number.isInteger(c.port)||c.port<1024||c.port>65535)throw Error('invalid private mysql marker');return c;
}
