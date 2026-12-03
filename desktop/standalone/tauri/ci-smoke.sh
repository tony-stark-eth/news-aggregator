#!/usr/bin/env bash
# CI start check of the standalone app (.github/workflows/standalone.yml, job app): starts the release binary with
# STANDALONE_LOG and waits until the shell has booted PHP and the app served its login page ("[relay] … GET /login").
# Linux runs it under Xvfb and must reach the login page. Windows and macOS runners may lack a usable web view
# session, so there the app only has to keep running; a missing login page is a warning.
# Usage: ci-smoke.sh <binary without .exe> [timeout seconds, default 180]
set -uo pipefail
BIN="$1"
TIMEOUT="${2:-180}"
LOG="$(mktemp)"
OS="$(uname -s)"
case "$OS" in MINGW*|MSYS*|CYGWIN*) BIN="$BIN.exe" ;; esac
export STANDALONE_LOG=1

if [ "$OS" = Linux ]; then
  export WEBKIT_DISABLE_COMPOSITING_MODE=1 WEBKIT_DISABLE_DMABUF_RENDERER=1 LIBGL_ALWAYS_SOFTWARE=1
  # xvfb-run sends the command's stderr to its stdout, so the log takes both
  xvfb-run -a -s '-screen 0 1280x800x24' dbus-run-session -- "$BIN" >"$LOG" 2>&1 &
else
  "$BIN" 2>"$LOG" >/dev/null &
fi
APP=$!

stop() {
  case "$OS" in
    MINGW*|MSYS*|CYGWIN*) taskkill //F //IM "$(basename "$BIN")" >/dev/null 2>&1 || true ;;
    # By process name, not -f: this script's own command line names the binary. Linux cuts names to 15 characters
    Linux) pkill -x "$(basename "$BIN" | cut -c1-15)" || true; kill "$APP" 2>/dev/null || true ;;
    *) pkill -x "$(basename "$BIN")" || true; kill "$APP" 2>/dev/null || true ;;
  esac
}

found=0
for ((i = 0; i < TIMEOUT; i += 5)); do
  if grep -qE '\[relay\] [0-9]+ ms GET /login' "$LOG"; then found=1; break; fi
  if ! kill -0 "$APP" 2>/dev/null; then
    echo "The app exited after ${i} s:"; tail -40 "$LOG"; exit 1
  fi
  sleep 5
done
alive=0
kill -0 "$APP" 2>/dev/null && alive=1
echo "Relayed requests: $(grep -c '\[relay\]' "$LOG" || true)"
grep -E '\[relay\]' "$LOG" | head -8 | cut -c1-200 || true
grep -vE '\[relay\]|^$' "$LOG" | tail -15 || true
stop

if [ "$found" = 1 ]; then echo "Login page after ${i} s."; exit 0; fi
if [ "$alive" = 0 ]; then echo "The app exited."; exit 1; fi
if [ "$OS" = Linux ]; then echo "No login page within ${TIMEOUT} s."; exit 1; fi
echo "::warning::The app runs, but served no login page within ${TIMEOUT} s on $OS."
