#!/usr/bin/env bash
# Per-tenant backup/restore check (ADR-0002 quality gate, PRD Phase 2, TEN-007).
#
# Provisions two throwaway tenants (ci-a with sample data, ci-b) in a throwaway central DB, dumps ONLY
# tenant ci-a, restores it into a separate database and asserts:
#   1. every table's row count in the restore equals the source,
#   2. the dump/restore contain nothing of tenant ci-b (backup of A never carries B),
#   3. the restore is a complete tenant DB (users table has the ci-a admin).
# Everything it creates is dropped on exit, so reruns are idempotent. Admin passwords are never printed.
#
# CI:    scripts/ci/tenant-backup-restore-check.sh                     (php + psql on the runner, pg tools via docker)
# Local: PG_RUNNER=compose ARTISAN_RUNNER=compose scripts/ci/tenant-backup-restore-check.sh
#
# Env: PGHOST PGPORT PGUSER PGPASSWORD (default 127.0.0.1 5432 pos_app pos_app_secret),
#      PG_RUNNER=local|docker|compose  (how pg_dump/pg_restore/psql run; default docker = postgres:17 image, host network)
#      ARTISAN_RUNNER=local|compose    (how artisan runs; compose = `docker compose exec app`)
set -euo pipefail

export PGHOST="${PGHOST:-127.0.0.1}" PGPORT="${PGPORT:-5432}" PGUSER="${PGUSER:-pos_app}" PGPASSWORD="${PGPASSWORD:-pos_app_secret}"
PG_RUNNER="${PG_RUNNER:-docker}"
ARTISAN_RUNNER="${ARTISAN_RUNNER:-local}"
PG_IMAGE="${PG_IMAGE:-postgres:17-alpine}"

CENTRAL_DB="pos_central_ci"
TENANT_PREFIX="pos_ci_t_"
DB_A="${TENANT_PREFIX}ci_a"   # stancl maps slug hyphens to underscores in the database name
DB_B="${TENANT_PREFIX}ci_b"
RESTORE_DB="pos_ci_restore_check"
WORK="$(mktemp -d)"

pg() { # pg <tool> [args...]  -> runs a PostgreSQL client tool against the server
  case "$PG_RUNNER" in
    local)   "$@" ;;
    docker)  docker run --rm -i --network host -e PGHOST -e PGPORT -e PGUSER -e PGPASSWORD "$PG_IMAGE" "$@" ;;
    compose) docker compose exec -T -e PGPASSWORD postgres "$@" ;;
    *) echo "unknown PG_RUNNER=$PG_RUNNER" >&2; exit 2 ;;
  esac
}
psql_q() { local db="$1"; shift; pg psql -X -At -h "$PGHOST" -p "$PGPORT" -U "$PGUSER" -d "$db" -v ON_ERROR_STOP=1 "$@"; }

artisan() {
  case "$ARTISAN_RUNNER" in
    local)   DB_DATABASE="$CENTRAL_DB" TENANT_DB_PREFIX="$TENANT_PREFIX" php artisan "$@" ;;
    compose) docker compose exec -T -e DB_DATABASE="$CENTRAL_DB" -e TENANT_DB_PREFIX="$TENANT_PREFIX" app php artisan "$@" ;;
    *) echo "unknown ARTISAN_RUNNER=$ARTISAN_RUNNER" >&2; exit 2 ;;
  esac
}

drop_db() { psql_q postgres -c "DROP DATABASE IF EXISTS \"$1\" WITH (FORCE)" >/dev/null; }
cleanup() {
  local code=$?
  for db in "$RESTORE_DB" "$DB_A" "$DB_B" "$CENTRAL_DB"; do drop_db "$db" || true; done
  rm -rf "$WORK"
  exit $code
}
trap cleanup EXIT

fail() { echo "FAIL: $*" >&2; exit 1; }

# "table|rowcount" for every base table in public, sorted.
row_counts() {
  psql_q "$1" -c "SELECT table_name || '|' || (xpath('/row/c/text()', query_to_xml(format('SELECT count(*) AS c FROM %I.%I', table_schema, table_name), false, true, '')))[1]::text
                  FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE' ORDER BY table_name"
}

echo "== reset leftovers from a previous aborted run"
for db in "$RESTORE_DB" "$DB_A" "$DB_B" "$CENTRAL_DB"; do drop_db "$db"; done
psql_q postgres -c "CREATE DATABASE \"$CENTRAL_DB\"" >/dev/null

echo "== provision central + tenants ci-a (sample data) and ci-b"
artisan migrate --force --no-interaction >/dev/null
artisan tenant:create ci-a "CI Tenant A" --admin-email=owner@ci-a.test --sample --no-interaction >/dev/null   # one-time password is intentionally discarded
artisan tenant:create ci-b "CI Tenant B" --admin-email=owner@ci-b.test --no-interaction >/dev/null

echo "== source counts"
row_counts "$DB_A" > "$WORK/source.counts"
[ -s "$WORK/source.counts" ] || fail "no tables found in $DB_A"
[ "$(psql_q "$DB_A" -c "SELECT count(*) FROM users WHERE email = 'owner@ci-a.test'")" = "1" ] || fail "tenant ci-a admin missing in source"
tables=$(wc -l < "$WORK/source.counts")
echo "   $tables tables, $(awk -F'|' '{s+=$2} END {print s}' "$WORK/source.counts") rows"

echo "== dump ONLY $DB_A"
pg pg_dump -h "$PGHOST" -p "$PGPORT" -U "$PGUSER" -Fc "$DB_A" > "$WORK/ci-a.dump"
[ -s "$WORK/ci-a.dump" ] || fail "empty dump"

echo "== restore into a separate database"
psql_q postgres -c "CREATE DATABASE \"$RESTORE_DB\"" >/dev/null
pg pg_restore -h "$PGHOST" -p "$PGPORT" -U "$PGUSER" -d "$RESTORE_DB" --no-owner --exit-on-error < "$WORK/ci-a.dump"

echo "== assert: restored row counts equal the source"
row_counts "$RESTORE_DB" > "$WORK/restored.counts"
if ! diff -u "$WORK/source.counts" "$WORK/restored.counts"; then fail "restored row counts differ from source"; fi

echo "== assert: tenant isolation in the backup (no ci-b data or references)"
[ "$(psql_q "$RESTORE_DB" -c "SELECT count(*) FROM users WHERE email = 'owner@ci-a.test'")" = "1" ] || fail "restore is missing the ci-a admin"
[ "$(psql_q "$RESTORE_DB" -c "SELECT count(*) FROM users WHERE email = 'owner@ci-b.test'")" = "0" ] || fail "restore contains tenant ci-b admin"
if grep -a -q -e "owner@ci-b.test" -e "$DB_B" -e "ci-b.localhost" "$WORK/ci-a.dump"; then fail "dump of ci-a references tenant ci-b"; fi
[ "$(psql_q "$RESTORE_DB" -c "SELECT count(*) FROM information_schema.tables WHERE table_schema = 'public' AND table_name IN ('tenants','domains','platform_users')")" = "0" ] || fail "restore contains central/platform tables"

echo "OK: tenant ci-a backed up and restored ($tables tables identical); no data of tenant ci-b in the backup."
echo "Reminder: uploaded files live in storage/tenantci-a/ and must be backed up with the dump (docs/runbooks/tenancy.md)."
