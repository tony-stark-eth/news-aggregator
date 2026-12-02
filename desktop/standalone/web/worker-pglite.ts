// Web Worker, spike (package 8c): the same message protocol as worker.ts, but PHP is seanmorris php-cgi-wasm 8.5
// with pdo_pglite, and the database is PGlite + pgvector on persistent storage in this worker:
// `?storage=idb` (default, IndexedDB) or `?storage=opfs` (OPFS access handle pool). On the first start it runs the
// migrations, seeds and creates the demo account (like pglite/run-app.mjs); later starts boot on the stored database.
// Cookies (/config) and sessions (/persist/sessions) live on php-cgi-wasm's IndexedDB mounts, so a login survives.
// The runtime modules are not bundled: they find their .wasm/.so/.dat files via import.meta.url, so they are served
// as they are under /web/pg/ (pglite/node_modules in the dev server, tauri/dist/web/pg in the app).
import { Unzip, UnzipInflate } from 'fflate';

type Req = { id: number; url: string; method?: string; headers?: Record<string, string>; body?: Uint8Array };
type Bin = {
  FS: { writeFile(path: string, data: Uint8Array | string): void; mkdir(path: string): void; analyzePath(path: string): { exists: boolean }; unlink(path: string): void };
  HEAPU8: Uint8Array;
};

const PG = `${self.location.origin}/web/pg/`;
const params = new URL(self.location.href).searchParams;
const storage = params.get('storage') === 'opfs' ? 'opfs-ahp://news-aggregator' : 'idb://news-aggregator';
const DEMO_USER = 'demo@localhost';
const DEMO_PASSWORD = 'standalone-demo';

const timings: Record<string, number | string> = { storage };
const t = () => performance.now();
let appBytes = 0;
let db: any;
let cgi: any;

// php-cgi-wasm caches static files in CacheStorage (and serves them from there); the app's files live in MEMFS
Object.defineProperty(self, 'caches', { value: undefined });

const extraFiles: Record<string, string> = {
  // php-cgi-wasm passes only Host and Cookie as HTTP_* variables. The worker puts all request headers into one
  // variable that is set on every request (so nothing is left over from the last one); this puts them into $_SERVER.
  '/standalone/prepend.php': String.raw`<?php
foreach (json_decode((string) getenv('STANDALONE_HEADERS'), true) ?: [] as $name => $value) {
    $key = strtoupper(str_replace('-', '_', $name));
    if (!in_array($key, ['HOST', 'COOKIE', 'CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
        $_SERVER['HTTP_' . $key] = $value;
    }
}
unset($_SERVER['STANDALONE_HEADERS']);
// Here, not in the worker: the first request reloads /persist from IndexedDB and drops what is not stored yet
if (!is_dir('/persist/sessions')) { mkdir('/persist/sessions', 0700, true); }
`,
};
// First start only, removed after the setup
const setupFiles: Record<string, string> = {
  '/app/public/__standalone_console.php': String.raw`<?php
require dirname(__DIR__) . '/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__) . '/.env');
// Symfony Console probes the terminal with stty (proc_open) when COLUMNS is unset; php-wasm has no posix_spawnp.
putenv('COLUMNS=120'); putenv('LINES=50');
$req = json_decode(file_get_contents('php://input'), true);
$kernel = new App\Kernel($_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']);
$app = new Symfony\Bundle\FrameworkBundle\Console\Application($kernel);
$app->setAutoExit(false);
$input = new Symfony\Component\Console\Input\ArgvInput(array_merge(['console'], $req['argv']));
if (isset($req['stdin'])) { $s = fopen('php://memory', 'r+'); fwrite($s, $req['stdin']); rewind($s); $input->setStream($s); }
$out = new Symfony\Component\Console\Output\BufferedOutput();
$code = $app->run($input, $out);
header('Content-Type: text/plain');
header('X-Exit-Code: ' . $code);
echo $out->fetch();
`,
  // 30 demo articles with a vector(2048) embedding each (pglite/run-app.mjs)
  '/app/public/__standalone_articles.php': String.raw`<?php
require dirname(__DIR__) . '/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__) . '/.env');
$kernel = new App\Kernel($_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']);
$kernel->boot();
$c = $kernel->getContainer()->get('doctrine')->getConnection();
header('Content-Type: text/plain');
mt_srand(42);
$vec = static fn (): string => '[' . implode(',', array_map(static fn () => round(mt_rand() / mt_getrandmax() - 0.5, 4), range(1, 2048))) . ']';
$sources = $c->fetchFirstColumn('SELECT id FROM source ORDER BY id LIMIT 3');
for ($i = 1; $i <= 30; ++$i) {
    $c->insert('article', [
        'title' => "Standalone article $i about PHP and PostgreSQL", 'url' => "https://example.org/a/$i",
        'summary' => "Summary $i: PGlite runs PostgreSQL in WebAssembly.", 'content_text' => str_repeat("Body text $i. ", 40),
        'score' => 0.5 + $i / 100, 'sentiment_score' => ($i % 7 - 3) / 4, 'enrichment_method' => 'rule_based',
        'published_at' => gmdate('Y-m-d H:i:s', 1764600000 + $i * 3600), 'fetched_at' => gmdate('Y-m-d H:i:s', 1764700000),
        'source_id' => $sources[$i % count($sources)], 'embedding' => $vec(), 'embedding_model' => 'standalone-model',
        'keywords' => json_encode(['PHP', 'PostgreSQL']),
    ]);
}
echo "30 articles\n";
`,
};

const TYPES: Record<string, string> = {
  js: 'text/javascript', mjs: 'text/javascript', css: 'text/css', json: 'application/json', map: 'application/json',
  svg: 'image/svg+xml', png: 'image/png', jpg: 'image/jpeg', ico: 'image/x-icon', webp: 'image/webp',
  woff: 'font/woff', woff2: 'font/woff2', ttf: 'font/ttf', txt: 'text/plain', html: 'text/html; charset=utf-8',
  webmanifest: 'application/manifest+json', xml: 'application/xml',
};

/** Streams the app bundle into MEMFS at /app (as worker.ts does). */
async function unpack(bin: Bin): Promise<void> {
  const dirs = new Set<string>();
  const mkdirp = (dir: string) => {
    if (dirs.has(dir) || dir === '') return;
    mkdirp(dir.slice(0, dir.lastIndexOf('/')));
    if (!bin.FS.analyzePath(dir).exists) bin.FS.mkdir(dir);
    dirs.add(dir);
  };
  const done: [string, Uint8Array][] = [];
  const flush = () => {
    for (const [path, data] of done.splice(0)) {
      mkdirp(path.slice(0, path.lastIndexOf('/')));
      bin.FS.writeFile(path, data);
      appBytes += data.length;
    }
  };
  const unzip = new Unzip((file) => {
    if (file.name.endsWith('/')) return;
    const chunks: Uint8Array[] = [];
    file.ondata = (error, chunk, final) => {
      if (error) throw error;
      chunks.push(chunk);
      if (!final) return;
      let data = chunks[0] ?? new Uint8Array(0);
      if (chunks.length > 1) {
        data = new Uint8Array(chunks.reduce((size, c) => size + c.length, 0));
        let offset = 0;
        for (const c of chunks) { data.set(c, offset); offset += c.length; }
      }
      done.push([`/app/${file.name}`, data]);
    };
    file.start();
  });
  unzip.register(UnzipInflate);
  appBytes = 0;
  const response = await fetch('/build/app-pglite.zip');
  if (!response.ok) throw new Error(`app-pglite.zip: ${response.status}`);
  const reader = response.body!.getReader();
  for (;;) {
    const chunk = await reader.read();
    if (chunk.done) break;
    for (let i = 0; i < chunk.value.length; i += 65536) {
      unzip.push(chunk.value.subarray(i, i + 65536));
      flush();
    }
  }
  unzip.push(new Uint8Array(0), true);
  flush();
  mkdirp('/standalone');
  for (const [path, data] of Object.entries(extraFiles)) bin.FS.writeFile(path, data);
}

const int8Parser = (v: string) => (/^-?\d{1,10}$/.test(v) && Math.abs(Number(v)) <= 2147483647 ? Number(v) : v);

let queue: Promise<unknown> = Promise.resolve();
/** One request at a time: STANDALONE_HEADERS belongs to the request that runs. */
function request(url: string, init: { method?: string; headers?: Record<string, string>; body?: Uint8Array | string } = {}): Promise<Response> {
  const run = async () => {
    const headers = init.headers ?? {};
    cgi.env.STANDALONE_HEADERS = JSON.stringify(headers);
    const method = init.method ?? 'GET';
    const res = await cgi.request(new Request(new URL(url, 'http://localhost'), {
      method,
      headers,
      body: method === 'GET' || method === 'HEAD' ? undefined : (init.body as BodyInit | undefined),
    }));
    if (res instanceof Response && res.status >= 500) {
      // Monolog writes to stderr in prod
      console.error('[standalone] php', res.status, url, new TextDecoder().decode(new Uint8Array(cgi.error ?? []))
        .split('\n').filter((line) => /"level":[45]\d\d|Fatal|Uncaught/.test(line)).join('\n').slice(0, 3000));
    }
    return res instanceof Response ? res : new Response(String(res ?? 'Not found'), { status: 404 });
  };
  const result = queue.then(run, run);
  queue = result.catch(() => undefined);
  return result;
}

async function consoleCmd(argv: string[], stdin?: string): Promise<void> {
  const a = t();
  const res = await request('/__standalone_console.php', {
    method: 'POST', headers: { 'content-type': 'application/json' }, body: JSON.stringify({ argv, stdin }),
  });
  const out = await res.text();
  timings[`setup ${argv[0]}`] = Math.round(t() - a);
  if (res.headers.get('x-exit-code') !== '0') {
    const stderr = new TextDecoder().decode(new Uint8Array(cgi.error ?? []));
    throw new Error(`${argv[0]} failed (${res.status}): ${out.slice(-1000)} stderr: ${stderr.slice(-1500)}`);
  }
}

async function boot(): Promise<void> {
  const t0 = t();
  const [{ PhpCgiWorker }, { PGlite }, { vector }, ...libs] = await Promise.all([
    import(`${PG}php-cgi-wasm/PhpCgiWorker.mjs`),
    import(`${PG}@electric-sql/pglite/dist/index.js`),
    import(`${PG}@electric-sql/pglite-pgvector/dist/index.js`),
    ...['libxml', 'mbstring', 'iconv', 'intl', 'dom', 'xml', 'simplexml', 'xmlwriter', 'xmlreader', 'zlib', 'libzip', 'openssl', 'sqlite']
      .map((name) => import(`${PG}php-wasm-${name}/index.mjs`)),
  ]);
  timings.modules = Math.round(t() - t0);

  // PGlite first: pdo_pglite calls `new PGlite(dsn)` on every connect and closes it after each request, so it
  // gets this one shared, never-closed instance (pglite-class.mjs)
  const t1 = t();
  db = new PGlite(storage, { extensions: { vector } });
  await db.waitReady;
  db.close = async () => {};
  const query = db.query.bind(db);
  db.query = (sql: string, values: unknown[], options?: { parsers?: Record<number, unknown> }) => query(sql, values, options?.parsers
    ? { ...options, parsers: { ...options.parsers, 20: int8Parser } }
    : options);
  const fresh = (await db.query("SELECT to_regclass('public.doctrine_migration_versions') AS t")).rows[0].t === null;
  timings.pglite = Math.round(t() - t1);
  timings.firstStart = fresh ? 'yes' : 'no';

  const t2 = t();
  cgi = new PhpCgiWorker({
    version: '8.5',
    docroot: '/app/public',
    prefix: '/',
    entrypoint: 'index.php',
    types: TYPES,
    sharedLibs: libs.map((lib) => lib.default),
    PGlite: function SharedPGlite() { return db; },
    // php-cgi stops a script after 30 s by default (the migrations take ~32 s on IndexedDB in WebKitGTK); a fatal
    // error restarts the runtime with an empty MEMFS, so the log goes to stderr (cgi.error)
    ini: `memory_limit=512M
max_execution_time=0
opcache.enable=1
display_errors=0
log_errors=1
error_log=/dev/stderr
session.save_path=/persist/sessions
auto_prepend_file=/standalone/prepend.php`,
  });
  // A request that exits non-zero (PHP fatal error) makes php-cgi-wasm start a new runtime with an empty MEMFS
  const refresh = cgi.refresh.bind(cgi);
  cgi.refresh = () => (cgi.binary = refresh().then(async (bin: Bin) => { await unpack(bin); return bin; }));
  const bin: Bin = await cgi.binary;
  timings.runtime = Math.round(t() - t2);
  const t3 = t();
  await unpack(bin);
  timings.unpack = Math.round(t() - t3);

  if (fresh) {
    const t4 = t();
    for (const [path, data] of Object.entries(setupFiles)) bin.FS.writeFile(path, data);
    await consoleCmd(['doctrine:migrations:migrate', '-n', '--allow-no-migration']);
    await consoleCmd(['app:seed-data', '-n']);
    await consoleCmd(['app:create-admin', DEMO_USER, '--password-stdin', '-n'], `${DEMO_PASSWORD}\n`);
    const res = await request('/__standalone_articles.php');
    if (res.status !== 200) throw new Error(`articles: ${res.status} ${(await res.text()).slice(0, 2000)}`);
    const live: Bin = await cgi.binary;
    for (const path of Object.keys(setupFiles)) if (live.FS.analyzePath(path).exists) live.FS.unlink(path);
    timings.setup = Math.round(t() - t4);
  }
  timings.articles = (await db.query('SELECT COUNT(*) AS n FROM article')).rows[0].n;
  timings.boot = Math.round(t() - t0);
}

function memory(): Record<string, number | null> {
  const mb = (bytes: number) => Math.round(bytes / 1048576);
  const heap = (performance as unknown as { memory?: { usedJSHeapSize: number } }).memory?.usedJSHeapSize;
  return {
    jsHeapMB: heap ? mb(heap) : null,
    wasmMB: null,
    phpWasmMB: phpHeap ? mb(phpHeap) : null,
    pgliteWasmMB: db?.mod?.HEAPU8 ? mb(db.mod.HEAPU8.byteLength) : null,
    appMB: mb(appBytes),
  };
}
let phpHeap = 0;

const ready = boot();
ready.catch((error) => console.error('[standalone] pglite worker boot failed', error));

self.onmessage = async (event: MessageEvent<Req | { id: number; type: 'timings' }>) => {
  const msg = event.data;
  try {
    await ready;
  } catch (error) {
    self.postMessage({ id: msg.id, error: `${(error as Error)?.message ?? error} ${(error as Error)?.stack ?? ''}`, timings });
    return;
  }
  if ('type' in msg) {
    const bin = (await cgi.binary) as Bin & { FS: { readFile(path: string, opts: { encoding: 'utf8' }): string } };
    phpHeap = bin.HEAPU8.byteLength;
    let errors = '';
    for (const file of ['/tmp/php-error.log', '/app/var/log/prod.log']) {
      try { errors += bin.FS.readFile(file, { encoding: 'utf8' }); } catch { /* no log yet */ }
    }
    self.postMessage({ id: msg.id, timings, ...memory(), errors: errors.split('\n').filter((l) => /CRITICAL|ERROR|Fatal|Uncaught/.test(l)).slice(-3) });
    return;
  }
  const a = t();
  let res: Response;
  try {
    res = await request(msg.url, { method: msg.method, headers: msg.headers, body: msg.body });
  } catch (error) {
    self.postMessage({ id: msg.id, error: String((error as Error)?.stack ?? error) });
    return;
  }
  const headers: Record<string, string[]> = {};
  res.headers.forEach((value, name) => { (headers[name] ??= []).push(value); });
  const body = new Uint8Array(await res.arrayBuffer());
  self.postMessage({ id: msg.id, status: res.status, headers, body, ms: t() - a }, [body.buffer]);
};
