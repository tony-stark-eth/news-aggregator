# Package 8: Tauri 2 desktop spike

Goal: find out whether a thin Tauri 2 shell around the existing web UI is worth keeping as the native client
(epic #230, alternative to Perry). Spike = working build plus written answers, not a product.

## Shape

- `desktop/` in this repository: `src-tauri/` (Rust, Tauri 2) and a small local start page (`desktop/ui/`, plain
  HTML + TS built by Bun) that asks for the server URL once, checks `/health`, stores it
  (`tauri-plugin-store`) and then navigates the window to the server. No copy of the app UI: the server renders it.
- Builds in Docker locally (`desktop/Dockerfile`, Rust + WebKitGTK deps), so the host needs no Rust toolchain;
  `make desktop-build` produces the Linux bundle (AppImage/deb).
- CI: `.github/workflows/desktop.yml` with `tauri-apps/tauri-action` for Linux, Windows, macOS on pull requests
  that touch `desktop/`, artifacts only. No code signing, no release upload in the spike.

## PRs

- **8a** Shell + start page + Docker build + CI workflow. Visual check: the start page and the dashboard inside
  the window (Linux build run under Xvfb in the build container, screenshot).
- **8b** Native notifications: the remote page may call the notification plugin only through a capability with
  `remote.urls`; bridge the Mercure "new article/alert" events to `tauri-plugin-notification`, guarded so the
  same page still works in a browser. Visual check: notification shown (Linux, screenshot or log).
- **8c (user priority, 2026-12-02)** Standalone without a server: proof that Symfony boots in php-wasm inside the
  web view with PGlite (Postgres in WASM, pgvector) and renders the dashboard. Open points: PDO driver to PGlite,
  Messenger workers (Web Worker or Rust timer), feed fetches past CORS via Rust (tauri-plugin-http). Fallback if
  no-go: FrankenPHP standalone binary (app embedded) as a Tauri sidecar plus a local database.
- **8d** Findings in epic #230 and `docs/desktop.md`: certificate handling, update path (tauri-plugin-updater
  needs signing keys), bundle sizes per OS, upkeep; recommendation keep/drop vs. Perry.

## Questions the spike must answer

1. Self-signed certificate: the system webviews (WebKitGTK, WebView2, WKWebView) reject the dev stack's
   certificate. Options: trust Caddy's local CA in the OS store (documented step), a real certificate
   (Let's Encrypt via DNS challenge), or plain HTTP on a LAN. Tauri has no supported "ignore certificate" switch.
2. Notifications while the window is closed: needs the app running in the tray; measure what that costs.
3. Upkeep: Rust dependency updates, three OS builds, signing. Compare with the PWA, which already installs.
4. Size: bundle size per OS (expected 3–10 MB, the webview is the system's).

## Out of scope

Mobile (Tauri 2 Android/iOS), offline sync API, code signing, auto-update, app store publishing.

## Findings so far

- 8a (#301): builds on all three platforms in about 5 minutes per runner. Artifacts: Windows 2 MB, macOS 3 MB,
  Linux 212 MB (AppImage 93 MB bundles WebKitGTK, plus .deb 1.5 MB and .rpm); the Linux binary is 3.5 MB.
- Certificates: WebKitGTK uses the system CA store; trusting Caddy's root CA (`update-ca-certificates`) was the
  only step needed. No supported switch to ignore certificate errors.
- macOS needs an Edit menu with the standard items, else Cmd+C/V do not reach the web view.

## 8c research (2026-12-02): go for a proof of concept

- Runtime: WordPress Playground `@php-wasm/web-8-5` (PHP 8.5, ~21 MB wasm; mbstring, ctype, iconv, openssl, curl,
  pdo_sqlite, dom, xml, zip; intl loadable; no sodium, no pdo_pgsql). A Symfony app already runs in Playground.
  seanmorris `php-wasm` (8.0–8.5) is the only one with a PGlite bridge (`pdo-pglite`, DSN `pgsql:idb://name`).
- PGlite 0.6.x (PostgreSQL 19, pgvector as `@electric-sql/pglite-pgvector`, single connection). Doctrine needs a
  custom DSN for pdo-pglite. Fallback: Doctrine on pdo_sqlite, vector search in PHP.
- HTTP: php-wasm turns network calls into `fetch()`, so CORS applies; plan a Rust custom-scheme proxy (reqwest)
  as Playground's `corsProxy`, or tauri-plugin-http on the main thread relayed to the worker.
- Background: no Messenger consumers or Mercure; sync transport plus JS timers that call PHP. COOP/COEP via
  Tauri `app.security.headers` (verify on Android). JSPI only in newer Chromium; use the Asyncify build.
- Risks: Service Worker routing on Tauri custom schemes, pdo-pglite maturity, Android memory.
- Steps: (1) Playground php-wasm + prebuilt Symfony bundle (vendor, warmed cache) in the virtual FS, pdo_sqlite,
  sync Messenger, render one page via `php.request()` without a Service Worker; (2) PGlite via seanmorris
  php-wasm + pdo-pglite as a separate check; (3) Rust CORS proxy; (4) Android build.

## 8c step 1 result (2026-12-02): Symfony runs in php-wasm

`desktop/standalone/` (spike, not wired into the Tauri app yet). `scripts/build-bundle.sh` builds a prod bundle on
SQLite; `scripts/node-poc.mjs` drives it in Node; `web/` runs it in a Web Worker in the browser.

- Works with no change in `src/`, `config/` or `templates/`: kernel boot, login with CSRF, dashboard, search,
  17/17 parameterless pages; Doctrine, the Messenger doctrine transport, DBAL cache pools, seeding and feed
  fetching on SQLite.
- Numbers (Node): runtime load 0.1 s, unzip 0.8–1 s, first request ~0.4 s, warm 50–100 ms, RSS 640–710 MB.
  Bundle 133 MB unpacked / 37 MB zip; wasm 20 MB web (7.9 MB gzip), intl +5.5 MB plus 30 MB ICU data.
  Browser: first page 1.4–1.8 s, navigation ~0.6 s.
- Needed in the bundle only: `chat_messages` created by hand (Postgres-only migration; vector search still
  needs pgvector); build PHP without APCu and sodium (Loupe stored an APCu cache in its index; the password
  hasher would pick sodium); `--ignore-platform-req=ext-sodium` for lcobucci/jwt, so Mercure publishing is off
  (null publisher); intl loaded (search needs `IntlRuleBasedBreakIterator`); unused ngram sets and tests
  dropped (274 → 133 MB).
- In-page requests: `web/main.ts` intercepts link clicks, form submits and history navigation and swaps in the
  HTML from `php.request()`. Gaps: fonts referenced by the blob stylesheets, and the page's own JS (importmap,
  htmx) does not run. Next: a Service Worker or a fetch/XHR bridge.
- Next steps: (2) PGlite via seanmorris php-wasm + pdo-pglite (Doctrine PostgreSQL platform, migrations,
  pgvector; Loupe keeps SQLite); (3) request bridge so htmx works (done, below), then inside Tauri; (4) Android build and a
  memory measurement on a real device early (~700 MB RSS in Node is the main risk).

## 8c step 3 result (2026-12-02): request bridge

- Shape: the shell page `/web/` boots PHP in its Web Worker, registers `web/sw.ts` at `/sw.js` (scope `/`) and
  shows the app in a full-size iframe. The service worker answers every same-origin request of the iframe
  (pages, htmx, importmap modules, stylesheets, fonts, POSTs) by asking the shell over a `MessageChannel`; the
  shell relays to the worker. The shell never navigates, so PHP and its in-memory SQLite survive full page loads.
  `/.well-known/mercure` gets 204 (no hub; EventSource stops). The app's own `register('/sw.js')` re-registers
  the bridge (same URL, classic script), so `public/sw.js` never runs in standalone mode.
- Checked in Chromium: login, dashboard with all IBM Plex fonts and icons, the htmx status chips, the
  All/Unread/Bookmarked filters, bookmark toggle (htmx POST with CSRF), mark-as-read POSTs, full navigation to
  `/sources`; no console errors. Boot to the login page 2.4 s (runtime, unzip, first request), assets 1–2 ms,
  pages 90–150 ms. The reader was not checked: the bundled articles have no full text.
- Open for Tauri: WebKitGTK and WKWebView may not run service workers on the `tauri://` scheme. Fallback with the
  same shell: a Rust custom-scheme handler (`register_asynchronous_uri_scheme_protocol`) that emits each request
  to the shell and answers with what the shell returns (the shell's relay stays the same). Android's WebView
  (`http(s)://tauri.localhost`) supports service workers.

## 8c step 4 result (2026-12-02): the standalone app in Tauri (Linux)

- `desktop/standalone/tauri/`: its own Tauri app ("News Aggregator Standalone", `org.newsaggregator.standalone`),
  separate from the thin shell in `desktop/src-tauri`. `scripts/stage-tauri.sh` assembles `tauri/dist` (shell,
  php-wasm 8.5 asyncify + JSPI, `app.zip`; 125 MB), which is embedded in the binary (68 MB, brotli).
- Bridge without a service worker: everything is served on the `app` scheme (`app://localhost`, on Windows and
  Android `http://app.localhost`). The handler (`src-tauri/src/lib.rs`) serves `/web/`, `/node_modules/` and
  `/build/` from the embedded assets and relays every other request to the shell as a `php-request` event; the
  shell answers with `invoke('php_respond', body, { headers: { 'x-php-meta': … } })` (raw body, metadata as base64
  JSON). The capability `shell` grants only `core:event:default` and `allow-php-respond` to `app://localhost`.
- Web views do not follow redirects from a custom-scheme handler: the shell turns a redirect into a page that
  moves on (`location.replace`) for page loads and follows it itself for htmx/fetch. Symfony builds redirect
  URLs from the worker's origin (`http://localhost/…`), so localhost targets are reduced to their path.
  `/sw.js` answers 404, so the app's own service worker never registers.
- Checked under Xvfb (`tauri/run-xvfb.sh`, WebKitGTK 4.1 in Debian bookworm): login, dashboard with the htmx
  status chips and the fonts, the keyboard shortcut `g o` to the sources page (importmap modules run).
- Memory: WebKitWebProcess 1.15–1.26 GB RSS, UI process 256 MB (embedded assets). Too much for many phones; ideas
  before the Android build: ship only the build the web view uses (WebKit has no JSPI: −26 MB), keep `app.zip`
  out of the JS heap (stream it into the VFS), drop ICU data if search works without it, smaller bundle (no dev
  `vendor` parts, no Loupe ngram sets that are not used).
- Plain `cargo build --release --features tauri/custom-protocol` in Docker: the Tauri CLI failed because the
  host's inotify instances were used up. Not in CI yet (the app bundle needs `scripts/build-bundle.sh`, which
  builds the whole app).
- Security note for later: the iframe has the same origin as the shell, so app pages could call
  `php_respond`; a separate origin for the shell would close that.

## 8c step 5 result (2026-12-02): less memory, Android APK

- Memory, all platforms: the worker streams `app.zip` into MEMFS (fflate `Unzip`, files written between pushes,
  since fflate's callbacks nest too deep for the stack when files are written inside them), so neither the zip
  nor all inflated files sit in the JS heap. `scripts/stage-tauri.sh` takes the php-wasm builds to ship: Linux
  gets only Asyncify (WebKit has no JSPI), Android both. WebKitWebProcess under Xvfb: 1.15–1.26 GB → 0.60–0.66 GB.
  Inside the worker: wasm heap 64–133 MB, app files 102 MB, opcache file cache 8–16 MB (`standalone.timings()`).
  Boot is slower (unpack 2.5 s instead of 1.8 s in Chromium).
- Android: `tauri/android.Dockerfile` (JDK 17, SDK platforms 36 + 37, NDK 29, Tauri CLI from npm) runs
  `tauri android init` and `tauri android build --apk`, signs the APK with a throwaway key; 70 MB for x86_64.
  `tauri/android-emulator.sh` boots a headless emulator (Android 16 image, KVM), installs, logs in and screenshots.
  Login page after ~60 s in the emulator (incl. app start), login and dashboard work, mobile layout with tab bar.
  PSS: WebView renderer 383–404 MB, app process 92–188 MB, so about 0.5 GB in all.
- Android hands custom-scheme handlers no request body (wry builds every request with an empty body) and blocks
  service workers on custom-scheme hosts. The shell therefore patches the app page after each load: XHR and
  fetch put their body in a stash in the shell and send its id as `x-standalone-body`; a form post becomes a page
  load with `__standalone_body=<id>`, which the relay turns back into the POST. The same path runs on Linux.
- Tauri's IPC on Android goes through `postMessage` as JSON, so `php_respond` also takes the body as a JSON array.
- The Tauri CLI refuses a `node_modules` folder in `frontendDist`: the runtime is staged under `php-wasm/` and the
  handler maps `/node_modules/@php-wasm/web-8-5/` to it. It also always watches its config; root on this host
  has no inotify instances left, so the build runs as a user of its own (the counter is per user ID).
- Safe-area insets: Android 15+ draws every app edge to edge, and WebView 133 (emulator image) reports no
  `env(safe-area-inset-*)`, so the page sat under the status bar. `tauri/android/MainActivity.kt` replaces the
  generated activity: it keeps edge to edge and pads the content view by the system bars, the display cutout and
  the keyboard; the padding shows the top bar's colour (base-200 of the system theme). Top bar and tab bar now
  sit clear of the status bar and the gesture bar (`standalone-android-*.png`).
- Open: a real device; aarch64 APK size; ICU data (30 MB) is still loaded; the inset colour follows the system
  theme, not a theme chosen in the app.

## 8c step 2 result (2026-12-02): the app runs on PGlite (Node)

- `desktop/standalone/pglite/` (README there): seanmorris `php-wasm`/`php-cgi-wasm` 0.2.0 (PHP 8.5.2) have
  `pdo_pglite` compiled in as PDO driver `pgsql`; extensions are `php-wasm-*` 0.2.0 packages (libxml first, else
  dom/xml fail). `@electric-sql/pglite` 0.6.1 + `pglite-pgvector` 0.1.1 (vector 0.8.7).
- Works in Node with no change in `src/`, `config/` or `templates/`: PDO incl. `CREATE EXTENSION vector` and
  `<=>`, Doctrine DBAL on `PostgreSQLPlatform` (custom `PgliteDriver`, since the stock driver needs `Pdo\Pgsql`),
  all 25 migrations, seed + admin, login, dashboard (20 cards), 17 more pages; the app's vector search over
  30 x vector(2048) takes 7 ms.
- Workarounds: php-wasm is wasm32 and pdo_pglite returns int8 as strings (`COUNT(*)` broke an `int` return
  type), so the JS wrapper parses int8 that fits 32 bits; pdo_pglite opens PGlite without options, so a wrapper
  shares one instance and loads pgvector; console commands need `COLUMNS`/`LINES` (no `posix_spawnp`);
  php-cgi-wasm starts a fresh runtime with empty MEMFS after a PHP fatal error (files copied back in ~0.2 s,
  file sessions lost).
- Numbers (Node): boot on an existing database to `/login` 1.9–2.5 s, dashboard after login at ~4 s; RSS
  760 MB–1.05 GB (PGlite alone ~360 MB; Playground + SQLite 640–710 MB); warm pages 150–270 ms (SQLite
  50–100 ms); downloads: CGI wasm 15.5 MB, extensions + ICU 53 MB, PGlite 15 MB.
- Assessment: PGlite brings the production database (pgvector for the chat, no SQLite dialect) and persists to
  IndexedDB/OPFS, at ~+350 MB and 2–3x slower pages. The shell stays on Playground + SQLite until PGlite is
  measured in the web worker and on Android; memory there decides.
- Next: PGlite in the browser worker (IndexedDB/OPFS, same worker as PHP) with a memory measurement; Rust CORS
  proxy for feed fetches; persistence of the database across app starts (PGlite on OPFS, or the SQLite file).

## 8c step 6 result (2026-12-02): PGlite in the web view, data survives a restart

- `web/worker-pglite.ts` speaks the shell's worker protocol and runs php-cgi-wasm + PGlite (pgvector) in one Web
  Worker; `?db=pglite` or a build with `STANDALONE_DB=pglite` picks it (default stays SQLite). First start runs
  migrations, seed and admin; later starts boot on the stored database. Login, dashboard, shell reload and a
  full restart keep the session and the articles (`standalone-pglite-*.png`).
- Storage: IndexedDB (`idb://`) works in Chromium and Tauri/WebKitGTK; OPFS works in Chromium only
  (`navigator.storage.getDirectory` is undefined on the `app://` scheme).
- Start times: Chromium IndexedDB 37–39 s first, 4.3–5.1 s later; Chromium OPFS 11 s first, 4.3 s later; Tauri
  IndexedDB 114–115 s first (migrations 32 s, seed 54 s: PGlite writes to IndexedDB after every statement),
  7.7 s later to the dashboard.
- Memory, Tauri (WebKitWebProcess): peaks 1.7–2.3 GB right after boot, settles at ~0.95 GB (SQLite 0.60–0.66
  GB); in the worker PHP 128 MB, PGlite 191 MB, app files 92 MB.
- Workarounds: php-cgi-wasm passes only Host and Cookie to PHP, so the worker sends all headers in one variable
  and a prepend script restores them (htmx needs `HX-Request`); `max_execution_time` off (migrations hit 30 s in
  WebKit); the session folder is created from PHP; php-cgi-wasm's static file cache is off.
- Risks: a first start that stops halfway leaves a migrated but unseeded database that the next start skips;
  the 2 GB peak is too much for most phones. To try: PGlite `relaxedDurability`, a prebuilt database dump
  instead of migrating on the device, freeing the boot peak.
- Assessment: PGlite works and persists, but costs ~0.3 GB settled and up to 2 GB at boot. SQLite stays the
  default; the SQLite file needs persistence of its own (next). PGlite returns once the boot peak is cut.

## 8c step 7 result (2026-12-02): the SQLite app keeps its data across starts

- `web/persist.ts` keeps the mutable files of the default (SQLite) worker in IndexedDB: `var/data.db`, the Loupe
  index `var/loupe/`, the PHP sessions (`session.save_path` = `var/sessions`) and the cookies of the worker's cookie
  store. MEMFS stays the working copy; after each request the worker stores the files whose mtime or size changed
  (after the answer, one save after another), and on boot writes the stored set over the unpacked bundle.
- The stored state belongs to the bundle it started from (SHA-256 of the bundled `data.db`): a new bundle starts
  fresh, as there are no migrations between bundles yet (`state` in the timings: `fresh`, `restored`, `discarded`).
- The shell now starts on `/`, so a kept session opens the dashboard and no session moves on to `/login`.
- Tauri (WebKitGTK, `tauri/run-xvfb.sh`): first start stores 11 MB once (`fresh`); the second start restores 11
  files in 42 ms, boots in 3.6 s and opens the dashboard signed in (`standalone-tauri-restart.png`). WebKit
  process 0.63–0.66 GB, as before. Chromium: Mark all read, reload, all 20 articles still read; restore 20 ms.
- Open: the browser shell's service worker never sees `Origin` or `Sec-Fetch-Site`, so htmx posts that rely on
  Symfony's stateless CSRF check (Mark all read) get 403 in the browser shell (`phpFetch` with `Origin` gets 200).
  Not fixed here; check the same posts in Tauri and on Android.
- Risks: the whole changed file is written each time (the 2 MB database after every write; fine now, slow with a
  large database: page-level saves or OPFS where it exists would fix that); a write in the last moment before the
  app is closed can be lost.

## 8c step 8 result (2026-12-02): feeds are fetched without a server

- PHP's sockets become `fetch()` calls (php-wasm `tcpOverFetch`): TLS ends in the worker with a certificate of a CA
  generated per boot, which PHP trusts (`openssl.cafile`, `curl.cainfo`). A fetch the web view refuses for CORS
  goes to `/__proxy/<url>`: the Tauri scheme handler sends it with reqwest (`src-tauri/src/lib.rs`, no redirects
  followed, body decoded, `X-Playground-Cors-Proxy` marker); `scripts/serve.ts` does the same for the browser shell.
  Feeds that allow CORS go out directly.
- Messenger without a worker process: the worker consumes `scheduler_fetch` and `async` in PHP
  (`__standalone_consume.php`, written per boot, answers only with the boot's key), one message per run, every
  30 s and after each POST. The fetch schedule queues the due sources, so the app fetches on its own.
- php-wasm gives a second request a 500 while its one PHP instance is busy; the worker now queues all PHP
  requests (`exclusive()`), so pages wait for a running fetch instead of failing (white pages before).
- Tauri (`tauri/run-xvfb.sh`): 30 s after boot the schedule ran, Hacker News, PHPReads, Nature and Ars Technica
  went through the proxy (~4 s each) and the dashboard showed articles from 15 minutes ago
  (`standalone-tauri-fetch.png`). WebKit process 1.1 GB right after the fetches (0.66 GB before).
- Chromium: Fetch of Tagesschau queued, consumed in 7.3 s, two new articles.
- Open: enrichment (`async_enrich`), full text and the maintenance schedule are not consumed yet; Mercure
  publishes fail on every new article (no hub, logged as warnings); a page waits up to one feed fetch (~4 s);
  reqwest adds ~590 lines to `Cargo.lock` (default features); proxy on Android untested.

## 8c step 9 result (2026-12-02): Android fetches feeds and keeps its data

- reqwest verifies TLS with `rustls-platform-verifier`, which needs a JNI handle and its Kotlin classes on Android.
  The Android build trusts the Mozilla roots instead (`tls_certs_only` with `webpki-root-certs`, already in the
  lock file through the verifier); the desktop keeps the platform verifier.
- Rust logs go to logcat on Android (tag `standalone`: `[relay]`, `[proxy]`, `[proxied] status in ms`), since an
  app there has no environment for `STANDALONE_LOG` and stderr goes nowhere.
- Emulator (Android 16, WebView 133, x86_64; `tauri/android-emulator.sh`): the fetch schedule ran while the login
  page was open, 12 feeds went through the proxy in 74–714 ms each (9 × 200, two 301 redirects, one
  404 of Yahoo Finance), the dashboard showed 757 articles with "last fetch 1m ago"
  (`standalone-android-fetch.png`). PSS: renderer 559 MB, app 94 MB after fetching (521/90 MB at the login page).
- Force stop and start again: the worker restored 11 files from IndexedDB in 104 ms (`state: restored`, boot
  3.9 s), the app opened the dashboard signed in and went on fetching (893 articles, `standalone-android-restart.png`).
- Open: the bundle queues one `async_enrich` and one `async_background` message per article (573 each in the
  bundled database) that nothing consumes; without an API key the AI chain would try every model per article,
  so the next step routes or skips them in the standalone app instead of consuming them as they are. Mercure
  publishes still fail per article. Real device and the aarch64 APK are untested.

## 8c step 10 result (2026-12-02): no dead queues, no Mercure warnings

- Without an API key (`AiAvailabilityInterface`, `ApiKeyAiAvailability`) and without full text, `FetchSourceHandler`
  marks a new article complete right away instead of queueing `EnrichArticleMessage`: phase 2 would only repeat
  the rule-based enrichment after the AI chain failed for every model. `ArticleEmbeddingListener` and
  `app:embed-articles` queue no embedding jobs without a key. This holds for servers without a key as well.
- `OptionalHub` decorates the Mercure hub: an empty `MERCURE_URL` drops updates. The bundle sets it empty, so new
  articles, chat tokens and alerts no longer fail one request each.
- The rebuilt bundle has no `enrich` or `background` messages (573 each before) and all 562 articles complete;
  three fetches on a copy of it added 147 articles, all complete, without a Mercure warning.
- The app's consumer also takes `async_enrich` and `async_background`, so jobs queued by other paths do not pile up.
- Open: the maintenance schedule (retention cleanup, digests) is not consumed in the app; a daily full reindex
  would be heavy in WebAssembly, so it needs its own standalone schedule or a size check first.


## 8c step 11 result (2026-12-02): maintenance in the app

- The app's consumer takes `scheduler_maintenance` last, after the fetch schedule and the queues, so cleanup and
  digests run only when nothing else waits.
- `SEARCH_REINDEX_DAILY` (default `true`) drops the daily full reindex; the bundle sets it `false`. The index
  listener indexes each persisted or updated article and `app:cleanup` removes expired ones from the index, so the
  reindex was only a safety net, and a full one would block the WebAssembly worker for minutes.
- Without an API key the schedule has no embedding backfill, and `DigestSummaryService` builds the rule-based digest
  without trying the model chain (one failing request per model before). Servers without a key gain the same.
- On a copy of the rebuilt bundle: `app:cleanup` ran on SQLite, `app:process-digests` queued both seeded digests and
  the consumer generated them in under a second, rule-based; consuming `scheduler_maintenance` ran without an error.
- Open: the daily tasks count from the first start (stateful schedule in `cache_items`), so a first cleanup happens a
  day after installation; the app has no notifier transport, so a digest is only visible in the digest log.

## 8c step 12 result (2026-12-03): trimmed ICU data

- php-wasm loads its ICU data (30 MB, `icudt74l.dat`) into memory at every start. The app asks ICU only for word
  breaks and the Latin-ASCII transliterator (Loupe) and for normalization; nothing formats dates, numbers or
  currencies, collates or converts charsets through ICU.
- `scripts/trim-icu.sh` removes collation, currency, unit, zone, language and region names, number spell-out rules,
  charset converters and the locales other than root, en, de and fr with `icupkg` (Debian bookworm in Docker):
  3,834 of 4,083 items, 30 → 6.2 MB. Break rules with their dictionaries and the transliterators stay; dropping the
  brkitr locale files changed Japanese word breaks, so they stay too.
- `scripts/icu-check.mjs` runs the tokenizer (en, de, fr, ja), the transliterator, the normalizer and a Loupe index
  with eight queries in php-wasm with both data sets: identical results.
- `scripts/build-web.ts` swaps the trimmed file in when it exists; `scripts/stage-tauri.sh` builds it when missing.
- Tauri under Xvfb, full vs trimmed: UI process 251–259 → 204–211 MB (embedded assets), WebKitWebProcess 654 → 632
  MB at the login page, 799 → 749 MB after dashboard, sources and a search, 683 → 654 MB on the second start; boot
  unchanged (4.3–4.7 s). The search page answers as before (`standalone-tauri-search.png`).

## 8c step 13 (2026-12-03): CI for the standalone app

- `.github/workflows/standalone.yml` runs on pull requests that touch `src/`, `config/`, `templates/`, `assets/`,
  Composer files, the `Dockerfile`, `.env` or `desktop/standalone/`: it builds the dev image (shared GHA cache), the
  front-end assets and the bundle (`SEED_FETCH=0`, no feed fetches from the runner), then runs
  `scripts/node-poc.mjs --memfs --intl --crawl` (login, dashboard, search and 17 more pages in php-wasm under Node),
  `scripts/trim-icu.sh` + `scripts/icu-check.mjs` and `scripts/build-web.ts`.
- `node-poc.mjs` now exits with 1 on a server error, a failed login or a failed crawled page.
- Not in CI: the Tauri binaries of the standalone shell and the APK (Rust builds of 10+ minutes, an emulator needs
  KVM); `tauri/run-xvfb.sh` and `tauri/android-emulator.sh` stay manual checks.

## 8c step 14 (2026-12-03): the aarch64 APK

- `docker build -f android.Dockerfile --target apk --build-arg TARGETS=aarch64 …` builds an arm64-only APK: 66.3 MB.
  Almost all of it is `lib/arm64-v8a/libnews_aggregator_standalone_lib.so` (64.6 MB), stored uncompressed (the
  Android Gradle plugin's default, so the library can be mapped); Tauri embeds `tauri/dist` in it with Brotli.
- Of the embedded assets, `app.zip` was 38.6 MB, and 17 MB of it the language detector's data: Loupe runs it in
  bytes mode, which reads only `ngrams/blob/large.*`, but the bundle also carried `ngrams/large.php`, the same set
  for array mode (29 MB unpacked). `scripts/build-bundle.sh` drops it now: `app.zip` 38.6 → 30.8 MB, the APK
  66.3 → 58.4 MB, and every platform keeps 29 MB less in the virtual file system (worker `appMB` 102 → 73).
  The smoke test (`node-poc.mjs --crawl`, search included) and `icu-check.mjs` (a Loupe index with three languages,
  so the detector runs) pass unchanged.
- The rest: both php-wasm builds (Asyncify for WebViews without JSPI, JSPI) ~19 MB compressed, ICU data 3.4 MB.
  Dropping Asyncify would save ~10 MB but needs WebView 137+; the emulator image still has 133.
- The x86_64 emulator image runs arm64-only apps through its ARM translation (`ro.product.cpu.abilist`
  `x86_64,arm64-v8a`), so `APK=../build/android-arm64/news-aggregator-standalone.apk tauri/android-emulator.sh`
  runs the aarch64 build: login, 14 feeds through the proxy (200), 749 articles, and after a force stop the
  dashboard opens signed in (state restored, boot 2.8 s; `standalone-android-arm64-*.png`). Memory under
  translation (renderer 725–772 MB, app 264–277 MB PSS) says nothing about a real device.
- Open: a real arm64 device (install with `adb install`, needs the user); the inset colour follows the system theme.

## 8c step 15 (2026-12-03): CSRF in the browser shell

- The browser shell's service worker never sees `Origin` or `Sec-Fetch-Site` (the browser adds them after the
  worker), so Symfony's stateless CSRF check refused htmx posts there (Mark all read: 403, step 7).
- `web/sw.ts` now rebuilds both for unsafe methods from what it can prove about the initiator: the client of a
  fetch or XHR (`event.clientId`), else the referrer of a navigation (a form post). A cross-site initiator gets
  its own origin and `cross-site`, an unknown one gets neither, so the check still fails for them.
- Chromium, browser shell: Mark all read answers 200 and the feed shows 0 unread
  (`standalone-browser-mark-all-read.png`). The Tauri app (Linux, Android) never had the gap: its scheme handler
  gets the web view's own headers.

## 8d (2026-12-03): findings and recommendation

- Written up in `docs/desktop.md` and posted to epic #230: keep Tauri, drop the Perry path.
- Sizes now: standalone Linux binary 46 MB (68 MB in step 4; trimmed ICU, smaller bundle, Asyncify only), arm64 APK
  58 MB; thin shell 2–3.5 MB.
- A separate origin for the standalone shell is left out on purpose (`docs/desktop.md`, security notes): an injected
  script in an app page already reaches all data through the app's own requests, the shell holds no other
  capability, and a cross-origin iframe would break Android's request-body stash.
- Open for a product: real arm64 device, an API key setting in the standalone app, release signing and the updater,
  tray/foreground service for notifications while closed. Dependabot now covers Cargo and Bun (both Tauri apps,
  the php-wasm runtime).
