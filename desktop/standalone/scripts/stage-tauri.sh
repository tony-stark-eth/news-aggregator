#!/usr/bin/env bash
# Fills tauri/dist, the files embedded in the standalone app: the shell, the php-wasm runtime and the app bundle.
# Arguments: the php-wasm builds to ship (default asyncify). The loader picks JSPI when the web view supports it
# (Chromium, so Android's WebView) and Asyncify otherwise (WebKitGTK, WKWebView); ship only what the target runs.
set -euo pipefail
cd "$(dirname "$0")/.."
BUILDS=("${@:-asyncify}")
[ -f build/app.zip ] || { echo "build/app.zip missing: run 'bun run bundle' first" >&2; exit 1; }
[ -f build/icu/icudt74l.dat ] || bash scripts/trim-icu.sh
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
# PGlite spike: STANDALONE_DB=pglite makes worker-pglite.ts the default and adds its runtime (PHP 8.5 only) under
# /web/pg/ and pglite/build/app.zip (pglite/build-bundle.sh) as /build/app-pglite.zip
if [ "${STANDALONE_DB:-}" = pglite ]; then
  [ -f pglite/build/app.zip ] || { echo "pglite/build/app.zip missing: run pglite/build-bundle.sh first" >&2; exit 1; }
  cp pglite/build/app.zip "$DIST/build/app-pglite.zip"
  PG="$DIST/web/pg"
  mkdir -p "$PG/php-cgi-wasm" "$PG/@electric-sql/pglite" "$PG/@electric-sql/pglite-pgvector"
  CGI=pglite/node_modules/php-cgi-wasm
  cp "$CGI"/*.mjs "$PG/php-cgi-wasm/"
  for wasm in $(grep -o '[0-9a-f]\{40\}\.wasm' "$CGI/php8.5-cgi-worker.mjs" | sort -u); do cp "$CGI/$wasm" "$PG/php-cgi-wasm/"; done
  for ext in pglite/node_modules/php-wasm-*; do
    mkdir -p "$PG/$(basename "$ext")"
    find "$ext" -maxdepth 1 \( -name '*.mjs' -o -name 'php8.5-*.so' -o -name 'lib*.so' -o -name '*.dat' \) -exec cp {} "$PG/$(basename "$ext")/" \;
  done
  # dist/fs/ holds the lazily imported file systems (opfs-ahp)
  (cd pglite/node_modules/@electric-sql/pglite && find dist -type f ! -name '*.map' ! -name '*.cjs' ! -name '*.d.*' -exec cp --parents {} "$OLDPWD/$PG/@electric-sql/pglite/" \;)
  cp -r pglite/node_modules/@electric-sql/pglite-pgvector/dist "$PG/@electric-sql/pglite-pgvector/"
fi
du -sh "$DIST"
