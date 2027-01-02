#!/usr/bin/env bash
# API tests (P6-13): runs postman/PO-Keun.tests.postman_collection.json with Newman against a real server.
#
#   scripts/ci/api-test.sh                      local: everything in docker compose
#   ARTISAN_RUNNER=local scripts/ci/api-test.sh CI: php, postgres and redis on this machine
#   scripts/ci/api-test.sh "Retail" "Platform"  only these folders
#
# Starts its own server (API_TEST_PORT, default 8099) and uses only the tenants `apitest` and
# `apitest-retail`, created when missing. Folders run in parallel. JUnit reports: tests/api/reports/.
# Afterwards every /api/v1 response is compared with docs/api/openapi.json (tests/api/check-responses.mjs).
set -euo pipefail
cd "$(dirname "$0")/../.."
export MSYS_NO_PATHCONV=1

RUNNER=${ARTISAN_RUNNER:-compose}
PORT=${API_TEST_PORT:-8099}
COLLECTION=postman/PO-Keun.tests.postman_collection.json
REPORTS=tests/api/reports
API_TEST_PASSWORD=$(node -p 'require("crypto").randomBytes(18).toString("hex")')
export API_TEST_PASSWORD

php_run() {
  if [ "$RUNNER" = compose ]; then docker compose exec -T -e API_TEST_PASSWORD app php "$@"; else php "$@"; fi
}

SERVER=
cleanup() {
  # The JSON exports hold session cookies and passwords, and CI publishes this directory.
  rm -f "$REPORTS"/*.json
  [ -n "$SERVER" ] || return 0
  if [ "$RUNNER" = compose ]; then docker rm -fv "$SERVER" >/dev/null; else kill "$SERVER" 2>/dev/null || true; fi
}
trap cleanup EXIT

[ -d tests/api/node_modules ] || (cd tests/api && npm ci --no-fund --no-audit --silent)
rm -rf "$REPORTS" && mkdir -p "$REPORTS"

echo "== Tenants"
for slug in $(php_run tests/api/prepare.php --missing); do
  profile=fnb; [ "$slug" = apitest-retail ] && profile=retail_store
  php_run artisan tenant:create "$slug" "API Test $profile" --admin-email="owner@$slug.test" --profile="$profile" --sample >/dev/null
done
php_run artisan tenants:migrate --tenants=apitest --tenants=apitest-retail --force >/dev/null
DISPLAY_TOKEN=$(php_run tests/api/prepare.php)

echo "== Server :$PORT"
# storage/fonts is an own volume: dompdf writes its font cache there.
# An own cache prefix: rate limit counters and permission caches of an earlier run do not count.
CACHE_PREFIX="api-test-$(date +%s)-"
export CACHE_PREFIX
PHP_OPTIONS="-d opcache.enable_cli=1 -d opcache.revalidate_freq=60"
ROUTER=vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
if [ "$RUNNER" = compose ]; then
  SERVER=$(docker compose run -d --no-deps -e PHP_CLI_SERVER_WORKERS=8 -e CACHE_PREFIX -v /var/www/html/storage/fonts -p "$PORT:8000" app sh -c "cd public && exec php $PHP_OPTIONS -S 0.0.0.0:8000 ../$ROUTER")
else
  (cd public && PHP_CLI_SERVER_WORKERS=8 exec php $PHP_OPTIONS -S "127.0.0.1:$PORT" "../$ROUTER" >/dev/null 2>&1) &
  SERVER=$!
fi
HEALTH="http://localhost:$PORT/platform/login"
for _ in $(seq 40); do curl -fsS -m 10 "$HEALTH" >/dev/null 2>&1 && break; sleep 0.5; done
curl -fsS -m 10 "$HEALTH" >/dev/null

if [ $# -gt 0 ]; then FOLDERS=("$@"); else
  mapfile -t FOLDERS < <(node -p "require('./$COLLECTION').item.map((i) => i.name).join('\n')" | tr -d '\r')
fi

echo "== Newman (${#FOLDERS[@]} folder)"
run_folder() {
  node tests/api/node_modules/newman/bin/newman.js run "$COLLECTION" --folder "${FOLDERS[$1]}" \
    --working-dir tests/api --ignore-redirects --timeout-request 30000 --color off \
    --reporters cli,junit,json --reporter-cli-no-banner --reporter-junit-export "$REPORTS/$1.xml" \
    --reporter-json-export "$REPORTS/$1.json" \
    --env-var "tenant_url=http://apitest.localhost:$PORT" --env-var "retail_url=http://apitest-retail.localhost:$PORT" \
    --env-var "central_url=http://localhost:$PORT" --env-var "display_token=$DISPLAY_TOKEN" \
    --env-var "owner_password=$API_TEST_PASSWORD" --env-var "platform_password=$API_TEST_PASSWORD" \
    > "$REPORTS/$1.log" 2>&1
}
pids=()
for i in "${!FOLDERS[@]}"; do
  run_folder "$i" &
  pids+=($!)
done

failed=0
for i in "${!FOLDERS[@]}"; do
  if wait "${pids[$i]}"; then result=OK; else result=GAGAL; failed=1; fi
  totals=$(grep -E '^│ +(requests|assertions) ' "$REPORTS/$i.log" | awk -F'│' '{gsub(/ +/, " ", $0); printf "%s%s gagal%s;", $2, $3, $4}')
  printf '%-6s %-34s %s\n' "$result" "${FOLDERS[$i]}" "$totals"
  [ $result = OK ] || sed -n '/#  failure/,$p' "$REPORTS/$i.log"
done

echo "== Respons /api/v1 terhadap docs/api/openapi.json"
node tests/api/check-responses.mjs docs/api/openapi.json "$REPORTS" || failed=1
exit $failed
