#!/usr/bin/env bash
# Per-tenant backup/restore check (ADR-0002 quality gate, PRD Phase 2, TEN-007).
#
# Provisions throwaway tenants (ci-a F&B sample, ci-c Retail sample, ci-b empty) in a throwaway central DB, dumps ONLY
# tenants ci-a and ci-c one at a time, restores each into a separate database and asserts:
#   1. every table's row count in the restore equals the source,
#   2. the dump/restore contain nothing of tenant ci-b (backup of A never carries B),
#   3. the restore is a complete tenant DB (users table has that tenant's admin), and ci-c holds the Retail sample.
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
DB_C="${TENANT_PREFIX}ci_c"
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
  for db in "$RESTORE_DB" "$DB_A" "$DB_B" "$DB_C" "$CENTRAL_DB"; do drop_db "$db" || true; done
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
for db in "$RESTORE_DB" "$DB_A" "$DB_B" "$DB_C" "$CENTRAL_DB"; do drop_db "$db"; done
psql_q postgres -c "CREATE DATABASE \"$CENTRAL_DB\"" >/dev/null

echo "== provision central + tenants ci-a (F&B sample), ci-c (Retail sample) and ci-b (empty)"
artisan migrate --force --no-interaction >/dev/null
# Capability registry (profiles, capabilities, plans): provisioning validates against it (P3-01).
artisan db:seed --class='Database\Seeders\PlatformRegistrySeeder' --force --no-interaction >/dev/null
# One-time admin passwords are intentionally discarded.
artisan tenant:create ci-a "CI Tenant A" --admin-email=owner@ci-a.test --sample --no-interaction >/dev/null
artisan tenant:create ci-c "CI Tenant C" --admin-email=owner@ci-c.test --profile=retail_store --sample --no-interaction >/dev/null
artisan tenant:create ci-b "CI Tenant B" --admin-email=owner@ci-b.test --no-interaction >/dev/null

# check_tenant <slug> <db>: dump ONLY that tenant, restore into a separate database, assert identical row counts
# and that nothing of tenant ci-b (or the central database) is in the backup.
check_tenant() {
  local slug="$1" db="$2" dump="$WORK/$1.dump"
  echo "== [$slug] source counts"
  row_counts "$db" > "$WORK/$slug.source"
  [ -s "$WORK/$slug.source" ] || fail "no tables found in $db"
  [ "$(psql_q "$db" -c "SELECT count(*) FROM users WHERE email = 'owner@$slug.test'")" = "1" ] || fail "tenant $slug admin missing in source"
  local tables rows
  tables=$(wc -l < "$WORK/$slug.source")
  rows=$(awk -F'|' '{s+=$2} END {print s}' "$WORK/$slug.source")
  echo "   $tables tables, $rows rows"

  echo "== [$slug] dump ONLY $db, restore into $RESTORE_DB"
  pg pg_dump -h "$PGHOST" -p "$PGPORT" -U "$PGUSER" -Fc "$db" > "$dump"
  [ -s "$dump" ] || fail "empty dump of $db"
  drop_db "$RESTORE_DB"
  psql_q postgres -c "CREATE DATABASE \"$RESTORE_DB\"" >/dev/null
  pg pg_restore -h "$PGHOST" -p "$PGPORT" -U "$PGUSER" -d "$RESTORE_DB" --no-owner --exit-on-error < "$dump"

  echo "== [$slug] assert: restored row counts equal the source"
  row_counts "$RESTORE_DB" > "$WORK/$slug.restored"
  if ! diff -u "$WORK/$slug.source" "$WORK/$slug.restored"; then fail "[$slug] restored row counts differ from source"; fi

  echo "== [$slug] assert: tenant isolation in the backup (no ci-b data or references)"
  [ "$(psql_q "$RESTORE_DB" -c "SELECT count(*) FROM users WHERE email = 'owner@$slug.test'")" = "1" ] || fail "restore is missing the $slug admin"
  [ "$(psql_q "$RESTORE_DB" -c "SELECT count(*) FROM users WHERE email = 'owner@ci-b.test'")" = "0" ] || fail "restore of $slug contains tenant ci-b admin"
  if grep -a -q -e "owner@ci-b.test" -e "$DB_B" -e "ci-b.localhost" "$dump"; then fail "dump of $slug references tenant ci-b"; fi
  [ "$(psql_q "$RESTORE_DB" -c "SELECT count(*) FROM information_schema.tables WHERE table_schema = 'public' AND table_name IN ('tenants','domains','platform_users')")" = "0" ] || fail "restore of $slug contains central/platform tables"

  echo "OK: tenant $slug backed up and restored ($tables tables, $rows rows identical); no data of tenant ci-b in the backup."
}

check_tenant ci-a "$DB_A"
check_tenant ci-c "$DB_C"

# The Retail fixture must actually be Retail data (SKU + EAN-13 barcodes), not the F&B sample.
[ "$(psql_q "$DB_C" -c "SELECT count(*) FROM products WHERE sku LIKE 'ELK-%' AND barcode ~ '^[0-9]{13}\$'")" -gt 0 ] || fail "ci-c does not hold the Retail sample"

echo "Reminder: uploaded files live in storage/tenant<slug>/ and must be backed up with the dump (docs/runbooks/tenancy.md)."
