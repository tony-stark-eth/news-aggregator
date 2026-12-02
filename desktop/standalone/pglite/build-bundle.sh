#!/usr/bin/env bash
# Builds build/app (and build/app.zip) for PHP-in-WASM on PGlite: the same prod bundle as
# ../scripts/build-bundle.sh, but DATABASE_URL points at PostgreSQL through PgliteDriver, and the database is
# NOT created here (native PHP has no PGlite): run-app.mjs runs the migrations and seeds inside the WASM runtime.
set -euo pipefail

HERE="$(cd "$(dirname "$0")" && pwd)"
REPO="$(cd "$HERE/../../.." && pwd)"
BUILD="$HERE/build"
APP="$BUILD/app"
IMAGE="${IMAGE:-app-php-dev}"

if [ -d "$APP" ]; then gio trash "$APP"; fi
mkdir -p "$APP"

(cd "$REPO" && {
  git ls-files -z --cached --others --exclude-standard \
    | grep -zv -e '^desktop/' -e '^docs/' -e '^tests/' -e '^\.claude/' -e '^\.github/' -e '^frankenphp/'
  printf 'assets/js\0assets/styles/tailwind.css\0'
} | tar --null -T - -cf -) | tar -xf - -C "$APP"

mkdir -p "$APP/standalone"
cp "$HERE/PgliteDriver.php" "$APP/standalone/PgliteDriver.php"

APP_SECRET_VALUE="$(head -c 16 /dev/urandom | od -An -tx1 | tr -d ' \n')"
# Single quotes: the backslash in driverClass stays literal. serverVersion avoids a version query at boot.
cat > "$APP/.env.local" <<EOF
APP_ENV=prod
APP_DEBUG=0
APP_SECRET=$APP_SECRET_VALUE
DEFAULT_URI=http://localhost
DATABASE_URL='postgresql://app@localhost/app?serverVersion=17&charset=utf8&driverClass=NewsAggregatorStandalone\PgliteDriver'
MESSENGER_TRANSPORT_DSN=sync://
MERCURE_URL=http://127.0.0.1:9/.well-known/mercure
MERCURE_PUBLIC_URL=/.well-known/mercure
MERCURE_JWT_SECRET=standalone-not-used-standalone-not-used
OPENROUTER_API_KEY=
NOTIFIER_CHATTER_DSN=null://null
FULL_TEXT_FETCH_ENABLED=false
EOF

run() {
  docker run --rm -i --entrypoint "" -u "$(id -u):$(id -g)" \
    -e HOME=/tmp -e COMPOSER_HOME=/tmp/composer -e XDEBUG_MODE=off -e APP_ENV=prod -e APP_DEBUG=0 \
    -v "$APP:/app" -v "$APP/var:/app/var" -v "${COMPOSER_CACHE:-$HOME/.cache/composer}:/tmp/composer/cache" -w /app \
    -e PHP_INI_SCAN_DIR=/tmp/ini:/usr/local/etc/php/app.conf.d \
    "$IMAGE" sh -ec "$WASM_LIKE_PHP
$1"
}

# Like the WASM runtime: no APCu, no sodium (the password hasher would pick sodium).
WASM_LIKE_PHP='mkdir -p /tmp/ini && cp /usr/local/etc/php/conf.d/docker-php-ext-intl.ini /usr/local/etc/php/conf.d/docker-php-ext-zip.ini /tmp/ini/'

mkdir -p "${COMPOSER_CACHE:-$HOME/.cache/composer}" "$APP/var"

run '
  mkdir -p var/cache var/log var/share
  php -r '\''$j = json_decode(file_get_contents("composer.json"), true); $j["autoload"]["classmap"][] = "standalone/"; file_put_contents("composer.json", json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));'\''
  composer install --no-dev --prefer-dist --no-progress --no-scripts --no-interaction -q --ignore-platform-req=ext-sodium
  composer dump-autoload --classmap-authoritative --no-dev -q --ignore-platform-req=ext-sodium
  composer dump-env prod -q
  composer run-script --no-dev post-install-cmd -q
  php bin/console asset-map:compile -q
  php bin/console cache:clear -q
  php bin/console cache:warmup -q
'

NGRAMS="$APP/vendor/nitotm/efficient-language-detector/resources/ngrams"
for f in "$APP"/var/log "$APP"/vendor/wamania/php-stemmer/test "$NGRAMS"/extralarge* "$NGRAMS"/medium* "$NGRAMS"/small* \
  "$NGRAMS"/blob/extralarge* "$NGRAMS"/blob/medium* "$NGRAMS"/blob/small*; do
  if [ -e "$f" ]; then gio trash "$f"; fi
done
if [ -e "$BUILD/app.zip" ]; then gio trash "$BUILD/app.zip"; fi
(cd "$APP" && zip -qr -9 "$BUILD/app.zip" . -x 'var/log/*')
du -sh "$APP" "$BUILD/app.zip"
