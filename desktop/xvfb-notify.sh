#!/usr/bin/env bash
# Runs inside the container started by run-xvfb.sh (INNER=xvfb-notify.sh): logs in, enables "Desktop notifications"
# in the account menu and waits for an alert published by the host (TRIGGER_CMD). dunst shows the native
# notification; dbus-monitor logs the Notify call.
set -euo pipefail
update-ca-certificates >/dev/null 2>&1 || true

export DISPLAY=:97 WEBKIT_DISABLE_COMPOSITING_MODE=1 WEBKIT_DISABLE_DMABUF_RENDERER=1 LIBGL_ALWAYS_SOFTWARE=1
Xvfb :97 -screen 0 1280x800x24 &
sleep 2
shot() { import -window root "/out/$1"; }

dbus-run-session -- bash -c '
  dunst >/tmp/dunst.log 2>&1 &
  dbus-monitor "interface=org.freedesktop.Notifications,member=Notify" >/out/desktop-notify-dbus.log 2>&1 &
  sleep 1
  news-aggregator-desktop >/tmp/app.log 2>&1 &
  sleep 8
  xdotool mousemove 640 400
  xdotool key ctrl+a
  xdotool type --delay 40 "$SERVER"
  xdotool key Return
  sleep 8
  xdotool type --delay 40 "$DEMO_USER"
  xdotool key Tab
  xdotool type --delay 40 "$DEMO_PASS"
  xdotool key Return
  sleep 10
  # account menu (avatar, top right), then the notifications entry
  xdotool mousemove 1236 53 click 1
  sleep 1
  import -window root /out/desktop-account-menu.png
  xdotool mousemove 1100 281 click 1
  sleep 2
  import -window root /out/desktop-account-menu-on.png
  xdotool key Escape
  sleep "${WAIT:-40}"
  import -window root /out/desktop-notification.png
  tail -5 /tmp/app.log || true
'
