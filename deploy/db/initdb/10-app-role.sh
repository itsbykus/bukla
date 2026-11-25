#!/bin/sh
# The app's role: owns its database, never superuser, never bypasses RLS (tenant isolation, Faz 1).
set -e
psql -v ON_ERROR_STOP=1 -v pw="$APP_DB_PASSWORD" --username "$POSTGRES_USER" --dbname postgres <<'SQL'
CREATE ROLE platform LOGIN NOSUPERUSER NOBYPASSRLS NOCREATEROLE PASSWORD :'pw';
CREATE DATABASE platform OWNER platform;
SQL
