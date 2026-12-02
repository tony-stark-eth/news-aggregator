#!/usr/bin/env bash
# Runs the Linux desktop binary under Xvfb in a container and takes screenshots into docs/screenshots/.
# Needs the dev stack (https://localhost:8443) for the dashboard shot. Usage: desktop/run-xvfb.sh
# INNER=xvfb-notify.sh runs the notification check instead (dunst as daemon); TRIGGER_CMD is run on the host
# TRIGGER_DELAY seconds after the container starts, to publish an alert while the app waits.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SERVER="${SERVER:-https://localhost:8443}"
OUT="$ROOT/docs/screenshots"
mkdir -p "$OUT"

docker build --target run -t news-aggregator-desktop-run "$ROOT/desktop"

# Caddy's local root CA: WebKitGTK uses the system store and rejects the dev certificate otherwise.
CA="$(mktemp)"
trap 'rm -f "$CA"' EXIT
(cd "$ROOT" && docker compose $([ -f .env.local ] && echo --env-file .env.local) exec -T php cat /data/caddy/pki/authorities/local/root.crt) > "$CA"

if [ -n "${TRIGGER_CMD:-}" ]; then (sleep "${TRIGGER_DELAY:-60}"; eval "$TRIGGER_CMD" >/dev/null 2>&1) & fi

docker run --rm --network host --shm-size=1g \
  -v "$CA:/usr/local/share/ca-certificates/caddy-root.crt:ro" \
  -v "$OUT:/out" \
  -e SERVER="$SERVER" -e DEMO_USER="${DEMO_USER:-demo@localhost}" -e DEMO_PASS="${DEMO_PASS:-demo}" \
  -v "$ROOT/desktop/${INNER:-xvfb-inner.sh}:/inner.sh:ro" \
  news-aggregator-desktop-run bash /inner.sh
