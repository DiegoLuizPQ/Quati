import {spawn} from 'node:child_process';
import {cpSync, existsSync, mkdirSync, rmSync} from 'node:fs';
import {fileURLToPath, pathToFileURL} from 'node:url';
import {join, resolve} from 'node:path';
import {createSandbox, destroySandbox, isolatedEnvironment} from './isolation.mjs';

export async function runIsolatedSuite(source, args = [], stdio = 'inherit') {
  const sandbox = createSandbox(source);
  let runner;
  let status = 1;
  const interrupt = () => runner?.kill('SIGINT');
  const terminate = () => runner?.kill('SIGTERM');
  process.on('SIGINT', interrupt);
  process.on('SIGTERM', terminate);
  try {
    console.log('Suíte E2E em cópia temporária privada.');
    status = await new Promise((resolve, reject) => {
      runner = spawn(process.execPath, ['node_modules/@playwright/test/cli.js', 'test', ...args.filter(arg => arg !== '--quati-prod')], {
        cwd: sandbox.root, env: {...isolatedEnvironment(sandbox), QUATI_E2E_APP_ENV: args.includes('--quati-prod') ? 'prod' : 'dev'}, stdio
      });
      runner.once('error', reject);
      runner.once('close', code => resolve(code ?? 1));
    });
  } finally {
    try {
      const reports = join(sandbox.root, 'var/e2e-results');
      if (existsSync(reports)) {
        const destination = join(sandbox.workspace, 'results');
        mkdirSync(destination, {mode: 0o700});
        cpSync(reports, destination, {recursive: true, dereference: false});
        console.log('Artefatos dos testes: ' + destination);
      }
    } finally {
      destroySandbox(sandbox);
      if (!existsSync(join(sandbox.workspace, 'results'))) rmSync(sandbox.workspace, {recursive: true});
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
    console.error(error.message);
    process.exitCode = 1;
  }
}
