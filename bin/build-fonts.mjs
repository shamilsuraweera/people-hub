// Dev-time: copies the Manrope variable font (latin + latin-ext) into public/assets/fonts. Output is committed.
import { copyFileSync, mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const from = join(root, 'node_modules/@fontsource-variable/manrope');
const to = join(root, 'public/assets/fonts');
mkdirSync(to, { recursive: true });
for (const f of ['latin', 'latin-ext']) copyFileSync(join(from, `files/manrope-${f}-wght-normal.woff2`), join(to, `manrope-${f}.woff2`));
copyFileSync(join(from, 'LICENSE'), join(to, 'Manrope-OFL-LICENSE.txt'));
console.log('fonts copied');
