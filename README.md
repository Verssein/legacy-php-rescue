# Legacy PHP Rescue

[![ci](https://github.com/Verssein/legacy-php-rescue/actions/workflows/ci.yml/badge.svg)](https://github.com/Verssein/legacy-php-rescue/actions/workflows/ci.yml)

A maintenance case study. A small procedural PHP application loses track of its stock when orders are retried,
and lets clerks do what only managers may do. This repository reproduces each defect, fixes it with a small
change and proves the fix, without rewriting the application.

The application, the company (Quillmoor Supply), the carrier (Larkspur Freight) and all data are invented. It
was written for this repository in a deliberately old style. It is not taken from a real system.

| Before: one form sent twice | After: the same two requests |
| --- | --- |
| ![Two identical orders](docs/screenshots/before-orders.png) | ![One order](docs/screenshots/after-orders.png) |

Once the application could be trusted, it got a second user: an AI agent.
[`mcp-server/`](mcp-server/README.md) lets one read stock and propose orders. Its token cannot place
them: a person does, signed in on the website.

## What was wrong and what changed

| Defect | Smallest change that fixes it | Red, then green |
| --- | --- | --- |
| A rejected order still takes stock, and two clerks can sell the same last unit | One transaction per order, stock rows locked in a fixed order | [`f1fb58e`](../../commit/f1fb58e) → [`ba1462a`](../../commit/ba1462a) |
| Resending a form creates a second order | A key per form, unique per user in the database | [`04cde3e`](../../commit/04cde3e) → [`c29917a`](../../commit/c29917a) |
| Any signed-in user can adjust stock with a direct request | Role check on the server | [`fa9672f`](../../commit/fa9672f) → [`eae9505`](../../commit/eae9505) |
| Negative or malformed quantities are accepted | Validation instead of `(int)` casts | [`7de9cc5`](../../commit/7de9cc5) → [`c559725`](../../commit/c559725) |
| Failures show file paths and answer 200 | One exception handler, a plain 500 page | [`280fbb0`](../../commit/280fbb0) → [`32b3ca6`](../../commit/32b3ca6) |
| After a database reset, a new order gets the shipment of an old one | A random key stored with the order, instead of the order number | [`df4a283`](../../commit/df4a283) → [`2ba3903`](../../commit/2ba3903) |

[`docs/DIAGNOSIS.md`](docs/DIAGNOSIS.md) has the steps to reproduce each one, with expected and observed values.

## Run it

You need Docker with Compose. Nothing else is installed on your machine.

```bash
docker compose up --build --detach --wait
docker compose exec app php bin/setup-db.php
```

Open <http://localhost:8080> and sign in as `demo-clerk` or `demo-manager`, password `demo-only`. These accounts
exist only in the local database that the second command creates. That command erases the database each time.

```bash
docker compose exec app composer test           # PHPUnit
docker compose exec app composer lint           # PSR-12
docker compose exec app composer analyse        # PHPStan, level 8
docker compose exec app bin/check-mutants.sh    # removes each safeguard; a test must fail
bin/smoke.sh                                    # the running stack, through Apache
docker compose down --volumes                   # remove everything
```

## Architecture

```mermaid
flowchart LR
    B[Browser] --> P["public/*.php<br>one file per page"]
    P --> I["includes/*.php<br>functions"]
    I --> D[(MariaDB)]
    I -- "REST, Idempotency-Key" --> C["mock-provider<br>fictional carrier"]
    G[AI agent] -- MCP --> M["mcp-server/<br>TypeScript"]
    M -- "REST, scoped token" --> P
```

- `public/` reads the request, checks permission and input, calls a function and prints HTML.
- `includes/` holds the functions. `orders.php` and `inventory.php` own the stock rules, `freight.php` the carrier.
- `db/schema.sql` is the original schema. `db/migrations/` holds the changes made to it.
- `tests/` sends real HTTP requests to the pages and checks a real MariaDB. Nothing inside the application is mocked.

The PHP application has no framework, no router and no runtime dependency, before or after. That is part of the exercise.

## Technical decisions

**Transaction and row locks, not an application-level lock.** `SELECT ... FOR UPDATE` makes the second order
wait and then read the current stock. Products are always locked in the same order, so two orders with several
lines cannot block each other.

**The database decides which copy of a form wins.** Checking "does this key exist?" before inserting has the same
race as the original bug. A unique index on `(user_id, attempt_key)` has none. A copy with the same contents gets
the original order back, and one with different contents gets a 409.

**A rejected attempt does not use up its key.** The key is stored in the same transaction as the order. If there is
not enough stock, both disappear, and the clerk can correct the form and send it again.

**Deadlocks are retried, and only deadlocks.** Several copies of a rejected attempt can deadlock on the unique
index. MariaDB undoes the losers completely, so up to five tries are safe.

**The carrier is called outside any transaction.** A slow carrier must not hold stock locks. A timeout does not say
whether the shipment was booked, so each try sends the same `Idempotency-Key`,
a random value stored with the order. Timeouts, 429 and 5xx are retried,
at most three tries. Other 4xx answers are not.

**Small pages stay as they are.** Classes, templates or a router could come later, on top of these tests. Mixing
them with the fixes would have made both harder to review.

| A clerk opening the manager's page | A shipment booked through the API |
| --- | --- |
| ![Request refused](docs/screenshots/after-forbidden.png) | ![Tracking code shown](docs/screenshots/shipment-booked.png) |

## Evidence

- **The tests can fail.** [`docs/evidence`](docs/evidence) has their output against the baseline. In CI,
  `bin/prove-history.sh` checks out every `test(red)` commit and the fix after it, and requires failed assertions in
  the first and a pass in the second.
- **The concurrency tests really overlap.** The test holds a row lock until the database reports every request as
  waiting. If they do not overlap, the test fails.
- **Each safeguard is needed.** `bin/check-mutants.sh` removes the most important ones, one at a time, and a test has to notice.
  The first run found a gap: removing `FOR UPDATE` broke nothing, because the deadlock retry hid it. Commit
  [`cdae8c1`](../../commit/cdae8c1) adds the missing test.

## How AI was used

An AI coding assistant did the hands-on work here, under a written brief from the repository owner.

| Who | What |
| --- | --- |
| Repository owner | Set the goal, the stack, the two core defects to include, the required kinds of test, the rule against rewriting, and the privacy limits |
| AI assistant | Wrote the baseline, the diagnosis, the tests, the fixes, the carrier integration, the API, the MCP server, the CI and this text. It also chose the other planted defects, ran everything and looked at the screenshots |
| Automated checks | Everything under "Evidence", on each push |
| Separate QA assistant | Tried the agent flow with a real client and model, playing the person. See [the report](mcp-server/README.md#tested-with-a-real-client) |

Commits carry the owner's identity because it is the owner's repository. They do not mean that the owner typed the
code.

To reproduce the verification locally, follow the steps in [the diagnosis guide](docs/DIAGNOSIS.md) and the
[MCP QA report](mcp-server/README.md#tested-with-a-real-client). The case study is independently reproducible;
the automated results and separate QA are the evidence for its claims.

### Found in review

The planted defects are not the only ones here. Review also found real mistakes in new code, and each one got a test
before its fix:

- The carrier integration reused keys after a database reset.
- Approval of an agent's order compared only the total, so two opposite price changes went unnoticed.
- An agent's token could create orders without the approval that the MCP server asks for.
- An agent that restarted after losing an answer could cause a second order.

## Limits

- The first five defects were planted. Finding defects in a large, undocumented system is harder than this repository shows.
- Stock adjustments have no form key. A manager who sends the same adjustment twice still applies it twice.
- Keys are kept for as long as the order exists. A busy system would need a retention rule.
- Two people can book the same shipment at the same time. The carrier's key prevents a second booking, but the
  application itself does not notice.
- There is no rate limit on sign-in, no HTTPS and no carrier authentication. This is a local demo, not a deployment.
- On a live database, the migrations would need a rollout plan. Here they run on an empty one.
