#!/bin/sh
# CI (Faz 9): full backup, a write after it, then a restore that must bring back both rows (backup + WAL).
# Uses a local posix repo; the S3/SFTP repos differ only in configuration.
set -eu
cd "$(dirname "$0")"
docker build -t bukla-db .
docker rm -f bukla-db-ci >/dev/null 2>&1 || true
docker run -d --name bukla-db-ci \
    -e POSTGRES_PASSWORD=ci -e APP_DB_PASSWORD=ci \
    -e PGBACKREST_STANZA=bukla -e PGBACKREST_PG1_PATH=/var/lib/postgresql/data \
    -e PGBACKREST_REPO1_TYPE=posix -e PGBACKREST_REPO1_PATH=/var/lib/pgbackrest \
    -e PGBACKREST_START_FAST=y \
    bukla-db postgres -c archive_mode=on -c "archive_command=pgbackrest --stanza=bukla archive-push %p"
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
app_sql 'insert into t values (2)'
as_pg psql -Atc 'select pg_switch_wal()' >/dev/null
as_pg pgbackrest check

count=$(as_pg bukla-restore-test 'select count(*) from t' | tail -1)
echo "restored rows: $count"
[ "$count" = "2" ]
echo "backup test OK"
