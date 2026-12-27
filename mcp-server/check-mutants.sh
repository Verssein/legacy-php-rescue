#!/usr/bin/env bash
# Removes one protection at a time from a copy of the server. The tests must notice every time.
set -euo pipefail

root=$(cd "$(dirname "$0")" && pwd)
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

mutant() { # description, file, sed expression
    rm -rf "$work/copy" && mkdir "$work/copy"
    cp -r "$root"/{src,test,package.json} "$work/copy"
    ln -s "$root/node_modules" "$work/copy/node_modules"
    sed -i -E "$3" "$work/copy/$2"
    if cmp -s "$root/$2" "$work/copy/$2"; then
        echo "NOT APPLIED  $1" && exit 1
    fi
    if (cd "$work/copy" && npm test) >"$work/log" 2>&1; then
        echo "SURVIVED     $1" && exit 1
    fi
    # Other tests must still pass: a server that does not even start proves nothing.
    grep -qE 'pass [1-9]' "$work/log" || { cat "$work/log"; exit 1; }
    echo "caught       $1"
    grep '✖' "$work/log" | grep -v 'failing tests' | sed -E 's/ \([0-9.]+ms\)//; s/^/               /' | sort -u
}

mutant "accept an answer to a question nobody asked" src/server.ts 's/!asked \|\| //'
mutant "treat any submitted form as approval" src/server.ts "s/\?\.approve !== true/ === undefined/"
mutant "keep a declined plan alive" src/server.ts 's/plans\.discard\(plan\.id\);//'
mutant "new key on every placement" src/server.ts "s/placeOrder\(plan\.id,/placeOrder(randomBytes(16).toString('hex'),/"
mutant "forget the approval after a lost answer" src/server.ts 's/plan\.approved = true;//'
mutant "do not record the approval first" src/server.ts "s/if \(!plan\.approved\) audit\('order_approved'.*//"
mutant "let text add lines to the question" src/approval.ts "s/return text\.replace.*/return text;/"
mutant "offer write tools to a read token" src/server.ts "s/if \(session\.scope !== 'order'\) return server;//"
mutant "ignore plan expiry" src/plans.ts 's/ && plan\.expiresAt > this\.#now\(\)//'

# Control: without a change the same tests pass, so the failures above came from the changes.
(cd "$root" && npm test) >"$work/log" 2>&1 || { cat "$work/log"; exit 1; }
echo "unchanged    all tests pass"
