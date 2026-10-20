import {cpSync, existsSync, lstatSync, mkdirSync, mkdtempSync, readFileSync, realpathSync, rmSync, statSync, writeFileSync, chmodSync, constants} from 'node:fs';
import {basename, dirname, join, relative, sep} from 'node:path';
import {tmpdir} from 'node:os';
import {randomBytes, timingSafeEqual} from 'node:crypto';

const entries = ['backend', 'bin', 'config', 'frontend', 'migrations', 'public', 'tests', 'vendor', 'node_modules', 'oidc/config', 'oidc/modules', 'oidc/vendor', 'oidc/composer.json', 'oidc/composer.lock', 'composer.json', 'composer.lock', 'package.json', 'package-lock.json', 'playwright.config.mjs'];
const inside = (parent, child) => child === parent || child.startsWith(parent + sep);

export function createSandbox(source) {
  source = realpathSync(source);
  const temporary = realpathSync(tmpdir());
  if (inside(source, temporary)) throw new Error('O temporário deve ficar fora da instalação.');
  const workspace = mkdtempSync(join(temporary, 'quati-e2e-'));
  const root = join(workspace, 'app');
  const token = randomBytes(32).toString('hex');
  chmodSync(workspace, 0o700);
  mkdirSync(root, {mode: 0o700});
  try {
    for (const entry of entries) {
      const from = join(source, entry);
      if (!existsSync(from)) throw new Error('Dependência ou código ausente: ' + entry);
      cpSync(from, join(root, entry), {
        recursive: true, dereference: true, force: false, errorOnExist: true, mode: constants.COPYFILE_FICLONE,
        filter(path) {
          const parts = relative(source, path).split(sep);
          if (parts.some(part => part === '.git' || part.startsWith('.env') || /\.local\.(php|ya?ml)$/.test(part)) || relative(source, path) === join('config', 'reference.php')) return false;
          if (!inside(source, realpathSync(path))) throw new Error('Link fora da instalação recusado.');
          return true;
        }
      });
    }
    writeFileSync(join(root, '.env'), 'APP_ENV=dev\nAPP_DEBUG=0\n', {mode: 0o600, flag: 'wx'});
    writeFileSync(join(root, '.quati-e2e.json'), JSON.stringify({version: 1, root, source, token}), {mode: 0o600, flag: 'wx'});
    return {workspace, root, token};
  } catch (error) {
    rmSync(workspace, {recursive: true, force: true});
    throw error;
  }
}

export function assertSandbox(root, env = process.env) {
  const error = () => new Error('Execução recusada: use npm test para criar uma cópia E2E isolada.');
  try {
    root = realpathSync(root);
    const workspace = dirname(root);
    if (basename(root) !== 'app' || !/^quati-e2e-[A-Za-z0-9]+$/.test(basename(workspace)) || env.QUATI_E2E_ROOT !== root || !/^[a-f0-9]{64}$/.test(env.QUATI_E2E_TOKEN || '')) throw error();
    if (lstatSync(workspace).isSymbolicLink() || (statSync(workspace).mode & 0o077) !== 0) throw error();
    if (process.getuid && statSync(workspace).uid !== process.getuid()) throw error();
    const marker = join(root, '.quati-e2e.json');
    if (lstatSync(marker).isSymbolicLink() || (statSync(marker).mode & 0o077) !== 0) throw error();
    const data = JSON.parse(readFileSync(marker, 'utf8'));
    if (data.version !== 1 || data.root !== root || inside(data.source, root) || !/^[a-f0-9]{64}$/.test(data.token || '') || !timingSafeEqual(Buffer.from(data.token), Buffer.from(env.QUATI_E2E_TOKEN))) throw error();
    return root;
  } catch {
    throw error();
  }
}

export function isolatedEnvironment(sandbox, inherited = process.env) {
  const env = {};
  for (const key of ['PATH', 'HOME', 'LANG', 'LC_ALL', 'TZ', 'LD_LIBRARY_PATH', 'PHPRC', 'PHP_INI_SCAN_DIR', 'PLAYWRIGHT_BROWSERS_PATH', 'CI', 'TERM']) {
    if (inherited[key] !== undefined) env[key] = inherited[key];
  }
  return {...env, NODE_OPTIONS: '--dns-result-order=ipv4first', QUATI_E2E_ROOT: sandbox.root, QUATI_E2E_TOKEN: sandbox.token};
}

export function destroySandbox(sandbox) {
  assertSandbox(sandbox.root, {QUATI_E2E_ROOT: sandbox.root, QUATI_E2E_TOKEN: sandbox.token});
  rmSync(sandbox.root, {recursive: true, force: true});
}
