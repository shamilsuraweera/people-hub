// Dev-time: builds public/assets/icons.svg from @fluentui/svg-icons for the names in ui/icons.json.
// The output is committed, so the running app never needs Node.  Usage: npm run build:icons
import { readFileSync, writeFileSync, existsSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const src = join(root, 'node_modules/@fluentui/svg-icons/icons');
const { icons } = JSON.parse(readFileSync(join(root, 'ui/icons.json'), 'utf8'));

const inner = (file) => readFileSync(file, 'utf8').replace(/^[\s\S]*?<svg[^>]*>/, '').replace(/<\/svg>\s*$/, '').trim();

const symbols = [];
const missing = [];
for (const name of icons) {
  for (const [suffix, variant] of [['', 'regular'], ['-filled', 'filled']]) {
    const file = join(src, `${name}_20_${variant}.svg`);
    if (!existsSync(file)) { missing.push(`${name} (${variant})`); continue; }
    symbols.push(`<symbol id="i-${name}${suffix}" viewBox="0 0 20 20">${inner(file)}</symbol>`);
  }
}
if (missing.length) { console.error('Missing Fluent icons: ' + missing.join(', ')); process.exit(1); }

const out = `<svg xmlns="http://www.w3.org/2000/svg" style="display:none" aria-hidden="true">\n${symbols.join('\n')}\n</svg>\n`;
writeFileSync(join(root, 'public/assets/icons.svg'), out);
console.log(`icons.svg: ${icons.length} icons x2 variants, ${(out.length / 1024).toFixed(1)} KB`);
