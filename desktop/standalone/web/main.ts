// Shell page (/web/): boots PHP in a worker and shows the app in a full-size iframe. Every request of the iframe
// reaches this page through a bridge, and this page relays it to the worker:
// - in a browser, the service worker web/sw.ts (served at /sw.js) posts it over a MessageChannel;
// - in the Tauri app (tauri/src-tauri/src/lib.rs), the `app` scheme handler emits a `php-request` event and takes
//   the answer through the `php_respond` command (web views run no service workers on custom schemes).
// The shell never navigates, so PHP (and its in-memory SQLite file) survives every page change in the app.
import { invoke } from '@tauri-apps/api/core';
import { listen } from '@tauri-apps/api/event';

// Spike: `?db=pglite` (or a build with STANDALONE_DB=pglite) runs worker-pglite.ts on `?storage=idb|opfs`
declare const STANDALONE_DB: string;
declare const STANDALONE_STORAGE: string;
const query = new URLSearchParams(location.search);
const pglite = (query.get('db') ?? STANDALONE_DB) === 'pglite';
const worker = pglite
  ? new Worker(new URL(`./worker-pglite.js?storage=${query.get('storage') ?? STANDALONE_STORAGE}`, import.meta.url), { type: 'module' })
  : new Worker(new URL('./worker.js', import.meta.url), { type: 'module' });
let nextId = 1;
const pending = new Map<number, (data: any) => void>();
worker.onmessage = (e) => { pending.get(e.data.id)?.(e.data); pending.delete(e.data.id); };
worker.onerror = (e) => console.error('[standalone] worker failed', e.message);

type PhpRequest = { url: string; method?: string; headers?: Record<string, string>; body?: Uint8Array };
type PhpAnswer = { status: number; headers: Record<string, string[]>; body: Uint8Array; ms: number };
type PhpResponse = PhpAnswer | { error: string };

function call<T>(msg: object, transfer: Transferable[] = []): Promise<T> {
  const id = nextId++;
  return new Promise((resolve) => { pending.set(id, resolve); worker.postMessage({ id, ...msg }, transfer); });
}
const phpFetch = (req: PhpRequest) => call<PhpResponse>(req, req.body ? [req.body.buffer] : []);

const log: string[] = [];
const status = (s: string) => { log.push(s); if (log.length > 200) log.shift(); };

async function relay(req: PhpRequest): Promise<PhpResponse> {
  const res = await phpFetch(req);
  if ('error' in res) {
    console.error('[standalone] php error', res.error);
  } else {
    status(`${req.method ?? 'GET'} ${req.url} -> ${res.status} in ${Math.round(res.ms)} ms`);
  }
  return res;
}

const toBase64 = (bytes: Uint8Array) => {
  let binary = '';
  for (let i = 0; i < bytes.length; i += 0x8000) binary += String.fromCharCode(...bytes.subarray(i, i + 0x8000));
  return btoa(binary);
};
const fromBase64 = (text: string) => Uint8Array.from(atob(text), (c) => c.charCodeAt(0));

const inTauri = '__TAURI_INTERNALS__' in window;
const t0 = performance.now();

/** Path of a redirect target inside the app, or null for another site. Symfony builds absolute URLs from the
 * worker's origin (http://localhost), so any localhost origin counts as the app. */
function appPath(location: string): string | null {
  const target = new URL(location, 'http://localhost');
  return ['localhost', 'app.localhost'].includes(target.hostname) ? target.pathname + target.search + target.hash : null;
}

/** Web views do not follow redirects from a custom-scheme handler: a page load gets a page that moves on to
 * the target (so the address and history are right), any other request gets the target's response. */
async function relayFollowingRedirects(req: PhpRequest): Promise<PhpResponse> {
  const headers = req.headers ?? {};
  const navigation = !('hx-request' in headers) && (headers.accept ?? '').startsWith('text/html');
  let res = await relay(req);
  for (let hops = 0; hops < 5 && !('error' in res) && res.status >= 300 && res.status < 400; hops++) {
    const target = res.headers.location?.[0] ? appPath(res.headers.location[0]) : null;
    if (target === null) break;
    if (navigation) {
      const html = `<!doctype html><meta http-equiv="refresh" content="0;url=${target.replaceAll('"', '&quot;')}">`
        + `<script>location.replace(${JSON.stringify(target)})</script>`;
      return { status: 200, headers: { 'content-type': ['text/html; charset=utf-8'] }, body: new TextEncoder().encode(html), ms: res.ms };
    }
    const { 'content-type': _type, 'content-length': _length, ...rest } = headers;
    res = await relay({ url: target, method: 'GET', headers: rest });
  }
  return res;
}

// Android's WebView hands custom-scheme handlers no request body. So in the Tauri app the shell keeps every body
// the app sends ("stash") and passes only its id through the scheme: a header for XHR and fetch, a query
// parameter for form posts, which the shell turns into page loads. The relay puts the body back.
const BODY_HEADER = 'x-standalone-body';
const BODY_PARAM = '__standalone_body';
type Stashed = { bytes: Uint8Array; type: string | null };
const stash = new Map<string, Promise<Stashed>>();
let nextBody = 1;

function stashBody(win: Window & typeof globalThis, body: BodyInit): string {
  const id = String(nextBody++);
  const response = new win.Response(body);
  const type = response.headers.get('content-type');
  stash.set(id, response.arrayBuffer().then((buffer) => ({ bytes: new Uint8Array(buffer), type })));
  return id;
}

/** Makes the app page in the iframe send its bodies through the stash. Runs after each page load. */
function patchBodies(win: Window & typeof globalThis): void {
  const marked = win as unknown as { standaloneBodies?: true };
  if (marked.standaloneBodies) return;
  marked.standaloneBodies = true;

  const send = win.XMLHttpRequest.prototype.send;
  win.XMLHttpRequest.prototype.send = function (this: XMLHttpRequest, body?: Document | XMLHttpRequestBodyInit | null) {
    if (body !== null && body !== undefined && !(body instanceof win.Document)) {
      this.setRequestHeader(BODY_HEADER, stashBody(win, body));
    }
    return send.call(this, body);
  };

  const fetch = win.fetch;
  win.fetch = (input: RequestInfo | URL, init?: RequestInit) => {
    if (init?.body !== null && init?.body !== undefined) {
      const headers = new win.Headers(init.headers);
      headers.set(BODY_HEADER, stashBody(win, init.body));
      init = { ...init, headers };
    }
    return fetch.call(win, input, init);
  };

  // Last listener: forms that htmx or a script took over have defaultPrevented set by now
  win.addEventListener('submit', (event: SubmitEvent) => {
    const form = event.target as HTMLFormElement;
    if (event.defaultPrevented || form.method.toLowerCase() !== 'post' || (form.target && form.target !== '_self')) return;
    event.preventDefault();
    const data = new win.FormData(form, event.submitter);
    const multipart = form.enctype === 'multipart/form-data';
    const action = new win.URL(event.submitter?.getAttribute('formaction') ?? form.action, win.location.href);
    action.searchParams.set(BODY_PARAM, stashBody(win, multipart ? data : new win.URLSearchParams(data as unknown as Record<string, string>)));
    win.location.assign(action.pathname + action.search);
  });
}

/** Puts back a stashed body; a reloaded form post whose body is gone becomes a GET. */
async function unstash(req: PhpRequest & { url: string; headers: Record<string, string> }): Promise<PhpRequest> {
  const url = new URL(req.url, 'http://localhost');
  const fromParam = url.searchParams.get(BODY_PARAM);
  url.searchParams.delete(BODY_PARAM);
  const id = req.headers[BODY_HEADER] ?? fromParam;
  const { [BODY_HEADER]: _id, ...headers } = req.headers;
  const stashed = id === null ? undefined : stash.get(id);
  if (id !== null) stash.delete(id);
  const path = url.pathname + url.search;
  if (!stashed) return { ...req, url: path, method: fromParam !== null ? 'GET' : req.method, headers };

  const { bytes, type } = await stashed;
  // The scheme saw the browser's own content type; a multipart boundary only matches the stashed bytes
  if (type && (type.startsWith('multipart/') || !headers['content-type'] || fromParam !== null)) headers['content-type'] = type;
  return { url: path, method: fromParam !== null ? 'POST' : req.method, headers, body: bytes };
}

if (inTauri) {
  type Bridged = { id: number; url: string; method: string; headers: Record<string, string>; body?: string };
  await listen<Bridged>('php-request', ({ payload }) => {
    void unstash({
      url: payload.url,
      method: payload.method,
      headers: payload.headers,
      body: payload.body ? fromBase64(payload.body) : undefined,
    }).then(relayFollowingRedirects).then((res) => {
      const answer = 'error' in res
        ? { status: 500, headers: { 'content-type': ['text/plain'] }, body: new TextEncoder().encode(res.error) }
        : res;
      const meta = toBase64(new TextEncoder().encode(JSON.stringify({ id: payload.id, status: answer.status, headers: answer.headers })));
      return invoke('php_respond', answer.body, { headers: { 'x-php-meta': meta } });
    }).catch((error: unknown) => console.error('[standalone] relay failed', payload.url, error));
  });
} else {
  navigator.serviceWorker.startMessages();
  navigator.serviceWorker.addEventListener('message', (event: MessageEvent) => {
    if (event.data?.type !== 'php-request') return;
    const port = event.ports[0];
    // Only the request fields: the worker reads a `type` field as a control message
    const { url, method, headers, body } = event.data as PhpRequest;
    void relay({ url, method, headers, body }).then((res) => {
      if ('error' in res) {
        port.postMessage(res);
        return;
      }
      port.postMessage({ status: res.status, headers: res.headers, body: res.body.buffer }, [res.body.buffer]);
    });
  });
  await navigator.serviceWorker.register('/sw.js', { scope: '/' });
  await navigator.serviceWorker.ready;
}

// First request boots PHP; the iframe would otherwise wait on it without any sign of life
const warm = await phpFetch({ url: '/health' });
const bootMs = performance.now() - t0;

// The PGlite database and the session persist, so that shell starts on the feed (which sends a new user to /login)
// '/' lands on the dashboard with a kept session and moves on to /login without one
const start = new URLSearchParams(location.search).get('path') ?? '/';
if (inTauri) {
  // Spike: the worker's timings pass the Tauri relay, which logs request URLs (STANDALONE_LOG, tauri/xvfb-inner.sh)
  void call<object>({ type: 'timings' }).then((reply) => fetch(`/__standalone/timings?${encodeURIComponent(JSON.stringify({ bootMs: Math.round(bootMs), ...reply }).slice(0, 3000))}`));
}
const frame = document.createElement('iframe');
frame.title = 'News Aggregator';
frame.src = start.startsWith('/') && !start.startsWith('//') ? start : '/login';
frame.style.cssText = 'position:fixed;inset:0;width:100%;height:100%;border:0';
frame.addEventListener('load', () => {
  const doc = frame.contentDocument;
  if (doc) document.title = doc.title;
  if (inTauri && frame.contentWindow) patchBodies(frame.contentWindow as Window & typeof globalThis);
  document.documentElement.dataset.standaloneReady = '1';
});
document.body.replaceChildren(frame);

(window as any).standalone = {
  log,
  bootMs,
  bridge: inTauri ? 'tauri' : 'service-worker',
  warmStatus: 'error' in warm ? warm.error : warm.status,
  phpFetch,
  timings: () => call({ type: 'timings' }),
  consume: () => call({ type: 'consume' }),
};
