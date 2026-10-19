import { build } from 'esbuild';
import { mkdir, copyFile, readFile, readdir, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
await mkdir('public/assets', { recursive: true });
const result = await build({
  entryPoints: ['frontend/scripts/app.js'],
  outfile: 'public/assets/app.js',
  bundle: true,
  minify: true,
  platform: 'browser',
  target: ['es2020'],
  legalComments: 'eof',
  metafile: true,
});
await copyFile('frontend/styles/app.css', 'public/assets/app.css');
const names = new Set();
for (const input of Object.keys(result.metafile.inputs)) {
  if (!input.startsWith('node_modules/')) continue;
  const parts = input.slice('node_modules/'.length).split('/');
  names.add(parts[0].startsWith('@') ? parts.slice(0, 2).join('/') : parts[0]);
}
let notices = 'Quati / Bibliotecas incorporadas ao JavaScript local\n\n';
for (const name of [...names].sort()) {
  const dir = join('node_modules', name);
  const pkg = JSON.parse(await readFile(join(dir, 'package.json'), 'utf8'));
  notices += `${pkg.name} ${pkg.version} (${pkg.license ?? 'ver pacote'})\n`;
  for (const filename of (await readdir(dir)).filter((f) => /^(licen[sc]e|copying)/i.test(f))) {
    notices += `${await readFile(join(dir, filename), 'utf8')}\n`;
  }
  notices += '\n';
}
await writeFile('public/assets/THIRD_PARTY_NOTICES.txt', notices);
console.log('Assets locais e avisos de licença compilados em public/assets.');
