// Web Worker: boots php-wasm 8.5, unpacks the app bundle into MEMFS at /app and answers request messages.
import { PHP, PHPRequestHandler, setPhpIniEntries } from '@php-wasm/universal';
import { loadWebRuntime } from '@php-wasm/web';
import { unzipSync } from 'fflate';

type Req = { id: number; url: string; method?: string; headers?: Record<string, string>; body?: Uint8Array };

const timings: Record<string, number> = {};
const t = () => performance.now();

async function boot(): Promise<PHPRequestHandler> {
  const t0 = t();
  const [runtime, zip] = await Promise.all([
    loadWebRuntime('8.5', { extensions: ['intl'] }),
    fetch('/build/app.zip').then((r) => r.arrayBuffer()),
  ]);
  timings.runtimeAndZip = t() - t0;
  const php = new PHP(runtime);

  const t1 = t();
  const files = unzipSync(new Uint8Array(zip));
  timings.unzip = t() - t1;
  const t2 = t();
  for (const [name, data] of Object.entries(files)) {
    const path = `/app/${name}`;
    if (name.endsWith('/')) { php.mkdir(path); continue; }
    php.mkdir(path.slice(0, path.lastIndexOf('/')));
    php.writeFile(path, data);
  }
  timings.writeVfs = t() - t2;

  await setPhpIniEntries(php, { memory_limit: '512M', display_errors: '0', 'opcache.enable': '1' });
  timings.boot = t() - t0;
  return new PHPRequestHandler({
    php,
    documentRoot: '/app/public',
    absoluteUrl: self.location.origin,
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
    const memory = (performance as unknown as { memory?: { usedJSHeapSize: number } }).memory?.usedJSHeapSize;
    self.postMessage({ id: msg.id, timings, jsHeapMB: memory ? Math.round(memory / 1048576) : null });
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
    return;
  }
  const body = res.bytes.slice();
  self.postMessage(
    { id: msg.id, status: res.httpStatusCode, headers: res.headers, body, ms: t() - a },
    [body.buffer],
  );
};
