#!/usr/bin/env bash
# Runs the standalone Linux binary under Xvfb in a container (no server needed) and writes
# docs/screenshots/standalone-tauri-*.png. Usage: desktop/standalone/tauri/run-xvfb.sh (after the Docker build)
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
OUT="$(cd "$HERE/../../.." && pwd)/docs/screenshots"
docker build --target run -t news-aggregator-standalone-run "$HERE"
docker run --rm --shm-size=1g -v "$OUT:/out" -v "$HERE/xvfb-inner.sh:/inner.sh:ro" \
  -e DEMO_USER="${DEMO_USER:-demo@localhost}" -e DEMO_PASS="${DEMO_PASS:-standalone-demo}" \
  news-aggregator-standalone-run bash /inner.sh
