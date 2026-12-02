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
echo "ABIs: $(adb shell getprop ro.product.cpu.abilist | tr -d '\r'), APK: $(unzip -l /apk/news-aggregator-standalone.apk 'lib/*' | awk '/lib\// {print $4}' | tr '\n' ' ')"
adb install -r /apk/news-aggregator-standalone.apk >/dev/null
adb logcat -G 8M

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

# The worker consumes the fetch schedule every 30 s; PHP's feed requests leave through the scheme handler (reqwest)
sleep "${FETCH_WAIT:-90}"
shot standalone-android-fetch.png
pss "after the feed fetch"
adb logcat -d -s standalone | grep -E '\[proxied?\]' | cut -c1-200 | head -20 || true
echo "proxied: $(adb logcat -d -s standalone | grep -c '\[proxied\] 200' || true) answered with 200"

# A second start must restore the database, the session and the cookies from IndexedDB (web/persist.ts)
adb shell am force-stop "$PACKAGE"
adb logcat -c
start=$(date +%s)
adb shell monkey -p "$PACKAGE" 1 >/dev/null 2>&1
sleep "$BOOT_WAIT"
shot standalone-android-restart.png
echo "second start: $(( $(date +%s) - start )) s"
adb logcat -d -s standalone | grep -E '__standalone/timings' | cut -c1-900 | head -1 || true
adb logcat -d -s standalone | grep -E '\[relay\] [0-9]+ ms GET (/|/login)$' | head -4 || true

adb logcat -d | grep -iE "chromium|tauri|RustStdout|panic" | tail -30 || true
