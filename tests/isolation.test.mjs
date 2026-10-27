import test from 'node:test';
import assert from 'node:assert/strict';
import {existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync, statSync, symlinkSync, writeFileSync} from 'node:fs';
import {join} from 'node:path';
import {tmpdir} from 'node:os';
import {fileURLToPath} from 'node:url';
import {spawnSync} from 'node:child_process';
import {createSandbox, assertSandbox, destroySandbox, isolatedEnvironment} from './isolation.mjs';
import {runIsolatedSuite} from './run-e2e.mjs';

const project = fileURLToPath(new URL('../', import.meta.url));
function fixture() {
  const root = mkdtempSync(join(tmpdir(), 'quati-production-fixture-'));
  for (const path of ['backend', 'bin', 'config', 'frontend', 'migrations', 'public', 'tests', 'vendor', 'node_modules', 'oidc/config', 'oidc/modules', 'oidc/vendor']) mkdirSync(join(root, path), {recursive: true});
  for (const path of ['oidc/composer.json', 'oidc/composer.lock', 'composer.json', 'composer.lock', 'package.json', 'package-lock.json', 'playwright.config.mjs']) writeFileSync(join(root, path), '{}');
  const protectedPaths = ['.env', '.env.local', '.env.local.php', 'public/.env.local', 'config/services.local.yaml', 'oidc/config/credentials.local.php', 'oidc/var/cert/oidc_module.key', 'oidc/var/cert/oidc_module.crt', 'oidc/var/data/real.sqlite', 'var/private/avatars/real.enc', 'var/cache/dev/real-cache', 'var/sessions/prod/real-session', 'oidc/vendor/runtime-module.php'];
  for (const path of protectedPaths) {
    mkdirSync(join(root, path, '..'), {recursive: true});
    writeFileSync(join(root, path), 'PRODUCTION_SENTINEL:' + path);
  }
  const snapshot = () => protectedPaths.map(path => [path, readFileSync(join(root, path), 'utf8')]);
  return {root, snapshot};
}

test('isolated copy excludes real environment, keys, data, photos, sessions and caches', () => {
  const source = fixture();
  const before = source.snapshot();
  let sandbox;
  try {
    sandbox = createSandbox(source.root);
    const env = isolatedEnvironment(sandbox, {PATH: process.env.PATH, DATABASE_URL: 'mysql://production', MAILER_DSN: 'smtp://production', QUATI_ROOT: source.root, APP_ENV: 'prod', QUATI_OIDC_CONTINUITY:'1', LD_PRELOAD:'/unsafe/library.so', QUATI_E2E_MYSQL_FILE:'/production/fixture.json', QUATI_E2E_MYSQL_GUARD:'forbidden'});
    assert.equal(assertSandbox(sandbox.root, env), sandbox.root);
    assert.equal(env.DATABASE_URL, undefined);
    assert.equal(env.MAILER_DSN, undefined);
    assert.equal(env.QUATI_OIDC_CONTINUITY, undefined);
    assert.equal(env.LD_PRELOAD, undefined);
    assert.equal(env.QUATI_ROOT, undefined);
    assert.equal(env.QUATI_E2E_MYSQL_FILE, undefined);
    assert.equal(env.QUATI_E2E_MYSQL_GUARD, undefined);
    assert.equal(readFileSync(join(sandbox.root, '.env'), 'utf8'), 'APP_ENV=dev\nAPP_DEBUG=0\n');
    for (const path of ['.env.local', '.env.local.php', 'public/.env.local', 'config/services.local.yaml', 'oidc/config/credentials.local.php', 'oidc/var', 'var']) assert.equal(existsSync(join(sandbox.root, path)), false, path);
    assert.equal(statSync(sandbox.workspace).mode & 0o777, 0o700);
    assert.equal(statSync(join(sandbox.root, '.quati-e2e.json')).mode & 0o777, 0o600);
    assert.notEqual(statSync(join(source.root, 'oidc/vendor/runtime-module.php')).ino, statSync(join(sandbox.root, 'oidc/vendor/runtime-module.php')).ino);
    for (const path of ['oidc/var/cert/oidc_module.key', 'oidc/var/data/real.sqlite', 'var/private/avatars/real.enc', 'oidc/vendor/runtime-module.php']) {
      mkdirSync(join(sandbox.root, path, '..'), {recursive: true});
      writeFileSync(join(sandbox.root, path), 'SYNTHETIC_ONLY');
    }
    assert.deepEqual(source.snapshot(), before);
    destroySandbox(sandbox);
    assert.equal(existsSync(sandbox.root), false);
    assert.deepEqual(source.snapshot(), before);
  } finally {
    if (sandbox) rmSync(sandbox.workspace, {recursive: true, force: true});
    rmSync(source.root, {recursive: true});
  }
});

test('missing or incorrect token cannot authorize the harness', () => {
  const source = fixture();
  let sandbox;
  try {
    sandbox = createSandbox(source.root);
    assert.throws(() => assertSandbox(sandbox.root, {}), /Execução recusada/);
    assert.throws(() => assertSandbox(sandbox.root, {QUATI_E2E_ROOT: sandbox.root, QUATI_E2E_TOKEN: '0'.repeat(64)}), /Execução recusada/);
    assert.throws(() => assertSandbox(source.root, isolatedEnvironment(sandbox)), /Execução recusada/);
  } finally {
    if (sandbox) rmSync(sandbox.workspace, {recursive: true, force: true});
    rmSync(source.root, {recursive: true});
  }
});

test('direct serve invocation refuses before writing or spawning PHP', () => {
  const source = fixture();
  const before = source.snapshot();
  try {
    const result = spawnSync(process.execPath, [join(project, 'tests/serve.mjs')], {
      cwd: source.root, env: {PATH: process.env.PATH, APP_ENV: 'prod', APP_ORIGIN: 'https://real.example'}, encoding: 'utf8', timeout: 10000
    });
    assert.notEqual(result.status, 0);
    assert.match(result.stderr, /Execução recusada/);
    assert.equal(existsSync(join(source.root, 'var/e2e')), false);
    assert.deepEqual(source.snapshot(), before);
  } finally {
    rmSync(source.root, {recursive: true});
  }
});

test('dependency symlink outside the source is refused instead of copying private files', () => {
  const source = fixture();
  const external = mkdtempSync(join(tmpdir(), 'quati-external-secret-'));
  try {
    writeFileSync(join(external, 'secret'), 'EXTERNAL_SENTINEL');
    symlinkSync(join(external, 'secret'), join(source.root, 'vendor/escape'));
    assert.throws(() => createSandbox(source.root), /Link fora/);
    assert.equal(readFileSync(join(external, 'secret'), 'utf8'), 'EXTERNAL_SENTINEL');
  } finally {
    rmSync(source.root, {recursive: true});
    rmSync(external, {recursive: true});
  }
});

test('failed runner removes its synthetic keys and databases and preserves the installation', async () => {
  const source = fixture();
  const before = source.snapshot();
  let result;
  try {
    mkdirSync(join(source.root, 'node_modules/@playwright/test'), {recursive: true});
    writeFileSync(join(source.root, 'node_modules/@playwright/test/cli.js'), `
      const fs = require('node:fs');
      fs.mkdirSync('oidc/var/cert', {recursive:true});
      fs.writeFileSync('oidc/var/cert/oidc_module.key','SYNTHETIC_ONLY');
      fs.mkdirSync('var/e2e-results',{recursive:true});
      fs.writeFileSync('var/e2e-results/evidence.json','{"synthetic":true}');
      process.exit(7);
    `);
    result = await runIsolatedSuite(source.root, [], 'ignore');
    assert.equal(result.code, 7);
    assert.equal(existsSync(join(result.workspace, 'app')), false);
    assert.equal(existsSync(join(result.workspace, 'results/evidence.json')), true);
    assert.equal(statSync(join(result.workspace, 'results')).mode & 0o777, 0o700);
    assert.deepEqual(source.snapshot(), before);
  } finally {
    if (result) rmSync(result.workspace, {recursive: true, force: true});
    rmSync(source.root, {recursive: true});
  }
});

test('continuity helpers refuse direct execution before reading synthetic secrets or databases',()=>{
 for(const path of ['tests/continuity-fixture.php','tests/continuity-state.php','tests/continuity-worker.php']){
  const r=spawnSync('php',[join(project,path)],{cwd:project,env:{PATH:process.env.PATH,LD_LIBRARY_PATH:process.env.LD_LIBRARY_PATH||'',PHPRC:process.env.PHPRC||''},encoding:'utf8'});
  assert.notEqual(r.status,0);assert.match(r.stderr,/Execução recusada/);
 }
});

test('continuity study runner refuses an installation before creating configuration or running validation',()=>{
 const source=fixture(),before=source.snapshot();
 try{
  const result=spawnSync(process.execPath,[join(project,'tests/run-continuity-study.mjs')],{cwd:source.root,env:{PATH:process.env.PATH,APP_ENV:'prod',QUATI_OIDC_CONTINUITY:'1'},encoding:'utf8',timeout:10000});
  assert.notEqual(result.status,0);assert.match(result.stderr,/RECUSADO/);assert.deepEqual(source.snapshot(),before);
 }finally{rmSync(source.root,{recursive:true});}
});
