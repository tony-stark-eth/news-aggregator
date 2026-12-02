// Web Worker: boots php-wasm 8.5, unpacks the app bundle into MEMFS at /app and answers request messages.
// The database, search index, sessions and cookies are kept in IndexedDB across starts (persist.ts).
import { PHP, PHPRequestHandler, setPhpIniEntries } from '@php-wasm/universal';
import { certificateToPEM, generateCertificate, loadWebRuntime } from '@php-wasm/web';
import { Unzip, UnzipInflate } from 'fflate';
import { Persistence } from './persist';

type Req = { id: number; url: string; method?: string; headers?: Record<string, string>; body?: Uint8Array };

const timings: Record<string, number | string> = {};
const t = () => performance.now();
let php: PHP | undefined;
let persistence: Persistence | undefined;
let appBytes = 0;

/** Streams the app bundle into MEMFS at /app: each file is inflated and written while the zip downloads, so
 * neither the whole zip nor all inflated files sit in the JS heap at once. */
async function unpack(php: PHP, response: Response): Promise<void> {
  // fflate calls back for many small files inside one push(); writing there nests too deep for the stack
  const done: [string, Uint8Array][] = [];
  const flush = () => {
    for (const [path, data] of done.splice(0)) {
      php.mkdir(path.slice(0, path.lastIndexOf('/')));
      php.writeFile(path, data);
      appBytes += data.length;
    }
  };
  const unzip = new Unzip((file) => {
    const path = `/app/${file.name}`;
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
      done.push([path, data]);
    };
    file.start();
  });
  unzip.register(UnzipInflate);
  const reader = response.body!.getReader();
  for (;;) {
    const chunk = await reader.read();
    if (chunk.done) break;
    // Small slices keep the number of files finished within one push() low
    for (let i = 0; i < chunk.value.length; i += 65536) {
      unzip.push(chunk.value.subarray(i, i + 65536));
      flush();
    }
  }
  unzip.push(new Uint8Array(0), true);
  flush();
}

/** Bytes held in MEMFS below a directory. */
function treeBytes(php: PHP, dir: string): number {
  if (!php.isDir(dir)) return 0;
  let total = 0;
  for (const name of php.listFiles(dir)) {
    const path = `${dir}/${name}`;
    total += php.isDir(path) ? treeBytes(php, path) : php.readFileAsBuffer(path).length;
  }
  return total;
}

function memory(): Record<string, number | null> {
  const mb = (bytes: number) => Math.round(bytes / 1048576);
  const heap = (performance as unknown as { memory?: { usedJSHeapSize: number } }).memory?.usedJSHeapSize;
  const module = php && Object.getOwnPropertySymbols(php)
    .map((symbol) => (php as unknown as Record<symbol, { HEAPU8?: Uint8Array }>)[symbol])
    .find((value) => value?.HEAPU8 instanceof Uint8Array);
  return {
    jsHeapMB: heap ? mb(heap) : null,
    wasmMB: module?.HEAPU8 ? mb(module.HEAPU8.byteLength) : null,
    appMB: mb(appBytes),
    opcacheMB: php ? mb(treeBytes(php, '/internal/shared/opcache')) : null,
    saves: persistence?.saves ?? null,
    savedMB: persistence ? mb(persistence.savedBytes) : null,
  };
}

/** PHP's sockets become fetch() calls (tcpOverFetch): TLS ends in JS with a certificate of this CA, which PHP
 * trusts, and the request goes out with fetch(); what the web view refuses for CORS goes through /__proxy/ (the
 * Tauri scheme handler, or scripts/serve.ts). Feeds, full text and AI calls work this way without a server. */
const CA_FILE = '/internal/shared/standalone-ca.pem';
const CORS_PROXY = `${self.location.origin}/__proxy/`;

async function boot(): Promise<PHPRequestHandler> {
  const t0 = t();
  const CAroot = await generateCertificate({
    subject: { commonName: 'News Aggregator Standalone CA', organizationName: 'News Aggregator' },
    basicConstraints: { ca: true },
  });
  const [runtime, zip] = await Promise.all([
    loadWebRuntime('8.5', { extensions: ['intl'], tcpOverFetch: { CAroot, corsProxyUrl: CORS_PROXY } }),
    fetch('/build/app.zip'),
  ]);
  timings.runtime = t() - t0;
  php = new PHP(runtime);

  const t1 = t();
  await unpack(php, zip);
  timings.unpack = t() - t1;

  php.mkdir('/internal/shared');
  php.writeFile(CA_FILE, certificateToPEM(CAroot.certificate));

  const t2 = t();
  const restore = await Persistence.boot(php);
  persistence = restore.persistence;
  timings.restore = t() - t2;
  timings.state = restore.restored;
  timings.stateFiles = restore.files;

  await setPhpIniEntries(php, {
    memory_limit: '512M',
    display_errors: '0',
    'opcache.enable': '1',
    // Symfony's native session handler uses this path; persist.ts keeps it
    'session.save_path': '/app/var/sessions',
    'openssl.cafile': CA_FILE,
    'curl.cainfo': CA_FILE,
    allow_url_fopen: '1',
  });
  timings.boot = t() - t0;
  return new PHPRequestHandler({
    php,
    documentRoot: '/app/public',
    absoluteUrl: self.location.origin,
    cookieStore: persistence.cookieStore,
    getFileNotFoundAction: () => ({ type: 'internal-redirect', uri: '/index.php' }),
  });
}

/** The one PHP instance takes one request at a time (a second one gets a 500 from php-wasm), so every request
 * waits here for the ones before it, in order. */
let tail: Promise<unknown> = Promise.resolve();
function exclusive<T>(run: () => Promise<T>): Promise<T> {
  const result = tail.then(run, run);
  tail = result.catch(() => undefined);
  return result;
}

/** Messenger without a worker process: the queued source fetches (`async`) and the fetch schedule
 * (`scheduler_fetch`, one DispatchDueSourcesMessage a minute) are consumed in PHP, one message per run, so page
 * requests that arrive meanwhile go between two runs. Without an API key and full text, no enrichment or embedding
 * jobs are queued (FetchSourceHandler, ArticleEmbeddingListener); their queues are consumed anyway, so nothing
 * piles up. The maintenance schedule (`scheduler_maintenance`: daily cleanup, digests, sentiment backfill; no full
 * reindex and no embedding backfill in the bundle) comes last, so it only runs when nothing else waits. The script
 * is written per boot and answers only with the boot's key. */
const CONSUME_URL = '/__standalone_consume.php';
const CONSUME_KEY = crypto.randomUUID();
const CONSUME_SCRIPT = String.raw`<?php
if (($_SERVER['HTTP_X_STANDALONE_KEY'] ?? '') !== '${CONSUME_KEY}') { http_response_code(404); exit; }
require dirname(__DIR__) . '/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__) . '/.env');
// Symfony Console probes the terminal with stty (proc_open) when COLUMNS is unset
putenv('COLUMNS=120'); putenv('LINES=50');
$kernel = new App\Kernel($_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']);
$kernel->boot();
$events = $kernel->getContainer()->get('event_dispatcher');
$events->addListener(
    Symfony\Component\Messenger\Event\WorkerRunningEvent::class,
    static function (Symfony\Component\Messenger\Event\WorkerRunningEvent $event): void {
        if ($event->isWorkerIdle()) { $event->getWorker()->stop(); }
    },
);
$handled = 0;
$count = static function () use (&$handled): void { ++$handled; };
$events->addListener(Symfony\Component\Messenger\Event\WorkerMessageHandledEvent::class, $count);
$events->addListener(Symfony\Component\Messenger\Event\WorkerMessageFailedEvent::class, $count);
$app = new Symfony\Bundle\FrameworkBundle\Console\Application($kernel);
$app->setAutoExit(false);
$out = new Symfony\Component\Console\Output\BufferedOutput();
$code = $app->run(new Symfony\Component\Console\Input\ArrayInput([
    'command' => 'messenger:consume', 'receivers' => ['scheduler_fetch', 'async', 'async_enrich', 'async_background', 'scheduler_maintenance'], '--limit' => 1, '--time-limit' => 60, '--sleep' => 0,
]), $out);
header('Content-Type: text/plain');
header('X-Exit-Code: ' . $code);
header('X-Handled: ' . $handled);
echo $out->fetch();
`;
let consuming: Promise<void> | undefined;
let consumeAgain = false;

/** Runs the consumer once, or once more after the current run when asked while it runs. */
function consume(handler: PHPRequestHandler): Promise<void> {
  if (consuming) { consumeAgain = true; return consuming; }
  consuming = (async () => {
    do {
      consumeAgain = false;
      // At most 50 messages in a row; the next timer tick goes on
      for (let run = 0; run < 50; run++) {
        const a = t();
        let handled = 0;
        try {
          const res = await exclusive(() => handler.request({ url: CONSUME_URL, method: 'POST', headers: { 'x-standalone-key': CONSUME_KEY } }));
          handled = Number(res.headers['x-handled']?.[0] ?? 0);
          timings.consumeMs = Math.round(t() - a);
          timings.consumeStatus = res.httpStatusCode;
          timings.consumeOutput = res.text.slice(-300);
          timings.consumed = Number(timings.consumed ?? 0) + handled;
        } catch (error) {
          timings.consumeOutput = String(error).slice(0, 300);
        }
        await persistence?.sync();
        if (handled === 0) break;
      }
    } while (consumeAgain);
  })().finally(() => { consuming = undefined; });
  return consuming;
}

const ready = boot().then((handler) => {
  php!.writeFile(`/app/public${CONSUME_URL}`, CONSUME_SCRIPT);
  setInterval(() => void consume(handler), 30_000);
  return handler;
});

self.onmessage = async (event: MessageEvent<Req | { id: number; type: 'timings' | 'consume' }>) => {
  const msg = event.data;
  let handler: PHPRequestHandler;
  try {
    handler = await ready;
  } catch (error) {
    self.postMessage({ id: msg.id, error: String((error as Error)?.stack ?? error) });
    return;
  }
  if ('type' in msg) {
    if (msg.type === 'consume') await consume(handler);
    self.postMessage({ id: msg.id, timings, ...memory() });
    return;
  }
  const a = t();
  let res;
  try {
    res = await exclusive(() => handler.request({
      url: msg.url,
      method: (msg.method ?? 'GET') as 'GET',
      headers: msg.headers,
      body: msg.body,
    }));
  } catch (error) {
    self.postMessage({ id: msg.id, error: String((error as Error)?.stack ?? error) });
    void persistence?.sync();
    return;
  }
  const body = res.bytes.slice();
  self.postMessage(
    { id: msg.id, status: res.httpStatusCode, headers: res.headers, body, ms: t() - a },
    [body.buffer],
  );
  // After the answer, so saving does not delay the page; the next request's save waits for this one
  void persistence?.sync();
  // A post may have queued a source fetch (Fetch, Fetch All, a new source)
  if (msg.method && msg.method !== 'GET' && msg.url !== CONSUME_URL) void consume(handler);
};
