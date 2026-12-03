// Request bridge: every same-origin request of the app (pages, htmx, importmap modules, stylesheets, fonts)
// is answered by PHP in the shell's worker. The shell page (/web/) holds the worker and stays loaded; the app
// runs in its iframe, so a full navigation inside the app does not restart PHP. Served at /sw.js so that the
// app's own registration (assets/ts/pwa.ts) re-registers this script instead of public/sw.js.
/// <reference lib="webworker" />
declare const self: ServiceWorkerGlobalScope;

const SHELL = '/web/';
// Files of the shell itself, served by the static server
const PASSTHROUGH = ['/web/', '/node_modules/', '/build/', '/sw.js', '/__proxy/'];
const ISOLATION = {
  'Cross-Origin-Embedder-Policy': 'require-corp',
  'Cross-Origin-Resource-Policy': 'same-origin',
};

type PhpReply = { status: number; headers: Record<string, string[]>; body: ArrayBuffer } | { error: string };

self.addEventListener('install', () => void self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

async function shellClient(): Promise<Client | undefined> {
  const all = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
  return all.find((client) => new URL(client.url).pathname.startsWith(SHELL));
}

// A service worker never sees Origin or Sec-Fetch-Site (the browser adds them after it), but Symfony's stateless
// CSRF check of htmx posts (Mark all read) relies on them. They are rebuilt from what the worker can prove: the
// client that sent a fetch or XHR, else the referrer of a navigation (a form post). An unknown initiator gets no
// Origin, so the check fails as it should; a cross-site one gets its own origin.
async function initiatorOrigin(event: FetchEvent): Promise<string | null> {
  const client = event.clientId === '' ? undefined : await self.clients.get(event.clientId);
  const source = client?.url ?? event.request.referrer;
  if (source === '' || source === 'about:client') return null;
  try {
    return new URL(source).origin;
  } catch {
    return null;
  }
}

async function requestHeaders(event: FetchEvent): Promise<Record<string, string>> {
  const headers: Record<string, string> = {};
  event.request.headers.forEach((value, name) => { headers[name] = value; });
  if (['GET', 'HEAD'].includes(event.request.method)) return headers;
  const origin = await initiatorOrigin(event);
  if (origin !== null) {
    headers.origin = origin;
    headers['sec-fetch-site'] = origin === self.location.origin ? 'same-origin' : 'cross-site';
  }
  return headers;
}

async function askPhp(shell: Client, event: FetchEvent): Promise<PhpReply> {
  const request = event.request;
  const url = new URL(request.url);
  const headers = await requestHeaders(event);
  const body = ['GET', 'HEAD'].includes(request.method) ? undefined : new Uint8Array(await request.arrayBuffer());
  const channel = new MessageChannel();
  const reply = new Promise<PhpReply>((resolve) => { channel.port1.onmessage = (e) => resolve(e.data); });
  shell.postMessage(
    { type: 'php-request', url: url.pathname + url.search, method: request.method, headers, body },
    body ? [channel.port2, body.buffer] : [channel.port2],
  );
  return reply;
}

async function handle(event: FetchEvent): Promise<Response> {
  const request = event.request;
  const url = new URL(request.url);
  // No Mercure hub without a server; 204 tells EventSource not to reconnect
  if (url.pathname === '/.well-known/mercure') return new Response(null, { status: 204 });

  const shell = await shellClient();
  if (!shell) {
    // A page of the app opened on its own (reload of a bookmarked URL): start the shell with it
    return Response.redirect(`${SHELL}?path=${encodeURIComponent(url.pathname + url.search)}`, 302);
  }
  const reply = await askPhp(shell, event);
  if ('error' in reply) return new Response(reply.error, { status: 500, headers: { 'Content-Type': 'text/plain', ...ISOLATION } });

  const headers = new Headers(ISOLATION);
  for (const [name, values] of Object.entries(reply.headers)) {
    for (const value of values) headers.append(name, value);
  }
  const empty = reply.status === 204 || reply.status === 304 || request.method === 'HEAD';
  return new Response(empty ? null : reply.body, { status: reply.status, headers });
}

self.addEventListener('fetch', (event) => {
  const url = new URL(event.request.url);
  if (url.origin !== self.location.origin || PASSTHROUGH.some((prefix) => url.pathname.startsWith(prefix))) return;
  event.respondWith(handle(event));
});
