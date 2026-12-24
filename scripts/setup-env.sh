#!/usr/bin/env bash
# Creates .env from .env.example (if missing) and fills every empty secret
# with a random value. Never overwrites a value that is already set.
set -euo pipefail

cd "$(dirname "$0")/.."

[[ -f .env ]] || cp .env.example .env

rand() { head -c 48 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 32; }

fill() {
  local key=$1 value=$2
  # A key added to .env.example after the .env was created is appended empty first.
  grep -qE "^${key}=" .env || echo "${key}=" >> .env
  if grep -qE "^${key}=$" .env; then
    sed -i "s|^${key}=$|${key}=${value}|" .env
    echo "  ${key} gerado"
  fi
}

fill APP_KEY "base64:$(head -c 32 /dev/urandom | base64)"
# Key of the backoffice TOTP secrets, apart from APP_KEY (RN-BKO-015).
fill BACKOFFICE_TOTP_KEY "base64:$(head -c 32 /dev/urandom | base64)"
for key in POSTGRES_PASSWORD DB_PASSWORD DB_MIGRATOR_PASSWORD DB_BACKOFFICE_PASSWORD DB_SYSTEM_PASSWORD; do
  fill "$key" "$(rand)"
done
