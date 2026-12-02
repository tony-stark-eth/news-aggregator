#!/usr/bin/env bash
# Runs the standalone Linux binary under Xvfb in a container (no server needed) and writes
# docs/screenshots/standalone-tauri-*.png. Usage: desktop/standalone/tauri/run-xvfb.sh (after the Docker build)
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
OUT="${OUT:-$(cd "$HERE/../../.." && pwd)/docs/screenshots}"
docker build --target run -t news-aggregator-standalone-run "$HERE"
# PGLITE=1: the PGlite spike's flow in xvfb-inner.sh (after STANDALONE_DB=pglite scripts/stage-tauri.sh)
docker run --rm --shm-size=1g -v "$OUT:/out" -v "$HERE/xvfb-inner.sh:/inner.sh:ro" -e PGLITE="${PGLITE:-}" \
  -e DEMO_USER="${DEMO_USER:-demo@localhost}" -e DEMO_PASS="${DEMO_PASS:-standalone-demo}" \
  news-aggregator-standalone-run bash /inner.sh
