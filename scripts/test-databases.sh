#!/usr/bin/env bash
# One test database per process for the parallel mutation run (D-089): creates the
# missing odonto_test_1..N as copies of odonto_test (same owner, extensions, grants and
# RLS policies) and migrates all of them. It never removes a database.
# The tests keep connecting as odonto_app, which cannot create databases.
# Usage: DC="docker compose …" scripts/test-databases.sh <N>
set -euo pipefail

: "${DC:?DC must hold the docker compose command}"
count=${1:?number of databases}
[[ "$count" =~ ^[1-9][0-9]?$ ]] || { echo "test-databases: número de bancos inválido: $count" >&2; exit 2; }

# Superuser on the socket of the container, like docker/postgres/init. The grants on the
# database itself are not copied from the template.
$DC exec -T -e COUNT="$count" postgres sh -eu <<'SH'
base=$ODONTO_DB_TEST_DATABASE
run() { psql -qtAX -v ON_ERROR_STOP=1 --username postgres --dbname postgres "$@"; }
i=1
while [ "$i" -le "$COUNT" ]; do
  db="${base}_$i"
  if [ -z "$(run -c "SELECT 1 FROM pg_database WHERE datname = '$db'")" ]; then
    run -c "CREATE DATABASE \"$db\" OWNER odonto_migrator TEMPLATE \"$base\""
    echo "  test-databases: $db criado"
  fi
  run -c "REVOKE ALL ON DATABASE \"$db\" FROM PUBLIC" \
      -c "GRANT CONNECT, TEMPORARY ON DATABASE \"$db\" TO odonto_migrator, odonto_app, odonto_backoffice, odonto_system" \
      -c "GRANT CREATE ON DATABASE \"$db\" TO odonto_migrator"
  i=$((i + 1))
done
SH

# The database suites migrate their own database when they start (tests/TestCase.php), the
# test-only tables included. One container, one process per database.
$DC run --rm -T -e COUNT="$count" app sh -eu <<'SH'
pids=
i=1
while [ "$i" -le "$COUNT" ]; do
  TEST_TOKEN=$i php vendor/bin/pest --do-not-cache-result tests/Integration/DatabaseEnvironmentTest.php > "/tmp/test-database-$i.log" 2>&1 &
  pids="$pids $!"
  i=$((i + 1))
done
i=1
failed=0
for pid in $pids; do
  wait "$pid" || { echo "test-databases: odonto_test_$i falhou" >&2; cat "/tmp/test-database-$i.log" >&2; failed=1; }
  i=$((i + 1))
done
exit "$failed"
SH

echo "  test-databases: ${count} banco(s) de teste migrado(s)"
