/*
 * Service worker of the installable app (PWA).
 *
 * - Static files (/assets/ carries a content hash in each file name, icons, fonts): cache first.
 * - Pages and the article reader (/articles/{id}/content): network first; the last successful copy is kept,
 *   so pages and articles read before stay readable without a connection. Without a copy: /offline.html.
 * - htmx requests, Mercure, POSTs and other origins: never touched.
 * - The login page is never kept; logging out empties the page cache, so the next person on the device does not
 *   see the last pages.
 *
 * Plain JavaScript on purpose: a service worker must be served from the root of its scope, and public/ is
 * served as is. Raise VERSION when this file changes in a way that needs the old caches gone.
 */

const VERSION = 'v1';
const STATIC_CACHE = `static-${VERSION}`;
const PAGE_CACHE = `pages-${VERSION}`;
const OFFLINE_URL = '/offline.html';
const PAGE_CACHE_LIMIT = 60;

const PRECACHE = [OFFLINE_URL, '/favicon.svg', '/icon-192.png'];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE)
            .then((cache) => cache.addAll(PRECACHE))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys.filter((key) => key !== STATIC_CACHE && key !== PAGE_CACHE).map((key) => caches.delete(key)),
            ))
            .then(() => self.clients.claim()),
    );
});

function isStatic(url) {
    return url.pathname.startsWith('/assets/')
        || /^\/(favicon|icon-|apple-touch-icon)/.test(url.pathname);
}

function isReadable(request, url) {
    return request.mode === 'navigate' || /^\/articles\/\d+\/content$/.test(url.pathname);
}

async function trimPageCache() {
    const cache = await caches.open(PAGE_CACHE);
    const keys = await cache.keys();
    // Oldest entries first: Cache keeps insertion order
    await Promise.all(keys.slice(0, Math.max(0, keys.length - PAGE_CACHE_LIMIT)).map((key) => cache.delete(key)));
}

async function cacheFirst(request) {
    const cached = await caches.match(request);
    if (cached) {
        return cached;
    }
    const response = await fetch(request);
    if (response.ok) {
        const cache = await caches.open(STATIC_CACHE);
        await cache.put(request, response.clone());
    }

    return response;
}

/**
 * The device may be online while the server is not (away from home): the page cannot tell, so the copy says it
 * itself. assets/ts/pwa.ts shows the notice of base.html.twig when it carries data-offline-copy.
 */
async function markAsCopy(response) {
    const html = (await response.text()).replace('data-offline-notice hidden', 'data-offline-notice data-offline-copy');

    const headers = new Headers(response.headers);
    // The body changed length
    headers.delete('Content-Length');

    return new Response(html, { status: response.status, statusText: response.statusText, headers });
}

async function networkFirst(request) {
    try {
        const response = await fetch(request);
        // Only real pages: not the login form (after logout or a lapsed session)
        if (response.ok && !response.redirected && new URL(request.url).pathname !== '/login') {
            const cache = await caches.open(PAGE_CACHE);
            await cache.put(request, response.clone());
            void trimPageCache();
        }

        return response;
    } catch (error) {
        const cached = await caches.match(request, { ignoreVary: true });
        if (cached) {
            return request.mode === 'navigate' ? markAsCopy(cached) : cached;
        }
        if (request.mode === 'navigate') {
            const offline = await caches.match(OFFLINE_URL);
            if (offline) {
                return offline;
            }
        }
        throw error;
    }
}

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET') {
        return;
    }
    const url = new URL(request.url);
    if (url.origin !== self.location.origin || url.pathname.startsWith('/.well-known/')) {
        return;
    }

    if (url.pathname === '/logout') {
        event.waitUntil(caches.delete(PAGE_CACHE));
        return;
    }

    if (isStatic(url)) {
        event.respondWith(cacheFirst(request));
        return;
    }

    // htmx swaps fragments into a page that is already there: not worth keeping, and not a page on their own
    if (request.headers.has('HX-Request')) {
        return;
    }

    if (isReadable(request, url)) {
        event.respondWith(networkFirst(request));
    }
});
