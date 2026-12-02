// Page side: no Service Worker. Every navigation, form submit and asset goes through the worker's
// php.request(); the returned HTML replaces the document, stylesheets/images become blob: URLs.
const worker = new Worker(new URL('./worker.js', import.meta.url), { type: 'module' });
let nextId = 1;
const pending = new Map<number, (data: any) => void>();
worker.onmessage = (e) => {
  if (e.data.error) { console.error('[standalone] worker error', e.data.error); document.body.textContent = e.data.error; }
  pending.get(e.data.id)?.(e.data); pending.delete(e.data.id);
};
worker.onerror = (e) => console.error('[standalone] worker failed', e.message);

type PhpResponse = { status: number; headers: Record<string, string[]>; body: Uint8Array; ms: number };
function call<T>(msg: object): Promise<T> {
  const id = nextId++;
  return new Promise((resolve) => { pending.set(id, resolve); worker.postMessage({ id, ...msg }); });
}
export const phpFetch = (url: string, init: { method?: string; headers?: Record<string, string>; body?: Uint8Array } = {}) =>
  call<PhpResponse>({ url, ...init });

const log: string[] = [];
const status = (s: string) => { log.push(s); console.log('[standalone]', s); };
const blobCache = new Map<string, string>();

async function assetUrl(path: string): Promise<string> {
  if (!blobCache.has(path)) {
    const res = await phpFetch(path);
    const type = res.headers['content-type']?.[0] ?? '';
    blobCache.set(path, URL.createObjectURL(new Blob([res.body], { type })));
  }
  return blobCache.get(path)!;
}

async function render(html: string): Promise<void> {
  const doc = new DOMParser().parseFromString(html, 'text/html');
  for (const link of Array.from(doc.querySelectorAll<HTMLLinkElement>('link[href^="/"]'))) {
    const href = link.getAttribute('href')!;
    if (link.rel === 'stylesheet' || link.rel === 'icon') link.href = await assetUrl(href);
  }
  for (const img of Array.from(doc.querySelectorAll<HTMLImageElement>('img[src^="/"]'))) {
    img.src = await assetUrl(img.getAttribute('src')!);
  }
  doc.querySelectorAll('link[rel="modulepreload"]').forEach((l) => l.remove());
  // Scripts do not run when moved in via innerHTML (importmap/module scripts would need blob rewriting too).
  for (const attr of Array.from(doc.documentElement.attributes)) document.documentElement.setAttribute(attr.name, attr.value);
  document.head.innerHTML = doc.head.innerHTML;
  document.body.innerHTML = doc.body.innerHTML;
  for (const attr of Array.from(doc.body.attributes)) document.body.setAttribute(attr.name, attr.value);
}

async function navigate(url: string, init: { method?: string; headers?: Record<string, string>; body?: Uint8Array } = {}, push = true): Promise<number> {
  let res = await phpFetch(url, init);
  if (!res.body) throw new Error(`request ${url} failed`);
  status(`${init.method ?? 'GET'} ${url} -> ${res.status} in ${Math.round(res.ms)} ms`);
  for (let hops = 0; res.status >= 300 && res.status < 400 && hops < 5; hops++) {
    const loc = new URL(res.headers.location[0], location.origin);
    url = loc.pathname + loc.search;
    res = await phpFetch(url);
    status(`GET ${url} -> ${res.status} in ${Math.round(res.ms)} ms`);
  }
  await render(new TextDecoder().decode(res.body));
  if (push) history.pushState({}, '', url);
  return res.status;
}

document.addEventListener('click', (e) => {
  const a = (e.target as Element).closest('a');
  if (!a || a.target || a.origin !== location.origin || a.hasAttribute('download')) return;
  e.preventDefault();
  void navigate(a.pathname + a.search);
});
document.addEventListener('submit', (e) => {
  const form = e.target as HTMLFormElement;
  e.preventDefault();
  const method = (form.getAttribute('method') ?? 'GET').toUpperCase();
  const params = new URLSearchParams(new FormData(form, (e as SubmitEvent).submitter) as unknown as Record<string, string>);
  const action = new URL(form.getAttribute('action') || location.pathname, location.origin);
  if (method === 'GET') { void navigate(`${action.pathname}?${params}`); return; }
  void navigate(action.pathname + action.search, {
    method,
    headers: { 'content-type': 'application/x-www-form-urlencoded' },
    body: new TextEncoder().encode(params.toString()),
  });
});
addEventListener('popstate', () => void navigate(location.pathname + location.search, {}, false));

const t0 = performance.now();
(window as any).standalone = { navigate, phpFetch, log, timings: () => call({ type: 'timings' }) };
const first = await navigate(location.pathname === '/' || location.pathname.startsWith('/web/') ? '/login' : location.pathname, {}, true);
(window as any).standalone.firstRenderMs = performance.now() - t0;
status(`first render ${Math.round(performance.now() - t0)} ms (status ${first})`);
document.documentElement.dataset.standaloneReady = '1';
