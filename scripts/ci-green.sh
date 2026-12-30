#!/usr/bin/env bash
# The last commit with a green `make ci` or `make ci-full` (ADR-0019), kept in the local Git reference
# refs/ci/last-green: shared by every worktree, never pushed.
#   start    remembers the commit a `make ci` begins on
#   record   the run ended green: moves the reference to that commit
#   changed  prints the backend files changed since the last green run; without one in
#            this branch, since it left origin/main, which only takes green branches
# `record` refuses to move when the tree changed meanwhile: what ran is not what is there.
set -euo pipefail

ref=refs/ci/last-green
started=$(git rev-parse --git-dir)/ci-started-on
cd "$(git rev-parse --show-toplevel)"

clean() { [[ -z "$(git status --porcelain)" ]]; }

case "${1:-}" in
  start)
    if clean; then git rev-parse HEAD > "$started"; else echo none > "$started"; fi
    ;;
  record)
    if ! clean || [[ "$(cat "$started" 2>/dev/null)" != "$(git rev-parse HEAD)" ]]; then
      echo "ci-green: árvore com mudanças ou outro commit desde o início; último verde não registrado" >&2
      exit 0
    fi
    git update-ref "$ref" HEAD
    echo "ci-green: último make ci verde em $(git rev-parse --short HEAD)"
    ;;
  changed)
    base=$(git rev-parse --verify --quiet "$ref^{commit}" || true)
    if [[ -z "$base" ]] || ! git merge-base --is-ancestor "$base" HEAD; then
      base=$(git merge-base origin/main HEAD 2>/dev/null) \
        || { echo "ci-green: nenhum verde registrado nem origin/main nesta cópia; rode git fetch ou make ci-full" >&2; exit 1; }
    fi
    echo "ci-green: mudanças desde $(git rev-parse --short "$base")" >&2
    # Committed, uncommitted and new files.
    { git diff --name-only --no-renames --relative=backend "$base" -- backend
      git -C backend ls-files --others --exclude-standard; } | sort -u
    ;;
  *)
    echo "uso: ci-green.sh start|record|changed" >&2
    exit 2
    ;;
esac
