#!/usr/bin/env bash
# Removes one safeguard at a time from a copy of the project. The tests must notice every time.
set -euo pipefail

root=$(cd "$(dirname "$0")/.." && pwd)
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

mutant() { # description, file, sed expression, test
    local dir="$work/copy"
    rm -rf "$dir" && mkdir "$dir"
    cp -r "$root"/{bin,db,includes,mock-provider,public,tests,phpunit.xml.dist} "$dir"
    ln -s "$root/vendor" "$dir/vendor"
    sed -i -E "$3" "$dir/$2"
    if cmp -s "$root/$2" "$dir/$2"; then
        echo "NOT APPLIED  $1" && exit 1
    fi
    if (cd "$dir" && vendor/bin/phpunit --colors=never "tests/$4.php") >"$work/log" 2>&1; then
        echo "SURVIVED     $1" && exit 1
    fi
    # "Never overlapped" is a real finding too: a request that should have waited for a lock did not.
    grep -qE '^Tests: .*Failures: |requests never overlapped' "$work/log" || { cat "$work/log"; exit 1; }
    echo "caught       $1  ($4)"
}

mutant "read stock without a row lock" includes/orders.php 's/ FOR UPDATE//' OrderAtomicityTest
mutant "commit a rejected order" includes/orders.php 's/\$db->commit\(\) : \$db->rollback\(\)/$db->commit() : $db->commit()/' OrderAtomicityTest
mutant "drop the unique attempt key" db/migrations/001_order_attempts.sql 's/UNIQUE KEY/KEY/' OrderRetryTest
mutant "ignore changed contents on a reused key" includes/orders.php "s/\\\$order\['attempt_hash'\] !== \\\$attemptHash/false/" OrderRetryTest
mutant "do not retry after a deadlock" includes/orders.php 's/\$try === 5/true/' OrderRetryTest
mutant "let any signed-in user adjust stock" public/stock_adjust.php "s/require_role\('manager'\)/require_login()/" StockPermissionTest
mutant "allow negative quantities" includes/validation.php 's/parse_int\(\$value, 0,/parse_int($value, -10000,/;s/\$quantity > 0/$quantity !== 0/' InputValidationTest
mutant "allow adjustments below zero" includes/inventory.php 's/ AND stock \+ \? >= 0/ AND ? IS NOT NULL/' InputValidationTest
mutant "new carrier key on every try" includes/freight.php 's/^( +)\$idempotencyKey$/\1"$idempotencyKey-$try"/' FreightTest
mutant "use the order number as the carrier key" includes/orders.php 's/bin2hex\(random_bytes\(16\)\)/$orderId/' FreightTest
mutant "retry shipments the carrier rejected" includes/freight.php 's/\$status < 500/$status < 400/' FreightTest
mutant "let a read token propose orders" includes/api.php "s/\\\$scope !== 'read' &&/false \&\&/" ProposalTest
mutant "ignore a changed price" includes/orders.php 's/if \(\$expectedPrices !== null/if (false/' ProposalTest
mutant "let anybody decide" includes/proposals.php 's/WHERE id = \? AND user_id = \?/WHERE id = ? AND ? IS NOT NULL/' ProposalTest
mutant "ignore the expiry when deciding" includes/proposals.php "s/IF\(status = 'pending' AND expires_at <= NOW\(\), 'expired', status\)/status/" ProposalTest
mutant "forget equal proposals" includes/proposals.php 's/if \(\$existing !== null\)/if (false)/' ProposalTest
mutant "do not queue equal proposals" includes/proposals.php 's/FROM users WHERE id = \? FOR UPDATE/FROM users WHERE id = ?/' ProposalTest
mutant "decide without locking the proposal" includes/proposals.php 's/AND user_id = \? FOR UPDATE/AND user_id = ?/' ProposalTest
