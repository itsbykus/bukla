#!/bin/sh
# CI (Faz 9): a full backup in BOTH repos, a write after it that reaches the archive on its own
# (archive_timeout, no manual WAL switch), then a restore from each repo that must bring back both rows.
# Uses local posix repos; the S3/SFTP repos differ only in configuration.
set -eu
failed=""
fail() { echo "FAIL: $1" >&2; failed="$failed $1;"; }
cd "$(dirname "$0")"
docker build -t bukla-db .
docker rm -f bukla-db-ci >/dev/null 2>&1 || true
# No command override: the image's own postgres settings are what production runs.
docker run -d --name bukla-db-ci \
    -e POSTGRES_PASSWORD=ci -e APP_DB_PASSWORD=ci \
    -e PGBACKREST_STANZA=bukla -e PGBACKREST_PG1_PATH=/var/lib/postgresql/data \
    -e PGBACKREST_REPO1_TYPE=posix -e PGBACKREST_REPO1_PATH=/var/lib/pgbackrest/repo1 \
    -e PGBACKREST_REPO2_TYPE=posix -e PGBACKREST_REPO2_PATH=/var/lib/pgbackrest/repo2 \
    -e PGBACKREST_START_FAST=y \
    bukla-db
trap 'docker logs bukla-db-ci 2>&1 | tail -30; docker rm -f bukla-db-ci >/dev/null' EXIT

as_pg() { docker exec -u postgres bukla-db-ci "$@"; }
app_sql() { as_pg psql -U platform -d platform -v ON_ERROR_STOP=1 -Atc "$1"; }

# The entrypoint restarts the server after initdb; wait until the final one answers as platform.
i=0
until app_sql 'select 1' >/dev/null 2>&1 && [ "$i" -ge 3 ]; do
    i=$((i + 1)); [ "$i" -le 60 ] || { echo "db did not start" >&2; exit 1; }; sleep 2
done

[ "$(as_pg psql -Atc "select rolsuper or rolbypassrls from pg_roles where rolname = 'platform'")" = "f" ]

app_sql 'create table t (id int)'
app_sql 'insert into t values (1)'
as_pg bukla-backup
for repo in 1 2; do
    as_pg pgbackrest --repo="$repo" info --output=json | grep -q '"type":"full"' || fail "no full backup in repo$repo"
done

app_sql 'insert into t values (2)'
written=$(as_pg psql -Atc 'select pg_walfile_name(pg_current_wal_lsn())')
# The segment holding row 2 must be archived without anyone forcing a WAL switch.
i=0
until [ "$(as_pg psql -Atc "select coalesce(last_archived_wal >= '$written', false) from pg_stat_archiver")" = "t" ]; do
    i=$((i + 1)); [ "$i" -le 90 ] || { fail "WAL $written not archived within 180s (archive_timeout?)"; break; }; sleep 2
done

for repo in 1 2; do
    count=$(docker exec -u postgres -e PGBACKREST_REPO="$repo" bukla-db-ci bukla-restore-test 'select count(*) from t' | tail -1) || count=error
    echo "repo$repo restored rows: $count"
    [ "$count" = "2" ] || fail "repo$repo restored $count rows, expected 2"
done
[ -z "$failed" ] || { echo "backup test FAILED:$failed" >&2; exit 1; }
echo "backup test OK"
