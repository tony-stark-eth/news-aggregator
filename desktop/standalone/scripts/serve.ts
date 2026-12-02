// Static server for the spike: serves desktop/standalone/ with COOP/COEP (SharedArrayBuffer-ready).
// Every unknown path returns web/index.html, so a reload of /sources still boots the app.
import { join, normalize } from 'node:path';

const ROOT = join(import.meta.dir, '..');
const port = Number(process.env.PORT ?? 8791);
const headers = {
  'Cross-Origin-Opener-Policy': 'same-origin',
  'Cross-Origin-Embedder-Policy': 'require-corp',
  'Cross-Origin-Resource-Policy': 'same-origin',
  'Cache-Control': 'no-store',
};

Bun.serve({
  port,
  async fetch(req) {
    const path = normalize(decodeURIComponent(new URL(req.url).pathname));
    const allowed = ['/web/', '/node_modules/', '/build/app.zip'].some((p) => path.startsWith(p));
    const file = Bun.file(join(ROOT, path));
    if (allowed && !path.endsWith('/') && (await file.exists())) {
      const type = path.endsWith('.wasm') ? 'application/wasm' : file.type;
      return new Response(file, { headers: { ...headers, 'Content-Type': type } });
    }
    return new Response(Bun.file(join(ROOT, 'web/index.html')), { headers: { ...headers, 'Content-Type': 'text/html' } });
  },
});
console.log(`standalone spike on http://localhost:${port}/`);
