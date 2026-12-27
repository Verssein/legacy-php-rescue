#!/usr/bin/env bash
# For every "test(red)" commit: its tests must fail there and pass in the next commit, the fix.
# Needs the full git history and the same DB_* variables as the test suite.
set -euo pipefail

root=$(cd "$(dirname "$0")/.." && pwd)
vendor=${VENDOR_DIR:-$root/vendor}
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

run_at() { # commit, test files...
    local commit=$1 dir="$work/$1"
    shift
    mkdir -p "$dir"
    git -C "$root" archive "$commit" | tar -x -C "$dir"
    ln -s "$vendor" "$dir/vendor"
    (cd "$dir" && for file in "$@"; do vendor/bin/phpunit --colors=never "$file" || exit 1; done) >"$dir.log" 2>&1
}

mapfile -t history < <(git -C "$root" rev-list --reverse HEAD)
proved=0
for index in "${!history[@]}"; do
    red=${history[$index]}
    subject=$(git -C "$root" log -1 --format=%s "$red")
    [[ $subject == "test(red):"* ]] || continue
    fix=${history[$((index + 1))]}
    mapfile -t files < <(git -C "$root" diff-tree --no-commit-id --name-only -r "$red" -- 'tests/*Test.php')

    echo "$subject"
    if run_at "$red" "${files[@]}"; then
        echo "  ${red:0:8}  PASSED, but it should fail" && exit 1
    fi
    # A crash or a missing database is not a reproduction: only failed assertions count.
    if ! grep -q '^Tests: .*Failures: ' "$work/$red.log" || grep -q '^Tests: .*Errors: ' "$work/$red.log"; then
        cat "$work/$red.log" && exit 1
    fi
    echo "  ${red:0:8}  fails   $(grep '^Tests: ' "$work/$red.log")"
    if ! run_at "$fix" "${files[@]}"; then
        cat "$work/$fix.log" && exit 1
    fi
    echo "  ${fix:0:8}  passes  $(grep '^OK' "$work/$fix.log")"
    proved=$((proved + 1))
done

[[ $proved -gt 0 ]] || { echo "No test(red) commits found. Is this a shallow clone?"; exit 1; }
echo "$proved defects reproduced and fixed."
