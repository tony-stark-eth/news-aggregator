#!/usr/bin/env bash
# Builds the APK, starts it in a headless Android emulator (KVM) and writes docs/screenshots/standalone-android-*.png
# and the memory per process (PSS). Needs /dev/kvm and `scripts/stage-tauri.sh asyncify jspi` first.
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
OUT="$(cd "$HERE/../../.." && pwd)/docs/screenshots"
# APK=<path> installs that APK instead of the image's (x86_64 + aarch64): the x86_64 image runs arm64-only APKs
# through its ARM translation, slowly, which checks that the aarch64 build starts at all.
docker build -f "$HERE/android.Dockerfile" --target emulator -t news-aggregator-standalone-emulator "$HERE"
MOUNT_APK=()
if [ -n "${APK:-}" ]; then MOUNT_APK=(-v "$(realpath "$APK"):/apk/news-aggregator-standalone.apk:ro"); fi
docker run --rm --device /dev/kvm -v "$OUT:/out" -v "$HERE/emulator-inner.sh:/inner.sh:ro" "${MOUNT_APK[@]}" \
  -e DEMO_USER="${DEMO_USER:-demo@localhost}" -e DEMO_PASS="${DEMO_PASS:-standalone-demo}" \
  -e BOOT_WAIT="${BOOT_WAIT:-60}" news-aggregator-standalone-emulator bash /inner.sh
