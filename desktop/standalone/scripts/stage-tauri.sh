#!/usr/bin/env bash
# Fills tauri/dist, the files embedded in the standalone app: the shell, the php-wasm runtime and the app bundle.
# Arguments: the php-wasm builds to ship (default asyncify). The loader picks JSPI when the web view supports it
# (Chromium, so Android's WebView) and Asyncify otherwise (WebKitGTK, WKWebView); ship only what the target runs.
set -euo pipefail
cd "$(dirname "$0")/.."
BUILDS=("${@:-asyncify}")
[ -f build/app.zip ] || { echo "build/app.zip missing: run 'bun run bundle' first" >&2; exit 1; }
bun scripts/build-web.ts >/dev/null
DIST=tauri/dist
if [ -d "$DIST" ]; then gio trash "$DIST"; fi
# The Tauri CLI refuses a node_modules folder in frontendDist; the handler maps /node_modules/@php-wasm/web-8-5/ here
mkdir -p "$DIST/web" "$DIST/build" "$DIST/php-wasm"
cp web/index.html "$DIST/web/"
cp -r web/dist "$DIST/web/"
cp build/app.zip "$DIST/build/"
for build in "${BUILDS[@]}"; do
  cp -r "node_modules/@php-wasm/web-8-5/$build" "$DIST/php-wasm/"
done
du -sh "$DIST"
