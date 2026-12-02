// Static server for the spike: serves the shell (/web/), the php-wasm runtime and the app bundle with
// COOP/COEP (SharedArrayBuffer-ready), and the request bridge at /sw.js. Any other path is a page of the app:
// it redirects to the shell, which starts the app at that path (after that the bridge answers it).
import { join, normalize } from 'node:path';

const ROOT = join(import.meta.dir, '..');
const port = Number(process.env.PORT ?? 8791);
const headers = {
  'Cross-Origin-Opener-Policy': 'same-origin',
  'Cross-Origin-Embedder-Policy': 'require-corp',
  'Cross-Origin-Resource-Policy': 'same-origin',
  'Cache-Control': 'no-store',
};

const PROXY = '/__proxy/';
const DROPPED = ['host', 'origin', 'referer', 'cookie', 'connection', 'content-length', 'accept-encoding'];

/** The Tauri scheme handler's /__proxy/ (src-tauri/src/lib.rs) for the browser shell: PHP's outgoing requests. */
async function proxy(req: Request, target: string): Promise<Response> {
  if (!/^https?:\/\//.test(target)) return new Response('Only http and https', { status: 400 });
  const forward = new Headers([...req.headers].filter(([name]) => !DROPPED.includes(name) && !name.startsWith('sec-')));
  const answer = await fetch(target, {
    method: req.method,
    headers: forward,
    body: ['GET', 'HEAD'].includes(req.method) ? undefined : await req.arrayBuffer(),
    redirect: 'manual',
  }).catch((error: unknown) => new Response(`Proxy request failed: ${error}`, { status: 502 }));
  const out = new Headers([...answer.headers].filter(([name]) => !['content-encoding', 'content-length', 'transfer-encoding', 'connection'].includes(name)));
  out.set('X-Playground-Cors-Proxy', 'true');
  out.set('Access-Control-Allow-Origin', '*');
  out.set('Cross-Origin-Resource-Policy', 'cross-origin');
  return new Response(await answer.arrayBuffer(), { status: answer.status, headers: out });
}

Bun.serve({
  port,
  async fetch(req) {
    const url = new URL(req.url);
    const at = req.url.indexOf(PROXY);
    if (at !== -1 && url.pathname.startsWith(PROXY)) return proxy(req, req.url.slice(at + PROXY.length));
    const path = normalize(decodeURIComponent(url.pathname));
    if (path === '/web/' || path === '/web/index.html') {
      return new Response(Bun.file(join(ROOT, 'web/index.html')), { headers: { ...headers, 'Content-Type': 'text/html' } });
    }
    // PGlite spike (web/worker-pglite.ts): its runtime modules and app bundle come from pglite/
    const source = path === '/sw.js' ? '/web/dist/sw.js'
      : path === '/build/app-pglite.zip' ? '/pglite/build/app.zip'
      : path.startsWith('/web/pg/') ? `/pglite/node_modules/${path.slice('/web/pg/'.length)}`
      : path;
    const allowed = ['/web/', '/node_modules/', '/build/app.zip', '/pglite/build/app.zip', '/pglite/node_modules/'].some((p) => source.startsWith(p));
    const file = Bun.file(join(ROOT, source));
    if (allowed && !source.endsWith('/') && (await file.exists())) {
      const type = source.endsWith('.wasm') ? 'application/wasm' : file.type;
      return new Response(file, { headers: { ...headers, 'Content-Type': type } });
    }
    if (source.startsWith('/web/') || source.startsWith('/node_modules/') || source.startsWith('/build/')) {
      return new Response('Not found', { status: 404, headers });
    }
    return Response.redirect(`/web/?path=${encodeURIComponent(url.pathname + url.search)}`, 302);
  },
});
console.log(`standalone spike on http://localhost:${port}/web/`);
