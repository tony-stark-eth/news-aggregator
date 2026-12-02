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
