// Bundles web/main.ts, web/worker.ts and the request bridge web/sw.ts. The php-wasm loader modules stay unbundled and are loaded from
// /node_modules, because they find their .wasm via new URL(..., import.meta.url); Vite-style "?url"
// imports (the intl .so) become plain URL strings.
import type { BunPlugin } from 'bun';
import { join, dirname } from 'node:path';
import { existsSync, rmSync } from 'node:fs';

const ROOT = dirname(import.meta.dir);
// scripts/trim-icu.sh: 6 MB instead of 30 MB, loaded into memory at every start
const TRIMMED_ICU = join(ROOT, 'build/icu/icudt74l.dat');
const icu = existsSync(TRIMMED_ICU) ? 'trimmed' : 'full (run scripts/trim-icu.sh)';

const phpWasmAssets: BunPlugin = {
  name: 'php-wasm-assets',
  setup(build) {
    build.onResolve({ filter: /\.(so|wasm)\?url$/ }, (args) => ({
      path: join(args.resolveDir, args.path.replace(/\?url$/, '')),
      namespace: 'asset-url',
    }));
    build.onLoad({ filter: /.*/, namespace: 'asset-url' }, (args) => ({
      contents: `export default ${JSON.stringify('/' + args.path.slice(ROOT.length + 1))};`,
      loader: 'js',
    }));
    if (existsSync(TRIMMED_ICU)) {
      build.onResolve({ filter: /\/shared\/icu\.dat$/ }, () => ({ path: TRIMMED_ICU }));
    }
    build.onResolve({ filter: /\/php_8_5\.js$/ }, (args) => ({
      path: '/' + join(args.resolveDir, args.path).slice(ROOT.length + 1),
      external: true,
    }));
  },
};

// Chunk names carry hashes: start from an empty folder, else old chunks pile up in the staged app
rmSync(join(ROOT, 'web/dist'), { recursive: true, force: true });
const result = await Bun.build({
  entrypoints: [join(ROOT, 'web/main.ts'), join(ROOT, 'web/worker.ts'), join(ROOT, 'web/worker-pglite.ts')],
  outdir: join(ROOT, 'web/dist'),
  target: 'browser',
  format: 'esm',
  splitting: true,
  plugins: [phpWasmAssets],
  // Default worker of the shell: sqlite (worker.ts) or pglite (worker-pglite.ts, spike)
  define: {
    STANDALONE_DB: JSON.stringify(process.env.STANDALONE_DB ?? 'sqlite'),
    STANDALONE_STORAGE: JSON.stringify(process.env.STANDALONE_STORAGE ?? 'idb'),
  },
  // Node-only branches of @php-wasm/universal; never reached in a browser
  external: ['worker_threads', 'fs', 'path', 'url', 'crypto', 'os', 'child_process', 'module', 'net', 'stream'],
});
if (!result.success) {
  for (const log of result.logs) console.error(log);
  process.exit(1);
}
// Bun keeps the original specifier for externals; point the 8.5 loader imports at node_modules.
for (const out of result.outputs) {
  if (!out.path.endsWith('.js')) continue;
  const code = await Bun.file(out.path).text();
  if (!code.includes('php_8_5.js')) continue;
  await Bun.write(out.path, code
    .replaceAll('"./jspi/php_8_5.js"', '"/node_modules/@php-wasm/web-8-5/jspi/php_8_5.js"')
    .replaceAll('"./asyncify/php_8_5.js"', '"/node_modules/@php-wasm/web-8-5/asyncify/php_8_5.js"'));
}
// The bridge is a classic script: the app's own register('/sw.js') (assets/ts/pwa.ts) has no type: 'module'
const sw = await Bun.build({ entrypoints: [join(ROOT, 'web/sw.ts')], outdir: join(ROOT, 'web/dist'), target: 'browser', format: 'iife' });
if (!sw.success) {
  for (const log of sw.logs) console.error(log);
  process.exit(1);
}
result.outputs.push(...sw.outputs);
for (const out of result.outputs) console.log(`${out.path.slice(ROOT.length + 1)} ${(out.size / 1024).toFixed(0)} KB`);
console.log(`ICU data: ${icu}`);
