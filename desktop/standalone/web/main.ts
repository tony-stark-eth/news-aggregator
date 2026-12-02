// Shell page (/web/): boots PHP in a worker, registers the request bridge (sw.ts at /sw.js) and shows the app
// in a full-size iframe. The bridge sends every request of the iframe here; this page relays it to the worker.
// The shell never navigates, so PHP (and its in-memory SQLite file) survives every page change in the app.
const worker = new Worker(new URL('./worker.js', import.meta.url), { type: 'module' });
let nextId = 1;
const pending = new Map<number, (data: any) => void>();
worker.onmessage = (e) => { pending.get(e.data.id)?.(e.data); pending.delete(e.data.id); };
worker.onerror = (e) => console.error('[standalone] worker failed', e.message);

type PhpRequest = { url: string; method?: string; headers?: Record<string, string>; body?: Uint8Array };
type PhpResponse = { status: number; headers: Record<string, string[]>; body: Uint8Array; ms: number } | { error: string };

function call<T>(msg: object, transfer: Transferable[] = []): Promise<T> {
  const id = nextId++;
  return new Promise((resolve) => { pending.set(id, resolve); worker.postMessage({ id, ...msg }, transfer); });
}
const phpFetch = (req: PhpRequest) => call<PhpResponse>(req, req.body ? [req.body.buffer] : []);

const log: string[] = [];
const status = (s: string) => { log.push(s); if (log.length > 200) log.shift(); };

navigator.serviceWorker.startMessages();
navigator.serviceWorker.addEventListener('message', (event: MessageEvent) => {
  if (event.data?.type !== 'php-request') return;
  const port = event.ports[0];
  const { url, method, headers, body } = event.data as PhpRequest;
  void phpFetch({ url, method, headers, body }).then((res) => {
    if ('error' in res) {
      console.error('[standalone] php error', res.error);
      port.postMessage(res);
      return;
    }
    status(`${method ?? 'GET'} ${url} -> ${res.status} in ${Math.round(res.ms)} ms`);
    port.postMessage({ status: res.status, headers: res.headers, body: res.body.buffer }, [res.body.buffer]);
  });
});

const t0 = performance.now();
await navigator.serviceWorker.register('/sw.js', { scope: '/' });
await navigator.serviceWorker.ready;
// First request boots PHP; the iframe would otherwise wait on it without any sign of life
const warm = await phpFetch({ url: '/health' });
const bootMs = performance.now() - t0;

const start = new URLSearchParams(location.search).get('path') ?? '/login';
const frame = document.createElement('iframe');
frame.title = 'News Aggregator';
frame.src = start.startsWith('/') && !start.startsWith('//') ? start : '/login';
frame.style.cssText = 'position:fixed;inset:0;width:100%;height:100%;border:0';
frame.addEventListener('load', () => {
  const doc = frame.contentDocument;
  if (doc) document.title = doc.title;
  document.documentElement.dataset.standaloneReady = '1';
});
document.body.replaceChildren(frame);

(window as any).standalone = {
  log,
  bootMs,
  warmStatus: 'error' in warm ? warm.error : warm.status,
  phpFetch,
  timings: () => call({ type: 'timings' }),
};
