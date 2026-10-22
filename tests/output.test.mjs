import test from 'node:test';
import assert from 'node:assert/strict';
import {mkdtempSync,mkdirSync,writeFileSync,readFileSync,statSync,rmSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {spawnSync} from 'node:child_process';
import {runIsolatedSuite} from './run-e2e.mjs';
for(const exitCode of [0,7])test(`quiet harness preserves private diagnostics and exit code ${exitCode}`,async()=>{
 const source=mkdtempSync(join(tmpdir(),'quati-output-source-'));
 for(const path of ['backend','bin','config','frontend','migrations','public','tests','vendor','node_modules/@playwright/test','oidc/config','oidc/modules','oidc/vendor'])mkdirSync(join(source,path),{recursive:true});
 for(const path of ['oidc/composer.json','oidc/composer.lock','composer.json','composer.lock','package.json','package-lock.json','playwright.config.mjs'])writeFileSync(join(source,path),'{}');
 writeFileSync(join(source,'node_modules/@playwright/test/cli.js'),`
 const fs=require('node:fs');console.error('[WebServer] Accepted SENTINEL_PRIVATE_ONLY');
 fs.mkdirSync('var/e2e-results',{recursive:true});
 fs.writeFileSync('var/e2e-results/summary.json',JSON.stringify({stats:{expected:${exitCode?0:3},unexpected:${exitCode?1:0},skipped:0,flaky:0}}));process.exit(${exitCode});`);
 const lines=[],original=console.log;let result;
 console.log=(...args)=>lines.push(args.join(' '));
 try{
  result=await runIsolatedSuite(source);
  assert.equal(result.code,exitCode);
  assert.match(lines.join('\n'),/Playwright: \d+ aprovados/);
  assert.equal(lines.join('\n').includes('SENTINEL_PRIVATE_ONLY'),false);
  assert.equal(lines.join('\n').includes('[WebServer]'),false);
  const log=join(result.workspace,'runner.log');
  assert.match(readFileSync(log,'utf8'),/SENTINEL_PRIVATE_ONLY/);
  assert.equal(statSync(log).mode&0o777,0o600);
  assert.equal(statSync(result.workspace).mode&0o777,0o700);
 }finally{console.log=original;rmSync(source,{recursive:true,force:true});if(result)rmSync(result.workspace,{recursive:true,force:true});}
});

for(const failed of [false,true])test(`validation presenter ${failed?'stops on failure':'summarizes all stages'} without printing raw output`,()=>{
 const root=mkdtempSync(join(tmpdir(),'quati-presenter-'));
 let logs;
 try{
  mkdirSync(join(root,'tests'));mkdirSync(join(root,'bin'));
  writeFileSync(join(root,'tests/validate.mjs'),readFileSync(new URL('./validate.mjs',import.meta.url)));
  const fake=`#!${process.execPath}
 const args=process.argv.slice(2);
 if(args[0]==='-r'){process.stdout.write('8.3.35');process.exit(0);}
 console.log('PRIVATE_OUTPUT_SENTINEL');
 if(args[0]==='vendor/bin/phpunit')console.log('OK (2 tests, 10 assertions)');
 if(args[0]==='--test')console.log('# tests 7\\n# pass 7\\n# fail 0');
 if(args[0]==='tests/run-e2e.mjs'){
  console.log('Playwright: 3 aprovados; 0 falhas; 0 ignorados; 0 instáveis.');
  if(${failed} && !args.includes('portal'))process.exit(9);
 }`;
  for(const file of ['php','node']){writeFileSync(join(root,'bin',file),fake,{mode:0o700});}
  const result=spawnSync(process.execPath,[join(root,'tests/validate.mjs')],{encoding:'utf8',env:{PATH:join(root,'bin')}});
  logs=result.stdout.match(/Logs privados: (.+)/)?.[1];
  assert.equal(result.status,failed?1:0);
  assert.equal(result.stdout.includes('PRIVATE_OUTPUT_SENTINEL'),false);
  const stages=result.stdout.slice(result.stdout.indexOf('1/5'));
  assert.equal(stages.includes('PRIVATE_OUTPUT_SENTINEL'),false);
  assert.match(readFileSync(join(logs,'2-phpunit.log'),'utf8'),/PRIVATE_OUTPUT_SENTINEL/);
  assert.equal(statSync(join(logs,'2-phpunit.log')).mode&0o777,0o600);
  if(failed){assert.doesNotMatch(stages,/5\/5/);assert.match(result.stderr,/etapa 4/);}
  else assert.match(stages,/15 testes aprovados/);
 }finally{rmSync(root,{recursive:true,force:true});if(logs)rmSync(logs,{recursive:true,force:true});}
});
