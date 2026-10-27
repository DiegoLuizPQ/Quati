import {startInnoDb} from './innodb.mjs';
import {spawn} from 'node:child_process';
import {cpSync, existsSync, mkdirSync, openSync, closeSync, readFileSync, mkdtempSync, writeFileSync, writeSync} from 'node:fs';
import {fileURLToPath, pathToFileURL} from 'node:url';
import {join, resolve} from 'node:path';
import {tmpdir} from 'node:os';
import {createSandbox, destroySandbox, isolatedEnvironment} from './isolation.mjs';

export async function runIsolatedSuite(source, args = [], stdio = 'inherit') {
  const say = (...values) => { if (stdio !== 'ignore') console.log(...values); };
  const sandbox = createSandbox(source);
  const logPath = join(sandbox.workspace, 'runner.log');
  const log = openSync(logPath, 'wx', 0o600);
  let runner;
  let mysql;
  let status = 1;
  const interrupt = () => runner?.kill('SIGINT');
  const terminate = () => runner?.kill('SIGTERM');
  process.on('SIGINT', interrupt);
  process.on('SIGTERM', terminate);
  try {
    say('Playwright: ambiente privado e isolado.');
    if(args.includes('--quati-innodb')) mysql=await startInnoDb(sandbox.root,isolatedEnvironment(sandbox));
    let clockLibrary = '';
    if (args.includes('--quati-continuity')) {
      const sourceLibrary = process.env.QUATI_TEST_FAKETIME_LIBRARY || '/usr/lib/x86_64-linux-gnu/faketime/libfaketime.so.1';
      if (!existsSync(sourceLibrary) || readFileSync(sourceLibrary).subarray(0, 4).toString('hex') !== '7f454c46') throw new Error('libfaketime required for real-engine clock tests');
      const destination = join(sandbox.root, 'var/test-libs'); mkdirSync(destination, {recursive: true, mode: 0o700});
      clockLibrary = join(destination, 'libfaketime.so.1'); cpSync(sourceLibrary, clockLibrary);
    }
    status = await new Promise((resolve, reject) => {
      runner = spawn(process.execPath, ['node_modules/@playwright/test/cli.js', 'test', ...args.filter(arg => arg !== '--quati-prod' && arg !== '--quati-continuity' && arg !== '--quati-continuity-compatibility' && arg !== '--quati-innodb')], {
        cwd: sandbox.root, env: {...isolatedEnvironment(sandbox), ...(mysql?.env||{}), QUATI_E2E_APP_ENV: args.includes('--quati-prod') ? 'prod' : 'dev', QUATI_E2E_CONTINUITY: args.includes('--quati-continuity') || args.includes('--quati-continuity-compatibility') ? '1' : '0', QUATI_E2E_CLOCK_LIBRARY: clockLibrary}, stdio: ['ignore', log, log]
      });
      runner.once('error', reject);
      runner.once('close', code => resolve(code ?? 1));
    });
  } catch (error) {
    writeSync(log, String(error.stack || error.name || 'Runner failure'));
    throw error;
  } finally {
    closeSync(log);
    if(mysql){
      try{const summary=mysql.capture();say(`InnoDB: ${summary.deadlocks} deadlocks. Evidência privada: ${mysql.directory}`);if(summary.deadlocks!==0||summary.latest_deadlock_present)status=1;}
      catch{status=1;say('InnoDB: diagnóstico indisponível; suíte reprovada.');}
      finally{try{await mysql.stop();}catch{status=1;say('InnoDB: encerramento do processo descartável falhou.');}}
    }
    try {
      const reports = join(sandbox.root, 'var/e2e-results');
      if (existsSync(reports)) {
        const destination = join(sandbox.workspace, 'results');
        mkdirSync(destination, {mode: 0o700});
        cpSync(reports, destination, {recursive: true, dereference: false});
        try {
          const report = JSON.parse(readFileSync(join(destination, 'summary.json'), 'utf8'));
          const s = report.stats;
          const failures = suite => {
            for (const spec of suite.specs || []) {
              if ((spec.tests || []).some(test => ['unexpected', 'flaky'].includes(test.status))) {
                const file = String(spec.file || '').match(/[A-Za-z0-9_-]+\.spec\.mjs$/)?.[0] || 'cenário';
                say(`Falha: ${file}:${Number(spec.line) || 0}. Consulte o log privado.`);
              }
            }
            for (const child of suite.suites || []) failures(child);
          };
          failures(report);
          say(`Playwright: ${s.expected} aprovados; ${s.unexpected} falhas; ${s.skipped} ignorados; ${s.flaky} instáveis.`);
        } catch {
          say('Playwright: resumo indisponível; consulte o log privado.');
        }
      }
    } finally {
      destroySandbox(sandbox);
      say(`${status === 0 ? 'OK' : 'FALHA'} · Log privado: ${logPath}`);
      process.off('SIGINT', interrupt);
      process.off('SIGTERM', terminate);
    }
  }

  return {code: status, workspace: sandbox.workspace};
}

if (process.argv[1] && import.meta.url === pathToFileURL(resolve(process.argv[1])).href) {
  process.umask(0o077);
  try {
    const result = await runIsolatedSuite(fileURLToPath(new URL('../', import.meta.url)), process.argv.slice(2));
    process.exitCode = result.code;
  } catch (error) {
    const diagnostic = mkdtempSync(join(tmpdir(), 'quati-runner-error-'));
    writeFileSync(join(diagnostic, 'startup.log'), String(error.stack || error.name), {mode: 0o600});
    console.error('FALHA: não foi possível executar a suíte isolada. Log privado: ' + join(diagnostic, 'startup.log'));
    process.exitCode = 1;
  }
}
