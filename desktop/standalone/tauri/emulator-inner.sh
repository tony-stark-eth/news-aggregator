set -euo pipefail
PACKAGE=org.newsaggregator.standalone
shot() { adb exec-out screencap -p > "/out/$1"; chown "$(stat -c %u:%g /out)" "/out/$1"; }
# PSS of the app and of the web view's renderer (a sandboxed process of the WebView package)
pss() {
  echo "PSS (MB) $1:"
  adb shell dumpsys meminfo | sed -n '/Total PSS by process/,/^$/p' \
    | grep -E "$PACKAGE|sandboxed_process|webview" | sed -E 's/^ *([0-9,]+)K: (.*)/  \2 \1/' \
    | awk '{n=$NF; gsub(",", "", n); $NF=""; printf "  %s %d\n", $0, n/1024}'
}

emulator -avd standalone -no-window -no-audio -no-boot-anim -no-snapshot -gpu swiftshader_indirect -memory 4096 \
  >/tmp/emulator.log 2>&1 &
adb wait-for-device
until [ "$(adb shell getprop sys.boot_completed 2>/dev/null | tr -d '\r')" = 1 ]; do sleep 2; done
echo "WebView: $(adb shell dumpsys webviewupdate | grep -m1 'Current WebView package' | tr -d '\r')"
adb install -r /apk/news-aggregator-standalone.apk >/dev/null

start=$(date +%s)
adb shell monkey -p "$PACKAGE" 1 >/dev/null 2>&1
sleep "$BOOT_WAIT"
shot standalone-android-login.png
echo "login page after $(( $(date +%s) - start )) s"
pss "at the login page"

adb shell input tap 540 700
adb shell input keyevent 61
adb shell input text "$DEMO_USER"
adb shell input keyevent 61
adb shell input text "$DEMO_PASS"
adb shell input keyevent 66
sleep 20
shot standalone-android-dashboard.png
pss "after login"

adb logcat -d | grep -iE "chromium|tauri|RustStdout|standalone" | tail -30 || true
