// Presentation only: original commands, exit codes and isolated E2E harness remain authoritative.
import {spawnSync} from 'node:child_process';
import {mkdtempSync,openSync,closeSync,readFileSync,chmodSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {fileURLToPath} from 'node:url';
process.umask(0o077);
const cwd=fileURLToPath(new URL('../',import.meta.url));
const logs=mkdtempSync(join(tmpdir(),'quati-validation-'));
chmodSync(logs,0o700);
const env={...process.env};delete env.QUATI_TEST_MYSQL_URL;
const php=spawnSync('php',['-r','echo PHP_VERSION;'],{encoding:'utf8',env});
console.log(`Quati · PHP ${php.status===0?php.stdout:'indisponível'} · Node ${process.version}`);
console.log(`Logs privados: ${logs}`);
const stages=[
 ['1-lint','Lint/container/Twig',[
  ['php',['bin/console','lint:container']],
  ['php',['bin/console','lint:twig','frontend/templates']]]],
 ['2-phpunit','PHPUnit', [['php',['vendor/bin/phpunit','--no-progress','--colors=never']]]],
 ['3-isolation','Isolamento e apresentação', [['node',['--test','tests/isolation.test.mjs','tests/output.test.mjs','tests/innodb.test.mjs']]]],
 ['4-browser-a','Playwright · lote A', [['node',['tests/run-e2e.mjs','--quati-prod','account-menu-v1','brand','central-profile','mail','oidc','sso-official','sso-transition','account-responsive']]]],
 ['5-browser-b','Playwright · lote B', [['node',['tests/run-e2e.mjs','--quati-prod','portal']]]],
];
let approved=0;
for(const [id,label,commands] of stages){
 console.log(`\n${id[0]}/5 · ${label}`);
 const path=join(logs,id+'.log'),fd=openSync(path,'wx',0o600);
 let failed=false;
 try{for(const [command,args] of commands){const r=spawnSync(command,args,{cwd,env,stdio:['ignore',fd,fd]});if(r.status!==0){failed=true;break;}}}finally{closeSync(fd);}
 const text=readFileSync(path,'utf8');
 if(failed){for(const failure of text.match(/Falha: [A-Za-z0-9_-]+\.spec\.mjs:\d+\. Consulte o log privado\./g)||[])console.error('  '+failure);}
 // Only allowlisted numeric summaries reach the terminal; never raw errors, URLs or values.
 const summaries=text.match(/OK \(\d+ tests?, \d+ assertions?\)|(?:# |ℹ )(?:tests|pass|fail) \d+|Playwright: \d+ aprovados; \d+ falhas; \d+ ignorados; \d+ instáveis\./g)||[];
 for(const summary of summaries)console.log('  '+summary);
 const phpCount=text.match(/OK \((\d+) tests?/);
 const nodeCount=text.match(/(?:# |ℹ )pass (\d+)/);
 const browserCount=text.match(/Playwright: (\d+) aprovados/);
 approved+=Number(phpCount?.[1]||nodeCount?.[1]||browserCount?.[1]||0);
 console.log(`  ${failed?'FALHA':'OK'}`);
 if(failed){console.error(`Validação interrompida na etapa ${id[0]}. Diagnóstico privado: ${path}`);process.exit(1);}
}
console.log(`\nAPROVADO · 5/5 etapas concluídas · ${approved} testes aprovados.`);
