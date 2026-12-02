#!/usr/bin/env bash
# Runs inside the container started by run-xvfb.sh.
set -euo pipefail
cp /usr/local/share/ca-certificates/caddy-root.crt /usr/local/share/ca-certificates/caddy-root-copy.crt 2>/dev/null || true
update-ca-certificates >/dev/null 2>&1 || true

export DISPLAY=:97 WEBKIT_DISABLE_COMPOSITING_MODE=1 WEBKIT_DISABLE_DMABUF_RENDERER=1 LIBGL_ALWAYS_SOFTWARE=1
Xvfb :97 -screen 0 1280x800x24 &
sleep 2
shot() { import -window root "/out/$1"; }

# 1. Start page (nothing saved yet)
dbus-run-session -- news-aggregator-desktop >/tmp/app.log 2>&1 &
sleep 8
shot desktop-start-page.png

# 2. Connect to the server and log in
xdotool mousemove 640 400
xdotool key ctrl+a
xdotool type --delay 40 "$SERVER"
xdotool key Return
sleep 8
shot desktop-login.png
xdotool type --delay 40 "$DEMO_USER"
xdotool key Tab
xdotool type --delay 40 "$DEMO_PASS"
xdotool key Return
sleep 10
shot desktop-dashboard.png
tail -5 /tmp/app.log || true
