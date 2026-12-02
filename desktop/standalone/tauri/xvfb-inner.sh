#!/usr/bin/env bash
# Runs inside the container started by run-xvfb.sh.
set -euo pipefail
export DISPLAY=:98 WEBKIT_DISABLE_COMPOSITING_MODE=1 WEBKIT_DISABLE_DMABUF_RENDERER=1 LIBGL_ALWAYS_SOFTWARE=1
Xvfb :98 -screen 0 1280x800x24 &
sleep 2
rss() { echo "RSS (MB) $1:"; ps -eo rss,comm | awk '/WebKit|news-agg/ {printf "  %s %d\n", $2, $1/1024}'; }
shot() { import -window root "/out/$1"; chown "$(stat -c %u:%g /out)" "/out/$1"; }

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
rss "after dashboard and sources"
tail -20 /tmp/app.log || true
kill $APP || true
