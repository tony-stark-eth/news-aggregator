# Package 12: downloads of the standalone app

Chosen on 2026-12-03 by the user: the standalone app (the whole aggregator as PHP in WebAssembly with SQLite inside
Tauri 2, `desktop/standalone/`) is the way to use News Aggregator without setting up a server, so it needs real
downloads, signing and updates. User decision the same day: **no money for now**. Only the free parts: an Android
release key, a Tauri updater key, releases on GitHub. Windows and macOS stay unsigned (SmartScreen and Gatekeeper
warn; the README explains how to open the app anyway).

So far only the Linux binary (Docker, `tauri/Dockerfile`) and the arm64 APK (`tauri/android.Dockerfile`, debug key,
pre-release `apk-preview-2026-12-03`) were built, by hand.

## Step 1: CI builds for Linux, Windows and macOS (done, #343)

- `.github/workflows/standalone.yml` (or a new workflow): the bundle job uploads `tauri/dist` (shell, php-wasm,
  app bundle; built once on Linux, it is the same on every platform) as an artifact; a matrix job on
  `ubuntu-22.04`, `windows-latest` and `macos-latest` downloads it and builds the Tauri app (`.deb`/`.AppImage`,
  `.msi`/NSIS `.exe`, `.dmg`), uploaded as artifacts on PRs that touch `desktop/standalone/`.
- php-wasm builds: Asyncify for WebKitGTK and WKWebView, JSPI where WebView2 (Chromium) supports it.
- Acceptance: all three bundles build in CI; the Linux one passes the Xvfb check (`tauri/run-xvfb.sh` flow); the
  Windows and macOS ones at least start (smoke run with a timeout).

## Step 2: releases with free signing (done, #344)

Done so far: the four secrets exist (generated 2026-12-03; the maintainer keeps the keystore, its password and the
updater key outside the repository). `standalone.yml` runs on `app-v*` tags and on `workflow_dispatch` with
`sign=true` (signs everything, publishes nothing); `scripts/set-app-version.mjs` sets the version from the tag,
`src-tauri/tauri.release.conf.json` turns on the updater files, job `android` signs the aligned APK from
`tauri/android.Dockerfile` with `apksigner`, job `release` runs `scripts/release-files.mjs` (assets without spaces,
`latest.json`, notes). Updater public key for step 3:
`dW50cnVzdGVkIGNvbW1lbnQ6IG1pbmlzaWduIHB1YmxpYyBrZXk6IDJFOEFDRUVERTlGODZBM0UKUldRK2F2anA3YzZLTHIrSVAyWk82TW5XS1ZWSyt3dnVKeG1LYzhRZWhSMm04bkx5NzhxdW13WmIK`.
Release APK certificate SHA-256: `95:D4:A6:61:F4:69:99:EB:57:DB:56:F8:BF:15:68:C0:B1:DD:EA:45:2F:44:F3:05:7C:3C:D8:E8:B3:40:24:F1`.

- Keys, generated locally and stored only as GitHub secrets (never printed): `TAURI_SIGNING_PRIVATE_KEY` (+
  password) for the updater, `ANDROID_KEYSTORE` (base64) + passwords for the APK. The user keeps a backup of the
  Android keystore: a lost key means no update over an installed app.
- A tag `app-v<semver>` (not `v*`, which is the server image) builds the desktop bundles with updater signatures
  and the release-signed APK (version code from the tag) and publishes a GitHub pre-release with all files.
- `latest.json` for the updater goes to a fixed release `app-updates` (`gh release upload --clobber`), because
  `releases/latest` points at the server release.

## Step 3: updater in the desktop app (done, #345)

Checked 2026-12-03: the 0.2.0 AppImage under Xvfb showed the dialog for 0.2.1 (`docs/screenshots/standalone-update-dialog.png`),
installed it (the file's SHA-256 equals the release asset's), restarted and then reported "up to date".

- `tauri-plugin-updater` (+ dialog/process): on start, check
  `https://github.com/tony-stark-eth/news-aggregator/releases/download/app-updates/latest.json`, ask, install,
  restart. The public key in `tauri.conf.json`.
- Android has no Tauri updater: README instructions for Obtainium (reads the GitHub releases).
- Acceptance: an older build updates itself to a newer test release.

## Step 4: README and the first release (done, #346; releases `app-v0.2.0` and `app-v0.2.1`)

Open for the user: install the release APK on the phone (uninstall the debug-signed preview first) and, if wanted,
add the repository to Obtainium. Paid signing for Windows and macOS stays the user's decision.

- README "No server needed": download links per platform, how to open an unsigned app on Windows and macOS,
  Obtainium for Android; `docs/desktop.md` updated.
- First release `app-v0.2.0`.
