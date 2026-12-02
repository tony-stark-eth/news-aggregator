#!/usr/bin/env bash
# Builds a self-contained copy of the app for php-wasm: prod vendors, SQLite database, warmed cache.
# Everything runs in the dev image (app-php-dev) with the copy mounted at /app, the path the bundle
# is mounted at inside the WASM filesystem, so the compiled container's absolute paths stay valid.
# The real repository and the running dev stack are not touched.
set -euo pipefail

HERE="$(cd "$(dirname "$0")/.." && pwd)"
REPO="$(cd "$HERE/../.." && pwd)"
BUILD="$HERE/build"
APP="$BUILD/app"
IMAGE="${IMAGE:-app-php-dev}"

if [ -d "$APP" ]; then gio trash "$APP"; fi
mkdir -p "$APP"

# 1. Tracked files of the working tree plus the built front-end assets (git-ignored).
(cd "$REPO" && {
  git ls-files -z --cached --others --exclude-standard \
    | grep -zv -e '^desktop/' -e '^docs/' -e '^tests/' -e '^\.claude/' -e '^\.github/' -e '^frankenphp/'
  printf 'assets/js\0assets/styles/tailwind.css\0'
} | tar --null -T - -cf -) | tar -xf - -C "$APP"

# 2. Bundle-only environment: SQLite, no Mercure hub, prod without debug.
APP_SECRET_VALUE="$(head -c 16 /dev/urandom | od -An -tx1 | tr -d ' \n')"
cat > "$APP/.env.local" <<EOF
APP_ENV=prod
APP_DEBUG=0
APP_SECRET=$APP_SECRET_VALUE
DEFAULT_URI=http://localhost
DATABASE_URL="sqlite:///%kernel.project_dir%/var/data.db"
MESSENGER_TRANSPORT_DSN=sync://
# No hub: an empty URL drops updates (App\\Shared\\Mercure\\OptionalHub); the scheme handler answers the page's
# EventSource with 204
MERCURE_URL=
MERCURE_PUBLIC_URL=/.well-known/mercure
MERCURE_JWT_SECRET=standalone-not-used-standalone-not-used
OPENROUTER_API_KEY=
NOTIFIER_CHATTER_DSN=null://null
FULL_TEXT_FETCH_ENABLED=false
# The index listener and app:cleanup keep the search index current; a daily full reindex is too heavy in WebAssembly
SEARCH_REINDEX_DAILY=false
EOF

# 3. Bundle-only source patches (the real porting cost, see scripts/patches/*.sh).
for patch in "$HERE"/scripts/patches/*.sh; do
  [ -e "$patch" ] || continue
  echo ">> patch $(basename "$patch")"
  APP="$APP" bash "$patch"
done

run() {
  docker run --rm -i --entrypoint "" -u "$(id -u):$(id -g)" \
    -e HOME=/tmp -e COMPOSER_HOME=/tmp/composer -e XDEBUG_MODE=off -e APP_ENV=prod -e APP_DEBUG=0 \
    -e SEED_FETCH="${SEED_FETCH:-1}" \
    -v "$APP:/app" -v "$APP/var:/app/var" -v "${COMPOSER_CACHE:-$HOME/.cache/composer}:/tmp/composer/cache" -w /app \
    -e PHP_INI_SCAN_DIR=/tmp/ini:/usr/local/etc/php/app.conf.d \
    "$IMAGE" sh -ec "$WASM_LIKE_PHP
$1"
}

# Native PHP with only the extensions php-wasm has (intl, zip; no apcu, sodium, pdo_pgsql, xdebug).
# Loupe serializes its configuration into the index, including an APCu query cache when APCu exists,
# and Symfony's "auto" password hasher picks sodium when it exists: both would break in WASM.
WASM_LIKE_PHP='mkdir -p /tmp/ini && cp /usr/local/etc/php/conf.d/docker-php-ext-intl.ini /usr/local/etc/php/conf.d/docker-php-ext-zip.ini /tmp/ini/'


mkdir -p "${COMPOSER_CACHE:-$HOME/.cache/composer}" "$APP/var"

# 4. Vendors, env, assets, cache, schema, seed.
run '
  mkdir -p var/cache var/log var/share
  composer install --no-dev --prefer-dist --no-progress --no-scripts --no-interaction -q --ignore-platform-req=ext-sodium
  composer dump-autoload --classmap-authoritative --no-dev -q --ignore-platform-req=ext-sodium
  composer dump-env prod -q
  composer run-script --no-dev post-install-cmd -q
  php bin/console asset-map:compile -q
  php bin/console doctrine:schema:create -q
  # chat_messages is a plain DBAL table (ConversationMessageStore), created by a Postgres-only migration
  php bin/console dbal:run-sql -q "CREATE TABLE chat_messages (id INTEGER PRIMARY KEY AUTOINCREMENT, conversation_id VARCHAR(64) NOT NULL, messages TEXT NOT NULL, added_at INTEGER NOT NULL)"
  php bin/console dbal:run-sql -q "CREATE INDEX idx_chat_messages_conversation ON chat_messages (conversation_id, added_at)"
  printf "standalone-demo\n" | php bin/console app:create-admin demo@localhost --password-stdin
  php bin/console app:seed-data
  if [ "$SEED_FETCH" = 1 ]; then timeout 240 php bin/console messenger:consume async --limit=12 --time-limit=200 -q || true; fi
  php bin/console cache:clear -q
  php bin/console cache:warmup -q
  php bin/console dbal:run-sql "SELECT (SELECT COUNT(*) FROM article) AS articles, (SELECT COUNT(*) FROM source) AS sources, (SELECT COUNT(*) FROM \"user\") AS users"
'

# 5. Drop what the runtime does not need, then pack.
# Loupe reads only the "large" ngram set in bytes mode (blob/large.*; bytes mode builds no subset files); the other
# sets are ~200 MB, and large.php is the same set for array mode (29 MB, a quarter of the APK).
NGRAMS="$APP/vendor/nitotm/efficient-language-detector/resources/ngrams"
for f in "$APP"/var/log "$APP"/vendor/wamania/php-stemmer/test "$NGRAMS"/large.php \
  "$NGRAMS"/extralarge* "$NGRAMS"/medium* "$NGRAMS"/small* \
  "$NGRAMS"/blob/extralarge* "$NGRAMS"/blob/medium* "$NGRAMS"/blob/small*; do
  if [ -e "$f" ]; then gio trash "$f"; fi
done
if [ -e "$BUILD/app.zip" ]; then gio trash "$BUILD/app.zip"; fi
(cd "$APP" && zip -qr -9 "$BUILD/app.zip" . -x 'var/log/*')
du -sh "$APP" "$BUILD/app.zip"
