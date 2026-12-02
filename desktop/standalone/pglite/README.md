# Standalone on PGlite (spike, package 8c step 2)

Question: can the app run on PostgreSQL in WebAssembly (PGlite) inside PHP in WebAssembly, instead of SQLite?
Answer in Node: yes. Migrations, seeding, login, the dashboard, 17 other pages and the pgvector query work.

## Run

```bash
cd desktop/standalone/pglite
npm install                      # versions pinned exactly in package.json (lock files are ignored repo-wide)
node step1-pdo.mjs               # step 1: PDO on PGlite, pgvector distance query
bash build-bundle.sh             # prod bundle in build/app (Docker image app-php-dev, as ../scripts/build-bundle.sh)
node run-app.mjs --dbal-only     # step 2: Doctrine DBAL
node run-app.mjs                 # step 3: migrate, seed, admin, 30 articles + vector search, login, dashboard, crawl
node run-app.mjs --data-dir=$PWD/build/pgdata               # the same on a PGlite directory on disk
node run-app.mjs --data-dir=$PWD/build/pgdata --boot-only   # boot on that existing database
```

Pages go to `build/out/`. Login: `demo@localhost` / `standalone-demo`.

## Packages

- `php-wasm` 0.2.0 (seanmorris; PHP 8.0.30–8.5.2, 8.5 = 8.5.2) and `php-cgi-wasm` 0.2.0 (CGI SAPI, request
  routing, cookie jar). Both prebuilt binaries have `pdo_pglite` compiled in, registered as PDO driver `pgsql`.
  The npm package `pdo-pglite` 0.2.0 only holds the build files for custom builds; it is not needed at runtime.
- Extensions as shared libraries, `php-wasm-*` 0.2.0: libxml (without it, dom/xml and every extension listed
  after them failed to load), mbstring, iconv, intl, dom, xml, simplexml, xmlwriter, xmlreader, zlib, libzip, openssl, sqlite
  (pdo_sqlite for Loupe). Built in: ctype, tokenizer, session, OPcache, PDO, bcmath.
- `@electric-sql/pglite` 0.6.1 (PostgreSQL 19) and `@electric-sql/pglite-pgvector` 0.1.1 (vector 0.8.7). The
  pdo-pglite README asks for PGlite ^0.5.8; 0.6.1 works.

## What it takes

- `pglite-class.mjs`: pdo_pglite calls `new PGlite(dataDir)` with no options on every PDO connect and closes it
  when PDO goes away. The wrapper returns one shared instance per data dir, with pgvector loaded, and ignores
  `close()`. The PGlite instance lives in JS, so it survives a runtime refresh.
- int8 as string: php-wasm is wasm32 (`PHP_INT_SIZE` 4) and pdo_pglite returns every int8 as a string, so
  `COUNT(*)` arrives as `"3"` and `NotificationLogRepository::countSentSince(): int` failed (dashboard 500). The
  wrapper parses int8 values that fit in 32 bits into numbers, like pdo_sqlite does on 32-bit.
- `PgliteDriver.php`: the stock `pdo_pgsql` DBAL driver builds a `host=…;dbname=…` DSN and uses
  `Pdo\Pgsql::ATTR_DISABLE_PREPARES` (class missing without real pdo_pgsql). The bundle adds this driver
  (classmap `standalone/`) and selects it with `driverClass=NewsAggregatorStandalone\PgliteDriver` in
  `DATABASE_URL`; platform is `PostgreSQLPlatform`, no change in `src/` or `config/`.
- Console commands run in-process (`__spike_console.php`, written into MEMFS only). `COLUMNS`/`LINES` must be set:
  Symfony Console probes the terminal with `stty`, and php-wasm has no `posix_spawnp` (JS TypeError).
- php-cgi-wasm starts a new runtime after every request that exits non-zero (a PHP fatal error), with an empty
  MEMFS. `runtime.mjs` copies the app in again (~0.2 s); file sessions are lost, so the user is logged out.
  A real shell would keep sessions in the database or under the persisted `/persist` mount.
- php-cgi-wasm keeps its cookie jar in `/config/.cookies` and mounts `./persist` in Node (ignored by git).

## Numbers (Node 24, this host)

- Fresh in-memory database: runtime + extensions + 9450 files 0.25–0.45 s; first PGlite connect ~1.1–1.8 s;
  25 migrations 0.2–0.5 s; ready (migrated, seeded, admin, 30 articles) 4.4–5.2 s; RSS 870–970 MB, 1.0–1.1 GB
  after the crawl.
- Existing database on disk (41 MB data dir): first `/login` after 1.9–2.0 s, dashboard (20 cards) at 3.7–3.9 s,
  RSS 760 MB (peak ~1.05 GB). PGlite alone: ready in 0.35–0.6 s, ~360 MB RSS.
- Warm pages 150–270 ms (Playground/SQLite: 50–100 ms); login POST ~1.5 s (password hashing).
- The app's `VectorSearchRepository` SQL over 30 × vector(2048): 7 ms.
- Download: CGI 8.5 wasm 15.5 MB, 8.5 extensions + libraries + ICU data 53 MB, PGlite wasm + data 15 MB.

## Not checked

Browser/Tauri (PGlite on IndexedDB/OPFS in the same worker as PHP), Android memory, feed fetching (no network in
the runtime), Loupe indexing of the 30 SQL-inserted articles, chat with embeddings.

## In the web view (spike, package 8c): `web/worker-pglite.ts`

A second shell worker with the same message protocol as `web/worker.ts`: php-cgi-wasm 8.5 (`PhpCgiWorker`, Asyncify)
with the extensions above and PGlite + pgvector in the same Web Worker. The runtime modules stay unbundled and are
served under `/web/pg/` (they find their files via `import.meta.url`). First start: migrations, seed, demo account,
30 articles (as `run-app.mjs`); later starts boot on the stored database. Cookies (`/config`) and sessions
(`/persist/sessions`) live on php-cgi-wasm's IndexedDB mounts, so a login survives a restart.

```bash
bash build-bundle.sh                         # build/app.zip, served as /build/app-pglite.zip
cd .. && bun run web:build && bun run web:serve
# http://localhost:8791/web/?db=pglite (IndexedDB) or ?db=pglite&storage=opfs (OPFS access handle pool)
STANDALONE_DB=pglite bash scripts/stage-tauri.sh   # Tauri: pglite by default (STANDALONE_STORAGE=opfs to try OPFS)
PGLITE=1 OUT=/tmp/shots tauri/run-xvfb.sh          # first start + login + dashboard, then a second start
bash scripts/stage-tauri.sh                        # back to the SQLite worker
```

Workarounds in the worker: php-cgi-wasm passes only Host and Cookie as `HTTP_*`, so all request headers travel in
one variable that an `auto_prepend_file` puts into `$_SERVER` (htmx needs `HX-Request`); `max_execution_time=0`
(php-cgi stops after 30 s, the migrations take 32 s in WebKitGTK); errors go to stderr (a fatal error restarts the
runtime with an empty MEMFS, the worker unpacks the app again); the session directory is created by PHP, since the
first request reloads `/persist` from IndexedDB; CacheStorage is switched off (php-cgi-wasm caches static files).

Results (2026-12-02):

- Chromium (Playwright): login, dashboard (20 cards), shell reload and browser restart stay logged in, no
  re-migration. IndexedDB: first start 37–39 s (migrate 11–13 s, seed 12 s: PGlite writes the changed files to
  IndexedDB after every statement), later starts 4.3–5.1 s in the worker (PGlite 0.7–1.3 s, unpack 2.5–3.7 s).
  OPFS: first start 11 s (setup 4.4 s), later 4.3 s.
- Tauri (WebKitGTK, Xvfb): works on IndexedDB; OPFS does not (`navigator.storage` is undefined on `app://`).
  First start 114–115 s (migrate 32 s, seed 54 s), second start 7.7 s to the dashboard (worker 5.4 s), session kept.
  WebKitWebProcess RSS, sampled every 5 s: 1.7–2.3 GB right after a boot, settling at 0.95 GB (login page),
  0.94 GB (dashboard), 0.92 GB (second start); SQLite worker 0.60–0.66 GB. Inside the worker: PHP wasm heap
  128 MB, PGlite wasm heap 191 MB, app files 92 MB.
