# Desktop and mobile clients (package 8 findings)

Package 8 checked Tauri 2 as the native client for epic #230, in place of a Perry rewrite. Details and measurements
per step are in `docs/todo/package-8-tauri.md`; this page is the summary.

## Two shapes

| | Thin shell (`desktop/`) | Standalone app (`desktop/standalone/`) |
|---|---|---|
| What runs where | the home server renders the UI; the shell loads it | the whole app as PHP 8.5 in WebAssembly with SQLite, in the web view; no server |
| Platforms built | Linux, Windows, macOS (CI, `.github/workflows/desktop.yml`) | Linux (Docker), Android (Docker, APK) |
| Size | Windows 2 MB, macOS 3 MB, Linux binary 3.5 MB (.deb 1.5 MB, AppImage 93 MB with WebKitGTK) | Linux binary 46 MB (68 MB before trimming ICU and the bundle), arm64 APK 58 MB |
| Memory | the system web view showing the server's pages | Linux WebKit process 0.63–0.75 GB; Android (x86_64 emulator) renderer 0.4–0.56 GB + app 0.1–0.2 GB PSS |
| AI | the server's (OpenRouter) | rule-based enrichment only (no API key in the bundle) |
| Live updates | Mercure from the server, native alert notifications (`tauri-plugin-notification`) | none needed: the app fetches feeds itself every 30 s (worker), Mercure is off |

The application code is the same in both: the standalone app needed no change in `src/` beyond optional services
(`AiAvailabilityInterface`, `OptionalHub`, `SEARCH_REINDEX_DAILY`) that servers without an API key profit from too.

## Answers to the spike's questions

1. **Certificates.** Thin shell: WebKitGTK, WebView2 and WKWebView use the system store; trusting Caddy's root CA
   in the OS was the only step needed, and there is no supported switch to ignore certificate errors. The
   standalone app has no server certificate to trust; its feed requests leave through reqwest (platform verifier on
   the desktop, Mozilla roots on Android, where the verifier needs JNI).
2. **Notifications while the window is closed.** Not built: both shapes notify only while they run. A tray icon
   (desktop) or a foreground service (Android) would be the next step; the standalone app would also have to keep
   its PHP worker alive for that, which costs the memory above.
3. **Upkeep.**
   - CI builds the thin shell on three OSes (about 5 minutes each).
   - `.github/workflows/standalone.yml` builds the standalone bundle on every app change and runs login, dashboard,
     search and 17 more pages in php-wasm, so a change to the app that breaks it fails the pull request.
   - The Tauri binaries of the standalone app and the APK are manual checks (`tauri/run-xvfb.sh`,
     `tauri/android-emulator.sh`): Rust builds of 10+ minutes, and the emulator needs KVM.
   - Dependabot watches the Cargo crates of both Tauri apps and the Bun packages, the php-wasm runtime included
     (monthly, grouped; the runtime lacks apcu, sodium and pdo_pgsql).
4. **Update path (done, package 12).** A tag `app-v<x.y.z>` publishes a pre-release with the desktop bundles and a
   release-signed arm64 APK (`.github/workflows/standalone.yml`); the desktop app checks `latest.json` on the release
   `app-updates` on start (`tauri-plugin-updater`, signed with the updater key) and asks before installing. Android
   updates by side-loading or Obtainium. Windows and macOS builds are not signed for the operating system (no paid
   certificates yet): SmartScreen and Gatekeeper warn once. Plan: `docs/todo/package-12-standalone-releases.md`.

## Security notes

- The thin shell grants the server's pages only `notification:default` (remote capability) and opens other sites
  in the system browser.
- The standalone shell grants its own page `core:event:default` and `php_respond`. The app runs in an iframe of
  the same origin, so a script injected into an app page could reach both. A separate origin was weighed and
  left out for now: such a script can already read and change everything through the app's own requests (the data
  lives in the same PHP worker), the shell holds no other capability, and a cross-origin iframe would break the
  request-body stash Android needs (the shell patches the app page's XHR, fetch and forms). Revisit it if the
  shell ever gains file system, shell or updater capabilities.
- Article HTML is sanitized on the way in, and pages are rendered by Twig with auto-escaping, as on the server.

## Recommendation

Keep Tauri and drop the Perry path. Tauri reuses the Twig UI unchanged, while Perry needs a JSON API and two
native UIs written anew. On top of that, the Tauri app runs the whole application without a server, including
on Android. Next steps for a product, in order:

1. Install the arm64 APK on a real phone and measure memory and battery.
2. Add a settings field for an API key in the standalone app.
3. Set up release signing and the updater.
4. Add a tray icon if notifications without an open window matter.
