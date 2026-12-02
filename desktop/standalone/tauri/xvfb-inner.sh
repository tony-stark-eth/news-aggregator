#!/usr/bin/env bash
# Runs inside the container started by run-xvfb.sh.
set -euo pipefail
export DISPLAY=:98 WEBKIT_DISABLE_COMPOSITING_MODE=1 WEBKIT_DISABLE_DMABUF_RENDERER=1 LIBGL_ALWAYS_SOFTWARE=1
Xvfb :98 -screen 0 1280x800x24 &
sleep 2
rss() { echo "RSS (MB) $1:"; ps -eo rss,comm | awk '/WebKit|news-agg/ {printf "  %s %d\n", $2, $1/1024}'; }
shot() { import -window root "/out/$1"; chown "$(stat -c %u:%g /out)" "/out/$1"; }

if [ -n "${PGLITE:-}" ]; then
  # PGlite spike (STANDALONE_DB=pglite stage): first start (migrations, login, dashboard), then a second start on
  # the stored database. The relay logs each request with ms since the app started (STANDALONE_LOG).
  export STANDALONE_LOG=1
  # WebKitWebProcess RSS every 5 s for 40 s: right after the setup it holds garbage that the GC frees later
  series() { printf 'RSS WebKitWebProcess (MB) %s:' "$1"; for _ in $(seq 8); do ps -eo rss,comm | awk '/WebKitWebProces/ {printf " %d", $1/1024}'; sleep 5; done; echo; }
  wait_for() { for _ in $(seq "$3"); do grep -q "$2" "$1" && return 0; sleep 1; done; echo "timeout waiting for $2"; }
  relay() { grep -E '\[relay\] [0-9]+ ms GET (/|/login|/__standalone.*)$' "$1" | head -6 | cut -c1-900 || true; }
  dbus-run-session -- news-aggregator-standalone >/tmp/app1.log 2>&1 &
  APP=$!
  wait_for /tmp/app1.log 'GET /login$' 400
  sleep 4
  shot standalone-pglite-login.png
  series "first start, login page"
  xdotool mousemove 640 300 click 1
  xdotool key Tab
  xdotool type --delay 40 "$DEMO_USER"
  xdotool key Tab
  xdotool type --delay 40 "$DEMO_PASS"
  xdotool key Return
  # In the app a form post is a page load with the body's stash id (web/main.ts)
  wait_for /tmp/app1.log 'login?__standalone_body' 30
  sleep 10
  shot standalone-pglite-dashboard.png
  series "first start, after dashboard"
  relay /tmp/app1.log; grep -E '\[relay\] [0-9]+ ms GET (/login\?__standalone_body.*|/)$' /tmp/app1.log | tail -2 || true
  kill $APP || true; pkill -f news-aggregator-standalone || true; sleep 5
  dbus-run-session -- news-aggregator-standalone >/tmp/app2.log 2>&1 &
  APP=$!
  wait_for /tmp/app2.log '__standalone/timings' 200
  sleep 6
  shot standalone-pglite-restart.png
  series "second start, dashboard"
  relay /tmp/app2.log
  grep -c '\[relay\]' /tmp/app2.log || true
  grep -vE '\[relay\]|dbus|AT-SPI|^$' /tmp/app2.log | tail -5 || true
  kill $APP || true
  exit 0
fi

export STANDALONE_LOG=1
start=$(date +%s)
dbus-run-session -- news-aggregator-standalone >/tmp/app.log 2>&1 &
APP=$!
sleep "${BOOT_WAIT:-25}"
shot standalone-tauri-login.png
echo "login page after $(( $(date +%s) - start )) s"
rss "at the login page"

xdotool mousemove 640 300 click 1
xdotool key Tab
xdotool type --delay 40 "$DEMO_USER"
xdotool key Tab
xdotool type --delay 40 "$DEMO_PASS"
xdotool key Return
sleep 8
shot standalone-tauri-dashboard.png
# Page scripts (importmap, keyboard-shortcuts.ts): g o opens the sources page
xdotool mousemove 1100 96 click 1
xdotool key g o
sleep 4
shot standalone-tauri-sources.png
# The search runs on ICU (Loupe: word breaks, Latin-ASCII transliteration; trimmed data, scripts/trim-icu.sh)
xdotool key slash
sleep 1
xdotool type --delay 40 "${SEARCH_QUERY:-the}"
xdotool key Return
sleep 6
shot standalone-tauri-search.png
grep -E '\[relay\] [0-9]+ ms GET /search' /tmp/app.log | head -2 | cut -c1-200 || true
rss "after dashboard, sources and search"
# Feed fetches without a server: the worker consumes the fetch schedule every 30 s (the seeded sources are due), and
# PHP's requests that the web view refuses for CORS go out through the scheme handler's /__proxy/ (reqwest)
sleep 20
shot standalone-tauri-fetch.png
grep -E '^\[proxy\]' /tmp/app.log | head -5 | cut -c1-200 || true
echo "proxied: $(grep -c '^\[proxy\]' /tmp/app.log || true)"
grep -vE '\[relay\]|dbus|AT-SPI|^$' /tmp/app.log | tail -10 || true
grep -E '\[relay\] [0-9]+ ms GET /__standalone/timings' /tmp/app.log | cut -c1-600 || true
# Second start: the database, the session and the cookies come back from IndexedDB (web/persist.ts), so the app
# opens on the dashboard instead of the login page
kill $APP || true; pkill -f news-aggregator-standalone || true; sleep 5
dbus-run-session -- news-aggregator-standalone >/tmp/app2.log 2>&1 &
APP=$!
sleep "${BOOT_WAIT:-25}"
shot standalone-tauri-restart.png
rss "second start"
grep -E '\[relay\] [0-9]+ ms GET (/|/login|/__standalone/timings.*)$' /tmp/app2.log | head -6 | cut -c1-600 || true
kill $APP || true
