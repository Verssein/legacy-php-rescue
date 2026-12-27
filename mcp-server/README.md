# MCP server: an agent that can only ask

This server lets an AI agent work with the shop: look up stock, read orders and propose new ones. It is written on the
assumption that the model will sooner or later be tricked, for example by text inside an order it reads. So no
protection depends on the model behaving well, and none depends on this server either.

```mermaid
sequenceDiagram
    participant M as Agent
    participant S as MCP server
    participant A as PHP application
    actor P as Person
    M->>S: propose_order(reference, lines)
    S->>A: POST proposal (agent's token)
    A-->>M: proposal_id, total, approval_url
    M->>P: "Please approve this"
    P->>A: signs in, sees the stored proposal, approves
    A->>A: checks prices and stock, creates the order
    M->>S: get_proposal(proposal_id)
    A-->>M: approved, order number
```

![The page where a person decides](../docs/screenshots/proposal.png)

## The security boundary

The boundary is the PHP application, not the MCP server. An agent that gets hold of its token and calls the HTTP API
directly can do exactly what it can do through MCP: read, and propose. There is no endpoint that turns a token into
an order. Placing one takes a session that starts with the person's password.

| The caller has | It can |
| --- | --- |
| A `read` token | Read products, orders and its person's proposals |
| A `propose` token | The same, and propose orders |
| The person's signed-in session | Approve or decline that person's proposals |

This was not so at first. An earlier version asked for approval through MCP, and its token could create orders. Anyone
with the token could skip the question. Review caught it, and
[`docs/evidence/8-agent-token-before.txt`](../docs/evidence/8-agent-token-before.txt) shows the failing test.

## What can go wrong, and what stops it

| Risk | What stops it | Test |
| --- | --- | --- |
| Injected text tells the agent to order something | The agent cannot order, with its tools or around them | `orders.test.ts`, `AgentAccessTest` |
| Injected text imitates part of the page | It stays on one line, escaped, in quotes, without invisible characters | `ProposalTest` |
| The agent describes the order wrongly | The page shows the stored proposal, with prices from the database | `ProposalTest` |
| A price changes before the approval, even if the total stays the same | Every price is compared inside the order's transaction | `ProposalTest` |
| An answer is lost and the agent or this server restarts | Equal contents within 30 minutes are the same proposal, also after the decision | `orders.test.ts`, `ProposalTest` |
| The agent asks again after a no | It gets the declined proposal back, not a new question | `orders.test.ts`, `ProposalTest` |
| Somebody approves and declines at the same moment | The proposal's row is locked while it is decided | `ProposalTest` |
| Nobody knows afterwards who approved what | The proposal keeps the person, the decision, its time and the order | |

## Tools

| Tool | Token | Effect |
| --- | --- | --- |
| `search_products` | read | None |
| `get_order` | read | None |
| `propose_order` | propose | Stores a proposal for 30 minutes. No order, no stock movement |
| `get_proposal` | propose | None |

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

Ask it to order something, open <http://localhost:8080/proposals.php>, sign in as `demo-clerk` and decide.

```bash
docker compose run --rm mcp npm run typecheck
docker compose exec app php bin/setup-db.php && docker compose run --rm mcp npm test
```

`SHOP_URL` is the address of the application, and `SHOP_TOKEN` the token, which decides which tools exist.

## Tested with a real client

On 27 December 2026, commit `f67950a` was tried on macOS with a real AI coding client and a real model, with
this server as its only tool. This is the tester's report. It is not repeated in CI.

| Step | Result |
| --- | --- |
| The agent proposes two orders | No orders, stock unchanged |
| The $25.50 proposal is approved on the website | Order #1, stock from 120 to 118 |
| The $18.90 proposal is declined | No order, stock stays at 25 |
| Client and server restart, and the agent repeats both proposals | Same proposal ids, no duplicates |
| The database is checked at the end | Exactly one order |

The tester was a separate QA assistant, which also played the person in a separate browser. The repository owner did
not make these decisions.

## Decisions

**Approval happens on the website, not in the MCP client.** MCP has its own way to ask the person, called elicitation.
But then the server has to believe the client, and the token still has to be able to order. A page behind a password
needs neither, and it works with every client.

**The proposal is in the database.** The server keeps nothing between calls, so it can restart at any time.

**The rules stay in PHP.** Approving a proposal runs the same order code as the form.

## Limits

- An agent that also controls the browser where the person is signed in can press the button. Use separate ones.
- Two equal orders within 30 minutes need different customer references. After 30 minutes, an equal proposal is a new
  one, so an agent that repeats itself later causes a second question, though never an order by itself.
- Someone who approves without reading is not protected.
- One manual session with one model is a check that the pieces fit, not a measure of how models behave. The automated
  tests use the official SDK client, in both protocol generations, and no model.
- It runs locally over standard input and output. Remote access would need OAuth and one token per person.
