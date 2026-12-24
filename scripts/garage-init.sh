#!/usr/bin/env bash
# Prepares the local Garage (ADR-0017): one-node layout, the application key and
# the private buckets (development and tests). Safe to run again: each step is
# skipped when already done. Called by `make up`, with the Compose command in DC.
set -euo pipefail

: "${DC:?DC must hold the docker compose command}"

g() { $DC exec -T -e RUST_LOG=warn garage /garage "$@"; }

# The key the backend uses, as Compose resolved it (.env or the default).
env_of_garage() {
  $DC config --format json garage | grep -o "\"$1\": *\"[^\"]*\"" | head -n 1 | sed 's/.*: *"\(.*\)"/\1/'
}
key_id=$(env_of_garage S3_ACCESS_KEY_ID)
secret=$(env_of_garage S3_SECRET_ACCESS_KEY)
[[ -n "$key_id" && -n "$secret" ]] || { echo "garage-init: chave S3 não encontrada no Compose" >&2; exit 1; }

if g layout show | grep -qE 'Current cluster layout version: 0\b'; then
  node=$(g node id -q | cut -d@ -f1)
  g layout assign -z local -c 1G "$node" >/dev/null
  g layout apply --version 1 >/dev/null
  echo "  garage: layout aplicado"
fi

if ! g key info "$key_id" >/dev/null 2>&1; then
  g key import --yes -n odonto "$key_id" "$secret" >/dev/null
  echo "  garage: chave da aplicação importada"
fi

for bucket in odonto-files odonto-files-test; do
  if ! g bucket info "$bucket" >/dev/null 2>&1; then
    g bucket create "$bucket" >/dev/null
    echo "  garage: bucket $bucket criado"
  fi
  g bucket allow --read --write --owner "$bucket" --key "$key_id" >/dev/null
done
