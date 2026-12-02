#!/usr/bin/env bash
# Assembles tauri/dist, the files the standalone Tauri app embeds: the shell (web/index.html, web/dist), the
# php-wasm 8.5 runtime and the app bundle. Needs `bun run bundle` first.
set -euo pipefail
cd "$(dirname "$0")/.."
[ -f build/app.zip ] || { echo "build/app.zip missing: run 'bun run bundle' first" >&2; exit 1; }
bun scripts/build-web.ts >/dev/null
DIST=tauri/dist
if [ -d "$DIST" ]; then gio trash "$DIST"; fi
mkdir -p "$DIST/web" "$DIST/build" "$DIST/node_modules/@php-wasm/web-8-5"
cp web/index.html "$DIST/web/"
cp -r web/dist "$DIST/web/"
cp build/app.zip "$DIST/build/"
cp -r node_modules/@php-wasm/web-8-5/asyncify node_modules/@php-wasm/web-8-5/jspi "$DIST/node_modules/@php-wasm/web-8-5/"
du -sh "$DIST"
