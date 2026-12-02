// Boots the bundled Symfony app in php-wasm (Node), logs in and renders the dashboard.
// Usage: node scripts/node-poc.mjs [--memfs] [--intl] [--crawl] [--out=dir]
// Exits with 1 when a page answers with a server error, the login fails or a crawled page fails (CI smoke test).
//   --memfs  unpack build/app.zip into the in-memory FS (what the browser does) instead of mounting the host dir
//   --intl   load the intl extension
import { PHP, PHPRequestHandler, setPhpIniEntries } from '@php-wasm/universal';
import { loadNodeRuntime, createNodeFsMountHandler } from '@php-wasm/node';
import { unzipSync } from 'fflate';
import { readFileSync, writeFileSync, mkdirSync, statSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = dirname(dirname(fileURLToPath(import.meta.url)));
const args = new Set(process.argv.slice(2));
const OUT = join(HERE, 'build', 'node-out');
mkdirSync(OUT, { recursive: true });

const t = () => performance.now();
const ms = (a) => `${Math.round(t() - a)} ms`;
const mem = () => {
  const m = process.memoryUsage();
  return `rss ${Math.round(m.rss / 1048576)} MB, arrayBuffers ${Math.round(m.arrayBuffers / 1048576)} MB`;
};

const t0 = t();
const php = new PHP(await loadNodeRuntime('8.5', { extensions: args.has('--intl') ? ['intl'] : [], emscriptenOptions: { processId: 1 } }));
console.log(`runtime loaded: ${ms(t0)} (${mem()})`);

const t1 = t();
if (args.has('--memfs')) {
  const files = unzipSync(readFileSync(join(HERE, 'build', 'app.zip')));
  let n = 0;
  for (const [name, data] of Object.entries(files)) {
    const path = `/app/${name}`;
    if (name.endsWith('/')) { php.mkdir(path); continue; }
    php.mkdir(dirname(path));
    php.writeFile(path, data);
    n++;
  }
  console.log(`unzipped ${n} files into MEMFS: ${ms(t1)} (${mem()})`);
} else {
  php.mkdir('/app');
  await php.mount('/app', createNodeFsMountHandler(join(HERE, 'build', 'app')));
  console.log(`host dir mounted: ${ms(t1)}`);
}

await setPhpIniEntries(php, {
  memory_limit: '512M',
  'opcache.enable': '1',
  'opcache.enable_cli': '1',
  display_errors: '0',
  log_errors: '1',
  error_log: '/tmp/php-error.log',
});

const handler = new PHPRequestHandler({
  php,
  documentRoot: '/app/public',
  absoluteUrl: 'http://localhost',
  getFileNotFoundAction: () => ({ type: 'internal-redirect', uri: '/index.php' }),
});

const problems = [];
async function req(label, request) {
  const a = t();
  const res = await handler.request(request);
  const took = ms(a);
  const loc = res.headers.location?.[0] ?? '';
  console.log(`${label}: ${request.method ?? 'GET'} ${request.url} -> ${res.httpStatusCode} ${loc} ${res.bytes.length} B in ${took}`);
  writeFileSync(join(OUT, `${label}.html`), res.bytes);
  if (res.httpStatusCode >= 500) {
    problems.push(`${request.url} ${res.httpStatusCode}`);
    console.log(res.text.match(/<title>([^<]*)/)?.[1]);
    console.log("stderr:", res.errors.split("\n").filter((l) => l.includes("CRITICAL") || l.includes("ERROR")).join("\n").slice(0, 1500));
    try { console.log('error_log:', php.readFileAsText('/tmp/php-error.log').slice(-3000)); } catch {}
  }
  return res;
}

const login = await req('login-first', { url: '/login' });
await req('login-warm', { url: '/login' });
const token = login.text.match(/name="_csrf_token"\s+value="([^"]+)"/)?.[1]
  ?? login.text.match(/value="([^"]+)"\s+name="_csrf_token"/)?.[1];
console.log(`csrf token found: ${Boolean(token)}`);

const body = new URLSearchParams({ _username: 'demo@localhost', _password: 'standalone-demo', _csrf_token: token ?? '' }).toString();
const loginPost = await req('login-post', {
  url: '/login',
  method: 'POST',
  headers: { 'content-type': 'application/x-www-form-urlencoded' },
  body,
});
// A failed login redirects back to /login
if (loginPost.httpStatusCode !== 302 || (loginPost.headers.location?.[0] ?? '').includes('/login')) problems.push('login failed');
const dash = await req('dashboard-first', { url: '/' });
await req('dashboard-warm', { url: '/' });
await req('dashboard-warm2', { url: '/' });
const cards = (dash.text.match(/data-article-card/g) ?? []).length;
console.log(`dashboard article cards: ${cards}; title: ${dash.text.match(/<title>([^<]*)/)?.[1]}`);
await req('asset-css', { url: dash.text.match(/href="(\/assets\/[^"]+\.css)"/)?.[1] ?? '/favicon.svg' });
await req('sources', { url: '/sources' });
await req('search', { url: '/search?q=php' });

if (args.has('--crawl')) {
  // Every parameterless GET page plus one article: finds Postgres-only SQL and missing extensions.
  const articleId = dash.text.match(/\/articles\/(\d+)\/content/)?.[1];
  const pages = ['/alerts', '/alerts/new', '/chat', '/chat/conversations', '/digests', '/digests/new', '/health',
    '/notifications', '/settings', '/settings/pipelines', '/settings/pipelines/status', '/sources/new',
    '/sources/export.opml', '/stats/ai', '/?filter=unread', '/?filter=bookmarked', '/?sentiment=5',
    ...(articleId ? [`/articles/${articleId}/content`] : [])];
  const failed = [];
  for (const url of pages) {
    const res = await req(`crawl${url.replace(/[^a-z0-9]+/gi, '_')}`, { url });
    if (res.httpStatusCode >= 400) failed.push(`${url} ${res.httpStatusCode}`);
  }
  console.log(`crawl: ${pages.length - failed.length}/${pages.length} ok; failed: ${failed.join(', ') || 'none'}`);
  problems.push(...failed);
}

console.log(`total: ${ms(t0)} (${mem()})`);
const wasm = join(HERE, 'node_modules/@php-wasm/node-8-5/asyncify/8_5_13/php_8_5.wasm');
try { console.log(`wasm size: ${(statSync(wasm).size / 1048576).toFixed(1)} MB`); } catch {}
console.log(problems.length === 0 ? 'smoke test passed' : `problems: ${problems.join(', ')}`);
process.exit(problems.length === 0 ? 0 : 1);
