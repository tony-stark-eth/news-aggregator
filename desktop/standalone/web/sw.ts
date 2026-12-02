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

async function askPhp(shell: Client, request: Request): Promise<PhpReply> {
  const url = new URL(request.url);
  const headers: Record<string, string> = {};
  request.headers.forEach((value, name) => { headers[name] = value; });
  const body = ['GET', 'HEAD'].includes(request.method) ? undefined : new Uint8Array(await request.arrayBuffer());
  const channel = new MessageChannel();
  const reply = new Promise<PhpReply>((resolve) => { channel.port1.onmessage = (e) => resolve(e.data); });
  shell.postMessage(
    { type: 'php-request', url: url.pathname + url.search, method: request.method, headers, body },
    body ? [channel.port2, body.buffer] : [channel.port2],
  );
  return reply;
}

async function handle(request: Request): Promise<Response> {
  const url = new URL(request.url);
  // No Mercure hub without a server; 204 tells EventSource not to reconnect
  if (url.pathname === '/.well-known/mercure') return new Response(null, { status: 204 });

  const shell = await shellClient();
  if (!shell) {
    // A page of the app opened on its own (reload of a bookmarked URL): start the shell with it
    return Response.redirect(`${SHELL}?path=${encodeURIComponent(url.pathname + url.search)}`, 302);
  }
  const reply = await askPhp(shell, request);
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
  event.respondWith(handle(event.request));
});
