#!/usr/bin/env bash
#
# Smoke test of the production image.
#
# Starts the production stack (compose.yaml + compose.prod.yaml) in a Compose project of its own,
# with the settings a new installation starts from, checks that a browser gets a working
# application, and removes the stack again. It does not build: the image app-php-prod must exist
# ("make prod-smoke" builds it first).
#
# Environment:
#   SMOKE_HTTP_PORT, SMOKE_HTTPS_PORT   published ports (default 18180 and 18443)
#   SMOKE_KEEP=1                        leave the stack running for a look around
set -euo pipefail

cd "$(dirname "$0")/../.."

project=news-aggregator-smoke
http_port=${SMOKE_HTTP_PORT:-18180}
https_port=${SMOKE_HTTPS_PORT:-18443}
base="https://localhost:${https_port}"
workdir=$(mktemp -d)
settings="$workdir/settings.env"
jar="$workdir/cookies.txt"

random_hex() {
    head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n'
}

# What the README tells a new installation to do: copy .env.example and set the two secrets.
grep -vE '^(APP_SECRET|CADDY_MERCURE_JWT_SECRET|HTTP_PORT|HTTPS_PORT|HTTP3_PORT)=' .env.example > "$settings"
{
    echo "APP_SECRET=$(random_hex)"
    echo "CADDY_MERCURE_JWT_SECRET=$(random_hex)"
    echo "HTTP_PORT=${http_port}"
    echo "HTTPS_PORT=${https_port}"
    echo "HTTP3_PORT=${https_port}"
} >> "$settings"

export APP_ENV_FILE="$settings"

compose() {
    docker compose -p "$project" --env-file "$settings" -f compose.yaml -f compose.prod.yaml "$@"
}

step() {
    printf '\n== %s\n' "$1"
}

fail() {
    printf 'FAIL: %s\n' "$1" >&2
    exit 1
}

cleanup() {
    status=$?
    if [ "$status" -ne 0 ]; then
        printf '\n== The smoke test failed; state and logs of the stack\n' >&2
        compose ps -a >&2 || true
        compose logs --tail 60 --no-color >&2 || true
    fi
    if [ "${SMOKE_KEEP:-0}" = 1 ]; then
        printf '\nStack left running at %s (remove it with: docker compose -p %s down -v)\n' "$base" "$project"
    else
        compose down -v --remove-orphans > /dev/null 2>&1 || true
    fi
    rm -r "$workdir"
    exit "$status"
}
trap cleanup EXIT

step "Start the stack and wait until it is healthy"
compose up -d --wait --wait-timeout 180 --no-build

step "The application runs in the production environment"
[ "$(compose exec -T php php -r 'echo getenv("APP_ENV");')" = prod ] || fail "APP_ENV is not prod in the web container"

step "Health endpoint"
health=$(curl -fsSk "$base/health") || fail "/health did not answer with a success status"
[ "$health" = '{"status":"ok"}' ] || fail "/health answered: $health"

step "Login page, style sheets and every script module of the import map"
page=$(curl -fsSk -c "$jar" "$base/login") || fail "/login did not answer with a success status"
grep -q 'name="_csrf_token"' <<< "$page" || fail "the login page has no login form"

assets=$(python3 -c '
import json, re, sys
page = sys.stdin.read()
importmap = re.search(r"<script type=\"importmap\"[^>]*>(.*?)</script>", page, re.S)
if importmap is None:
    sys.exit("the login page has no import map")
urls = [url for url in json.loads(importmap.group(1))["imports"].values() if url.startswith("/")]
urls += re.findall(r"<link[^>]+rel=\"stylesheet\"[^>]+href=\"(/[^\"]+)\"", page)
print("\n".join(sorted(set(urls))))
' <<< "$page") || fail "could not read the import map of the login page"

# assets/js/ is compiled from TypeScript while the image is built; an image without it still
# starts, but no script of the page runs
grep -q '^/assets/js/' <<< "$assets" || fail "the import map lists no compiled TypeScript module (/assets/js/...)"

count=0
while IFS= read -r asset; do
    code=$(curl -sk -o /dev/null -w '%{http_code}' "$base$asset")
    [ "$code" = 200 ] || fail "$asset answered $code"
    count=$((count + 1))
done <<< "$assets"
printf '%d assets served\n' "$count"

# Fonts are referenced only from the stylesheets (url() in assets/styles/tailwind.src.css); the icons
# and the web manifest are static files in public/
references=$(while IFS= read -r asset; do
    case "$asset" in
        *.css) curl -fsSk "$base$asset" | python3 -c '
import re, sys, urllib.parse
for ref in re.findall(r"url\(\s*[\"'"'"']?([^\"'"'"')]+)", sys.stdin.read()):
    if not ref.startswith("data:"):
        print(urllib.parse.urljoin(sys.argv[1], ref))
' "$asset" ;;
    esac
done <<< "$assets")
grep -q '\.woff2$' <<< "$references" || fail "no stylesheet references a web font (assets/fonts)"
references+=$'\n/favicon.svg\n/favicon.ico\n/apple-touch-icon.png\n/manifest.json\n/icon-192.png\n/icon-512.png\n/icon-maskable-512.png'
count=0
while IFS= read -r reference; do
    code=$(curl -sk -o /dev/null -w '%{http_code}' "$base$reference")
    [ "$code" = 200 ] || fail "$reference answered $code"
    count=$((count + 1))
done <<< "$(sort -u <<< "$references")"
printf '%d fonts, icons and manifest served\n' "$count"

step "First start: create the account and load the demo sources, as the README says"
# The demo account has a well-known password; production refuses it
if compose exec -T php php bin/console app:seed-data --with-demo-user --no-interaction > /dev/null 2>&1; then
    fail "app:seed-data --with-demo-user created the demo account in production"
fi
email=$(sed -n 's/^ADMIN_EMAIL=//p' "$settings")
password=$(random_hex)
printf '%s\n' "$password" | compose exec -T php php bin/console app:create-admin --password-stdin > /dev/null \
    || fail "app:create-admin did not create the account"
compose exec -T php php bin/console app:seed-data --no-interaction > /dev/null || fail "app:seed-data failed"

step "Sign in"
token=$(sed -n 's/.*name="_csrf_token" value="\([^"]*\)".*/\1/p' <<< "$page" | head -1)
target=$(curl -sk -b "$jar" -c "$jar" -o /dev/null -w '%{redirect_url}' \
    --data-urlencode "_username=${email}" \
    --data-urlencode "_password=${password}" \
    --data-urlencode "_csrf_token=${token}" \
    "$base/login")
case "$target" in
    */login*|'') fail "the login was rejected (redirect target: '${target}')" ;;
esac
dashboard=$(curl -fsSk -b "$jar" "$base/") || fail "the dashboard did not answer with a success status"
grep -q '/logout' <<< "$dashboard" || fail "the dashboard shows no sign-out link, so the session is not signed in"

step "Mercure hub accepts a subscriber"
# The stream stays open, so curl ends with a timeout after printing the status
code=$(curl -sk -o /dev/null -m 3 -w '%{http_code}' "$base/.well-known/mercure?match=smoke" || true)
[ "$code" = 200 ] || fail "the Mercure hub answered $code"

step "The new sources are fetched right after seeding, not at the next worker restart"
# A fetch that fails (no network) is recorded as well; either shows that the worker got the message
fetched=0
for _ in $(seq 1 45); do
    fetched=$(compose exec -T database sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Atc "select count(*) from source where last_fetched_at is not null or last_error_at is not null"')
    [ "$fetched" -gt 0 ] && break
    sleep 2
done
[ "$fetched" -gt 0 ] || fail "no source was fetched within 90 seconds after app:seed-data"
printf '%d sources fetched\n' "$fetched"

step "Web container and workers are still running, without a restart"
for service in php worker enrichment-worker fulltext-worker; do
    container=$(compose ps -q "$service")
    [ -n "$container" ] || fail "$service has no container"
    state=$(docker inspect -f '{{.State.Status}} {{.RestartCount}}' "$container")
    [ "$state" = "running 0" ] || fail "$service is '$state' (expected 'running 0')"
done

step "Settings reach the workers and their warnings reach the container log"
# .env.example has no OpenRouter key; the enrichment worker says so when it starts consuming, which can be some
# seconds after its container reports healthy (the entrypoint warms the cache and runs migrations first)
warned=no
for _ in $(seq 1 30); do
    compose logs --no-color enrichment-worker | grep -q 'OPENROUTER_API_KEY is empty' && warned=yes && break
    sleep 2
done
[ "$warned" = yes ] || fail "the enrichment worker did not log the missing API key within 60 seconds"

printf '\nProduction smoke test passed.\n'
