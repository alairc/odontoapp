#!/bin/sh
# Every required rule (RN) has at least one test whose name starts with its ID (ADR-0003 §3).
#
# Usage: check-rn-coverage.sh [--strict] [required-list] [tests-dir]
#   --strict      exit 1 when a required rule has no test (CI mode)
#   required-list default: scripts/rn-required.txt
#   tests-dir     default: backend/tests
#
# A test covers RN-AGE-010 when its name starts with "RN-AGE-010:", in it(), test() or describe().
# Runs inside the backend container (make rn-coverage): POSIX sh, BusyBox grep.

set -eu

strict=0
if [ "${1:-}" = "--strict" ]; then
    strict=1
    shift
fi

required="${1:-scripts/rn-required.txt}"
tests="${2:-backend/tests}"

if [ ! -f "$required" ]; then
    echo "rn-coverage: lista não encontrada: $required" >&2
    exit 2
fi

if [ ! -d "$tests" ]; then
    echo "rn-coverage: diretório de testes não encontrado: $tests" >&2
    exit 2
fi

# All test sources in one file, searched once per rule.
corpus=$(mktemp)
trap 'rm -f "$corpus"' EXIT
find "$tests" -type f -name '*.php' -exec cat {} + > "$corpus"

total=0
missing=0
invalid=0

# Blank lines and comments (#) are ignored; anything after the ID on a line is a free note.
ids=$(sed -e 's/#.*//' -e 's/^[[:space:]]*//' -e 's/[[:space:]].*$//' "$required" | grep -v '^$' || true)

for id in $ids; do
    if ! printf '%s\n' "$id" | grep -qE '^[A-Z]+(-[A-Z]+)*-[0-9]+$'; then
        echo "rn-coverage: ID inválido em $required: $id" >&2
        invalid=$((invalid + 1))
        continue
    fi

    total=$((total + 1))
    pattern="(it|test|describe)\\([[:space:]]*[\"']${id}:"

    if ! grep -qE "$pattern" "$corpus"; then
        echo "SEM TESTE  $id"
        missing=$((missing + 1))
    fi
done

echo "rn-coverage: $total RN(s) obrigatória(s), $missing sem teste, $invalid ID(s) inválido(s)."

if [ "$invalid" -gt 0 ]; then
    exit 2
fi

if [ "$strict" -eq 1 ] && [ "$missing" -gt 0 ]; then
    exit 1
fi

exit 0
