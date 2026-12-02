// Web Worker: boots php-wasm 8.5, unpacks the app bundle into MEMFS at /app and answers request messages.
// The database, search index, sessions and cookies are kept in IndexedDB across starts (persist.ts).
import { PHP, PHPRequestHandler, setPhpIniEntries } from '@php-wasm/universal';
import { loadWebRuntime } from '@php-wasm/web';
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

async function boot(): Promise<PHPRequestHandler> {
  const t0 = t();
  const [runtime, zip] = await Promise.all([
    loadWebRuntime('8.5', { extensions: ['intl'] }),
    fetch('/build/app.zip'),
  ]);
  timings.runtime = t() - t0;
  php = new PHP(runtime);

  const t1 = t();
  await unpack(php, zip);
  timings.unpack = t() - t1;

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

const ready = boot();

self.onmessage = async (event: MessageEvent<Req | { id: number; type: 'timings' }>) => {
  const msg = event.data;
  let handler: PHPRequestHandler;
  try {
    handler = await ready;
  } catch (error) {
    self.postMessage({ id: msg.id, error: String((error as Error)?.stack ?? error) });
    return;
  }
  if ('type' in msg) {
    self.postMessage({ id: msg.id, timings, ...memory() });
    return;
  }
  const a = t();
  let res;
  try {
    res = await handler.request({
      url: msg.url,
      method: (msg.method ?? 'GET') as 'GET',
      headers: msg.headers,
      body: msg.body,
    });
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
};
