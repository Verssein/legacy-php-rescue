#!/usr/bin/env bash
# Checks the running Docker Compose stack end to end: Apache, PHP, MariaDB and the fictional carrier.
set -euo pipefail

base=${1:-http://127.0.0.1:8080}
jar=$(mktemp)
trap 'rm -f "$jar"' EXIT

page() { curl -sS --fail-with-body -b "$jar" -c "$jar" "$base$1"; }
field() { grep -o "name=\"$1\" value=\"[^\"]*\"" | head -1 | sed 's/.*value="//; s/"$//'; }
send() { # path, form fields... prints "status location"
    local path=$1 pair data=()
    shift
    for pair in "$@"; do data+=(--data-urlencode "$pair"); done
    curl -sS -o /dev/null -b "$jar" -c "$jar" -w '%{http_code} %{redirect_url}' "${data[@]}" "$base$path"
}
expect() { # description, expected pattern, actual
    [[ $3 == $2 ]] || { echo "FAIL  $1: got '$3'"; exit 1; }
    echo "ok    $1"
}

csrf=$(page /login.php | field csrf)
expect "sign in" "303 */index.php" \
    "$(send /login.php "csrf=$csrf" "username=demo-clerk" "password=demo-only")"

form=$(page /order_new.php)
order=("csrf=$(field csrf <<<"$form")" "attempt_key=$(field attempt_key <<<"$form")"
    "customer_ref=SMOKE-1" "quantity[1]=2")
first=$(send /order_new.php "${order[@]}")
expect "place an order" "303 */order_view.php?id=*" "$first"
expect "resend it and get the same order" "$first" "$(send /order_new.php "${order[@]}")"
expect "clerk cannot adjust stock" "403 " \
    "$(send /stock_adjust.php "${order[0]}" "id=1" "delta=5" "reason=smoke")"

view=${first#*"$base"}
expect "book the shipment" "$first" "$(send /order_ship.php "${order[0]}" "id=${view##*=}")"
expect "tracking code is shown" "*LF-*" "$(page "$view")"
