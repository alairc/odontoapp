#!/bin/sh
# Runs once, on an empty data directory, as the PostgreSQL superuser.
# Creates the database roles of ADR-0004 §4, the main and test databases,
# and the extensions of ADR-0001 §4 in both databases.
set -eu

: "${ODONTO_DB_DATABASE:?}" "${ODONTO_DB_TEST_DATABASE:?}"
: "${ODONTO_MIGRATOR_PASSWORD:?}" "${ODONTO_APP_PASSWORD:?}"
: "${ODONTO_BACKOFFICE_PASSWORD:?}" "${ODONTO_SYSTEM_PASSWORD:?}"

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname postgres \
  -v migrator_pw="$ODONTO_MIGRATOR_PASSWORD" \
  -v app_pw="$ODONTO_APP_PASSWORD" \
  -v backoffice_pw="$ODONTO_BACKOFFICE_PASSWORD" \
  -v system_pw="$ODONTO_SYSTEM_PASSWORD" <<'SQL'
-- Owner of every table (DDL only, used by migrations).
CREATE ROLE odonto_migrator LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS PASSWORD :'migrator_pw';
-- API and application queues: RLS applies (not owner, no BYPASSRLS).
CREATE ROLE odonto_app LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS PASSWORD :'app_pw';
-- Backoffice requests: grants only on non-clinical schemas (ADR-0016).
CREATE ROLE odonto_backoffice LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS PASSWORD :'backoffice_pw';
-- Cross-account scheduled jobs listed in config/system-jobs.php.
CREATE ROLE odonto_system LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE BYPASSRLS PASSWORD :'system_pw';
SQL

for db in "$ODONTO_DB_DATABASE" "$ODONTO_DB_TEST_DATABASE"; do
  psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname postgres \
    -c "CREATE DATABASE \"$db\" OWNER odonto_migrator ENCODING 'UTF8' TEMPLATE template0"

  psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$db" <<SQL
REVOKE ALL ON DATABASE "$db" FROM PUBLIC;
GRANT CONNECT, TEMPORARY ON DATABASE "$db" TO odonto_migrator, odonto_app, odonto_backoffice, odonto_system;
GRANT CREATE ON DATABASE "$db" TO odonto_migrator;

-- public schema: only the migrator creates objects; extensions live here.
ALTER SCHEMA public OWNER TO odonto_migrator;
REVOKE ALL ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO odonto_app, odonto_backoffice, odonto_system;

CREATE EXTENSION IF NOT EXISTS citext WITH SCHEMA public;
CREATE EXTENSION IF NOT EXISTS unaccent WITH SCHEMA public;
CREATE EXTENSION IF NOT EXISTS pg_trgm WITH SCHEMA public;
SQL
done
