# MCP server: an agent that cannot order on its own

This server lets an AI agent work with the shop: look up stock, read orders and place orders. It is written on the
assumption that the model will sooner or later be tricked, for example by text inside an order it reads. So no
protection here depends on the model behaving well.

```mermaid
sequenceDiagram
    participant M as Model
    participant C as MCP client
    participant S as This server
    participant A as PHP application
    M->>S: prepare_order(reference, lines)
    S->>A: read products
    S-->>M: plan_id, total
    M->>S: place_order(plan_id)
    S->>C: question built from the stored plan
    Note over C: The person reads and answers.<br>The model is not involved.
    C->>S: approved
    S->>A: POST order, Idempotency-Key = plan_id
    A-->>S: order number
    S-->>M: order number
```

## Tools

| Tool | Token scope | Effect |
| --- | --- | --- |
| `search_products` | read | None |
| `get_order` | read | None |
| `prepare_order` | order | Checks stock and prices and stores a plan for ten minutes. No order yet |
| `place_order` | order | Asks the person, then places exactly that plan |

There is no tool for adjusting stock, because the agent does not need one.

## What can go wrong, and what stops it

| Risk | What stops it |
| --- | --- |
| Injected text tells the model to order something | A person has to approve. The question shows the stored plan with prices from the database, not the model's description |
| Injected text imitates part of the question | Data stays on one line, without invisible characters, in quotes |
| The model says "already approved" | Tool arguments cannot approve. An answer counts only with the signed state of the question about the same plan |
| The client cannot ask a person | Nothing is placed |
| The model repeats a call, or the network loses an answer | The plan is the idempotency key, so the application returns the same order |
| The price changes between approval and order | The application compares the total inside its transaction and refuses |
| A token is used for more than it should be | Its scope is checked by the application on every call. This server also hides the tools |
| Nobody knows afterwards who approved what | The approval is logged before the order is sent. If that fails, nothing is sent |

Each row except the price one has an end-to-end test in [`test/orders.test.ts`](test/orders.test.ts). The price
check is in `tests/ApiTest.php`. The injection test plays a model that obeys everything it reads, so its result does
not depend on how one model behaves on one day.

## Run it

Start the application first, as described in the [main README](../README.md). Then point an MCP client at this server:

```json
{
  "mcpServers": {
    "quillmoor-shop": {
      "command": "docker",
      "args": ["compose", "-f", "/path/to/legacy-php-rescue/compose.yaml", "run", "--rm", "-T", "mcp"]
    }
  }
}
```

Tests and checks:

```bash
docker compose run --rm mcp npm run typecheck
docker compose exec app php bin/setup-db.php && docker compose run --rm mcp npm test
docker compose exec app php bin/setup-db.php && docker compose run --rm mcp ./check-mutants.sh
```

| Variable | Meaning |
| --- | --- |
| `SHOP_URL` | Address of the PHP application |
| `SHOP_TOKEN` | API token. It decides which tools exist |
| `AUDIT_LOG` | File for the audit log. Standard error if not set |

## Decisions

**The rules stay in PHP.** This server never touches the database. Stock, prices, retries and permissions have one
owner, and the agent gets the same treatment as a clerk with a browser.

**Prepare, then place.** With a single tool, a repeated call would look like a new order. A plan gives the intention an
identity before anything happens, and fixes what the person approves.

**Both protocol generations.** Since revision 2026-07-28, a server asks by returning the question and being called
again. Before that, it asked during the call. The handler is written the new way and the SDK translates for older
clients. The tests run both.

## Limits

- Approval is as good as the client that shows it. A client that answers for the person defeats it.
- Someone who approves without reading is not protected. The question is short for that reason.
- Plans live in memory. If the server restarts right after an answer was lost, the plan is gone, and preparing the order
  again could duplicate it. The person would see a second question.
- It was tested with the official SDK client, in both protocol generations. It has not been tested with a commercial
  AI application or a real model.
- It runs locally over standard input and output. Remote access would need OAuth and one token per person.
