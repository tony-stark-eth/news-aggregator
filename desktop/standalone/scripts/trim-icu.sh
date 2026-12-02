#!/usr/bin/env bash
# Writes build/icu/icudt74l.dat: php-wasm's ICU data (30 MB, loaded into memory at every start) without what the app
# never asks ICU for. PHP's intl serves the search index (Loupe: word break iterator, Latin-ASCII transliterator) and
# Symfony String (normalizer); nothing formats dates, numbers, currencies or names of languages and regions, and
# nothing collates or converts charsets through ICU. Kept: all break rules and dictionaries (Japanese word breaks
# need brkitr/ja.res), the transliterators, the root, en, de and fr locale data and the shared tables
# (normalization, properties, likely subtags). icupkg runs in Docker; scripts/icu-check.mjs compares the results.
set -euo pipefail
cd "$(dirname "$0")/.."
SRC=node_modules/@php-wasm/web/shared/icu.dat
OUT=build/icu
mkdir -p "$OUT/full"
# icupkg wants the file named after its package (icudt74l)
cp "$SRC" "$OUT/full/icudt74l.dat"

docker run --rm -v "$PWD/$OUT:/icu" -w /icu -e HOST_UID="$(id -u)" -e HOST_GID="$(id -g)" debian:bookworm-slim sh -euc '
  apt-get update -qq >/dev/null
  apt-get install -y -qq icu-devtools >/dev/null 2>&1
  icupkg -l full/icudt74l.dat > items.txt
  # Locale data is <language>[_<script/region/variant>].res; shared tables have longer names (supplementalData.res)
  grep -E "^(coll|curr|lang|region|unit|zone|rbnf)/|\.cnv$" items.txt > remove.txt || true
  grep -E "^([a-z]{2,3})(_[A-Za-z0-9]+)*\.res$" items.txt | grep -vE "^(en|de|fr)(_|\.)" >> remove.txt || true
  icupkg -r remove.txt full/icudt74l.dat icudt74l.dat
  echo "removed $(wc -l < remove.txt) of $(wc -l < items.txt) items"
  rm -r full items.txt remove.txt
  chown "$HOST_UID:$HOST_GID" icudt74l.dat
'
du -h "$SRC" "$OUT/icudt74l.dat"
