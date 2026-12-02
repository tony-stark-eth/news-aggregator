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
- **8c** Findings in epic #230 and `docs/desktop.md`: certificate handling, update path (tauri-plugin-updater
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
