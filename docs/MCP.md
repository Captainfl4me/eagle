# MCP Server — Tool Reference

Eagle ships a built-in [Model Context Protocol](https://modelcontextprotocol.io) server at `POST /mcp`. This document describes every tool in detail: inputs, outputs, and usage notes.

---

## Table of Contents

- [Getting Started](#getting-started)
- [Transport & Protocol](#transport--protocol)
- [Authentication](#authentication)
- [Rate Limiting](#rate-limiting)
- [Read Tools](#read-tools)
  - [list_budgets](#list_budgets)
  - [get_budget](#get_budget)
  - [list_transactions](#list_transactions)
  - [list_planned_transactions](#list_planned_transactions)
  - [list_reallocations](#list_reallocations)
  - [list_bank_accounts](#list_bank_accounts)
  - [list_category_rules](#list_category_rules)
- [Write Tools (full-control only)](#write-tools-full-control-only)
  - [create_budget](#create_budget)
  - [update_budget_month](#update_budget_month)
  - [create_transaction](#create_transaction)
  - [create_planned_transaction](#create_planned_transaction)
  - [complete_planned_transaction](#complete_planned_transaction)
  - [update_transaction](#update_transaction)
  - [delete_transaction](#delete_transaction)
  - [create_reallocation](#create_reallocation)
  - [delete_budget](#delete_budget)
  - [create_category_rule](#create_category_rule)
  - [update_category_rule](#update_category_rule)
  - [delete_category_rule](#delete_category_rule)
  - [apply_category_rules](#apply_category_rules)
  - [sync_bank_account](#sync_bank_account)
  - [rename_bank_account](#rename_bank_account)
  - [delete_bank_account](#delete_bank_account)
- [Error Handling](#error-handling)

---

## Getting Started

### 1. Create a token

On the **Profile** page (`/profile`), create an MCP token with a name and a permission:

| Scope | What the agent can do |
|-------|----------------------|
| **Read-only** (`read`) | List budgets, transactions, planned transactions and match suggestions, reallocations, bank accounts, category rules. Cannot modify anything. |
| **Full control** (`full`) | Everything read-only can do, plus create/edit/delete budgets, transactions, reallocations, category rules, create/complete planned transactions, and sync/rename/delete bank accounts. |

The plain-text token (format: `eagle_<48 random chars>`) is shown **exactly once** at creation. It is stored as a SHA-256 hash and can never be displayed again. You can change a token's scope or revoke it at any time on the same page.

### 2. Configure your agent

```json
{
  "mcpServers": {
    "eagle": {
      "url": "https://your-eagle-host/mcp",
      "headers": { "Authorization": "Bearer eagle_..." }
    }
  }
}
```

---

## Transport & Protocol

- **Endpoint**: `POST /mcp` (single endpoint, stateless).
- **Transport**: Streamable HTTP — every request gets a plain `application/json` response. No server-initiated streams.
- **Protocol**: JSON-RPC 2.0, protocol version `2025-06-18`.
- **Batch requests**: NOT supported (send one message per HTTP request).
- **Notifications** (no `id` field): acknowledged with `202 Accepted` and an empty body.
- **CSRF**: the endpoint is exempt from CSRF verification because MCP clients authenticate with a bearer token, not a browser session.

### Supported JSON-RPC methods

| Method | Description |
|--------|-------------|
| `initialize` | Handshake. Returns protocol version, server info (`name: "eagle"`), capabilities, and instructions. |
| `ping` | Health check. Returns an empty object. |
| `tools/list` | Returns all tool definitions with their JSON Schema `inputSchema`. |
| `tools/call` | Invoke a tool. Params: `{ "name": "...", "arguments": { ... } }`. |

### Example: initialize

```json
→ {
    "jsonrpc": "2.0",
    "id": 1,
    "method": "initialize",
    "params": {
      "protocolVersion": "2025-06-18",
      "capabilities": {},
      "clientInfo": { "name": "my-agent", "version": "1.0" }
    }
  }

← {
    "jsonrpc": "2.0",
    "id": 1,
    "result": {
      "protocolVersion": "2025-06-18",
      "capabilities": { "tools": { "listChanged": false } },
      "serverInfo": { "name": "eagle", "version": "1.0.0" },
      "instructions": "Personal budget tools for the authenticated Eagle user. ..."
    }
  }
```

### Example: tools/call

```json
→ {
    "jsonrpc": "2.0",
    "id": 2,
    "method": "tools/call",
    "params": {
      "name": "list_budgets",
      "arguments": {}
    }
  }

← {
    "jsonrpc": "2.0",
    "id": 2,
    "result": {
      "content": [{
        "type": "text",
        "text": "{\n  \"budgets\": [\n    {\n      \"id\": 1,\n      \"name\": \"Food\",\n      ...\n    }\n  ]\n}"
      }]
    }
  }
```

Tool results are returned as JSON-encoded text inside the `content[0].text` field (MCP convention). Money values preserve zero fractions (`500.0`, not `500`).

---

## Authentication

Every request must carry a bearer token:

```
Authorization: Bearer eagle_<token>
```

- The token is looked up by its SHA-256 hash in the `mcp_tokens` table.
- The `last_used_at` timestamp is updated on every successful authentication.
- Invalid or revoked tokens get a `401` with a JSON-RPC error (code `-32001`).
- **All tools are scoped to the token owner's data.** An agent can never access another user's budgets, transactions, etc.

---

## Rate Limiting

| Limit | Value | Key |
|-------|-------|-----|
| MCP endpoint (per token) | 60 req/min | token hash + IP |
| MCP endpoint (hard cap per IP) | 120 req/min | client IP |
| Bank sync tools | 10 req/min | user ID + IP |

Exceeding a limit returns HTTP `429 Too Many Requests`.

---

## Read Tools

Available to both **read-only** and **full-control** tokens.

---

### `list_budgets`

List all budgets of the authenticated user with their current envelope and net borrowed amount.

**Inputs**: none.

**Output**:
```json
{
  "budgets": [
    {
      "id": 1,
      "name": "Food",
      "start_month": "2025-01",
      "start_amount": 500.0,
      "envelope": 1250.50,
      "net_borrowed": -200.0
    }
  ]
}
```

| Field | Type | Description |
|-------|------|-------------|
| `id` | int | Budget ID (use this for other tools) |
| `name` | string | Budget name |
| `start_month` | string `Y-m` | First month of the budget |
| `start_amount` | float | Initial envelope balance |
| `envelope` | float | Current cumulative envelope (see FEATURES.md §3.2) |
| `net_borrowed` | float | Σ(out) − Σ(in) across all reallocations. Positive = net lender, negative = net borrower |

**Notes**:
- Budgets are ordered by `created_at` descending (newest first).
- The `envelope` is computed at the current month (or the latest month with data, if in the future).

---

### `get_budget`

Get full details of one budget: monthly budgeted/realized amounts with the running envelope, negative months, and reallocations.

**Inputs**:
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `budget_id` | int | ✅ | ID of one of your budgets |

**Output**:
```json
{
  "id": 1,
  "name": "Food",
  "start_month": "2025-01",
  "start_amount": 500.0,
  "envelope": 1250.50,
  "net_borrowed": -200.0,
  "negative_months": ["2025-03"],
  "months": [
    {
      "month": "2025-01",
      "budgeted_amount": 300.0,
      "realized_amount": 250.0,
      "envelope": 550.0
    }
  ],
  "reallocations_in": [
    {
      "id": 1,
      "month": "2025-03",
      "amount": 200.0,
      "recipient_budget_id": 1,
      "source_budget_id": 2
    }
  ],
  "reallocations_out": []
}
```

| Field | Type | Description |
|-------|------|-------------|
| `negative_months` | string[] `Y-m` | Months where the running envelope dipped below zero (empty = healthy) |
| `months[].budgeted_amount` | float | Target amount set for that month |
| `months[].realized_amount` | float | Computed from categorized completed transactions (debits − credits) |
| `months[].envelope` | float | Running cumulative total up to and including that month |
| `reallocations_in` | array | Reallocations where this budget is the **recipient** (money received) |
| `reallocations_out` | array | Reallocations where this budget is the **source** (money lent) |

**Notes**:
- Use this tool to understand the full financial state of a budget before making changes.
- `negative_months` tells you where the user needs to resolve a conflict with a reallocation.

---

### `list_transactions`

List one month of completed manual, bank-synced, and manually confirmed planned transactions, with optional filters. Pending planned movements and plans linked to an existing matched actual transaction are excluded so actual activity is never duplicated.

**Inputs**:
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `month` | string `Y-m` | ❌ | Month to list (defaults to current month) |
| `budget_id` | int | ❌ | Only transactions categorized into this budget |
| `uncategorized` | bool | ❌ | Only transactions without a budget (ignored when `budget_id` is provided) |

**Output**:
```json
{
  "month": "2025-06",
  "total": -145.50,
  "transactions": [
    {
      "id": 42,
      "budget_id": 1,
      "budget_name": "Food",
      "date": "2025-06-15",
      "status": "completed",
      "transaction_type": "debit",
      "planned_date": null,
      "actual_date": "2025-06-15",
      "amount": 85.50,
      "is_credit": false,
      "net_amount": -85.50,
      "description": "Supermarket",
      "bank_account_id": 3,
      "bank_account_name": "Checking",
      "synced": true
    }
  ]
}
```

| Field | Type | Description |
|-------|------|-------------|
| `total` | float | Net total of the month: Σ(credits) − Σ(debits) |
| `status` | string | `completed` for every returned row; pending plans are not exposed |
| `transaction_type` | string | `debit`, `credit`, or `refund` |
| `planned_date` | string `Y-m-d` \| null | Expected date for a confirmed plan; `null` for ordinary transactions |
| `actual_date` | string `Y-m-d` \| null | Actual movement date for a confirmed plan; normally equals `date` for ordinary transactions |
| `amount` | float | Always positive (absolute value) |
| `is_credit` | bool | `true` = credit/refund, `false` = debit |
| `net_amount` | float | Signed amount: `+amount` if credit, `−amount` if debit |
| `synced` | bool | `true` if imported from a bank account |
| `budget_id` | int \| null | `null` = uncategorized |

**Notes**:
- Transactions are ordered by date descending, then id descending.
- Pending planned movements are not returned and cannot be updated or deleted through the ordinary transaction tools. Use `list_planned_transactions`, `create_planned_transaction`, and `complete_planned_transaction`, or manage them on `/planned-transactions`.
- Manually confirmed planned movements are returned in their actual month with their planning metadata. Plans matched to an existing actual row are represented by that actual row only; use `list_planned_transactions` to inspect the link and planning metadata.
- Use `uncategorized: true` to find transactions that need categorization.
- The `total` is the net cash flow for the month — negative means more spent than received.

---

### `list_planned_transactions`

List pending and confirmed planned transactions, including overdue match suggestions and linked actual transactions.

**Inputs**:
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `status` | string | ❌ | `all`, `pending`, or `completed` (default: `all`) |
| `type` | string | ❌ | `all`, `debit`, `credit`, or `refund` (default: `all`) |
| `budget_id` | int | ❌ | Only plans categorized into this owned budget |

**Abbreviated output** (transaction objects also include every field documented for `list_transactions`):
```json
{
  "total": 1,
  "planned_transactions": [
    {
      "id": 42,
      "status": "pending",
      "transaction_type": "debit",
      "planned_date": "2025-06-10",
      "actual_date": null,
      "overdue": true,
      "matched_transaction_id": null,
      "matched_transaction": null,
      "matching_transactions": [
        {
          "id": 81,
          "description": "Actual rent",
          "date": "2025-06-12",
          "synced": false
        }
      ]
    }
  ]
}
```

Planned items otherwise use the same transaction fields as `list_transactions`. Actual items in `matched_transaction` and `matching_transactions` use that same serialization.

| Additional field | Type | Description |
|-------|------|-------------|
| `overdue` | bool | `true` only for a pending plan whose planned date is before today |
| `matched_transaction_id` | int \| null | Actual transaction linked to this plan |
| `matched_transaction` | object \| null | Serialized linked actual transaction |
| `matching_transactions` | array | Available suggestions; empty unless the plan is overdue and pending |

**Matching rules**:
- Both manual and bank-synced actual transactions are considered; no bank connection is required.
- The actual row must have the same budget/category, exact amount, and credit/debit direction (`is_credit`).
- Its date must be on or after the planned date.
- Ordinary actual rows only: rows with their own `planned_date` are not candidates.
- An actual row already linked to another plan is unavailable. Suggestions are ordered by actual date, then ID.
- Suggestions are computed at read time, so newly created or synchronized transactions appear without an automatic closure.

---

### `list_reallocations`

List reallocations (borrowing between your budgets), optionally filtered to one budget.

**Inputs**:
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `budget_id` | int | ❌ | Only reallocations involving this budget (as source or recipient) |

**Output**:
```json
{
  "reallocations": [
    {
      "id": 1,
      "month": "2025-03",
      "amount": 200.0,
      "recipient_budget_id": 1,
      "source_budget_id": 2
    }
  ]
}
```

**Notes**:
- Ordered by month ascending.
- Without `budget_id`, returns all reallocations where the user is involved (as owner of either the source or recipient budget).

---

### `list_bank_accounts`

List your existing bank accounts and their sync status. **Credentials are never returned.**

**Inputs**: none.

**Output**:
```json
{
  "bank_accounts": [
    {
      "id": 3,
      "name": "Checking",
      "backend": "cragr",
      "account_id": "12345678",
      "sync_status": "done",
      "sync_result": "imported 5, already known 12 (of 17)",
      "sync_since": "2025-01-01",
      "last_synced_at": "2025-06-15 14:30:00"
    }
  ]
}
```

| Field | Type | Description |
|-------|------|-------------|
| `sync_status` | string \| null | `queued`, `running`, `done`, `failed`, or `null` (never synced) |
| `sync_result` | string \| null | Human-readable progress or result message |
| `sync_since` | string `Y-m-d` \| null | Only import operations from this date on |
| `last_synced_at` | string \| null | Timestamp of the last successful sync |

**Notes**:
- Bank accounts cannot be **created** through MCP (credentials must be entered via the web UI). They can be synced, renamed, and deleted with a full-control token.

---

### `list_category_rules`

List your automatic transaction categorization rules in match order.

**Inputs**: none.

**Output**:
```json
{
  "category_rules": [
    {
      "id": 1,
      "pattern": "supermarket",
      "budget_id": 1,
      "budget_name": "Food"
    }
  ]
}
```

**Notes**:
- Rules are evaluated in creation order (lowest `id` first) — the first match wins.
- Matching is case-insensitive substring on the transaction description.
- Patterns are stored lowercased and trimmed.

---

## Write Tools (full-control only)

All write tools require a **full-control** token. Read-only tokens get a tool error: `"Tool '<name>' requires a full-control token; this token is read-only."`

---

### `create_budget`

Create a new budget.

**Inputs**:
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `name` | string | ✅ | Budget name (max 255 chars) |
| `start_month` | string `Y-m` | ✅ | Starting month (e.g. `"2025-01"`) |
| `start_amount` | number | ✅ | Initial envelope balance (≥ 0, max 9999999999999.99) |

**Output**:
```json
{
  "id": 5,
  "name": "Vacation",
  "start_month": "2025-06",
  "start_amount": 1000.0
}
```

**Notes**:
- The `start_amount` is the initial envelope offset — it should stay non-negative.
- After creation, use `update_budget_month` to set budgeted amounts for each month.

---

### `update_budget_month`

Set the budgeted amount of one month (creates the month record if needed). Realized is computed from categorized completed transactions and **cannot be set directly**.

**Inputs**:
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `budget_id` | int | ✅ | ID of one of your budgets |
| `month` | string `Y-m` | ✅ | Month to update (e.g. `"2025-06"`) |
| `budgeted_amount` | number | ✅ | Target amount (≥ 0) |

**Output**:
```json
{
  "budget_id": 1,
  "month": "2025-06",
  "budgeted_amount": 400.0,
  "realized_amount": 250.0,
  "envelope": 1100.0
}
```

**Notes**:
- **Contiguity rule**: when updating a month after the start month, the previous month must already exist. Error: `"Previous month 2025-05 must be created first."`
- The `envelope` in the output is the running cumulative total at that month — useful to verify the impact of the change.

---

### `create_transaction`

Record a debit or credit categorized against one of your budgets.

**Inputs**:
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `budget_id` | int | ✅ | Budget to categorize into |
| `date` | string `Y-m-d` | ✅ | Transaction date (must be a valid calendar date) |
| `amount` | number | ✅ | Amount (> 0, always positive) |
| `description` | string | ❌ | Optional description (max 255 chars) |
| `is_credit` | bool | ❌ | `true` for a credit/refund, `false` for a debit (default: `false`) |

**Output**: the serialized transaction (same shape as `list_transactions` items).

**Notes**:
- `amount` is always positive; use `is_credit` to indicate direction.
- The transaction is created as an ordinary `completed` row with `planned_date = null` and `actual_date = date`; it immediately affects the budget's realized amount and envelope.
- Its `transaction_type` is `credit` when `is_credit` is true, otherwise `debit`. Use `create_planned_transaction` for future-dated planning and the distinct `refund` type, or manage plans on `/planned-transactions`.
- The date **cannot be changed** afterwards through MCP (immutable, like reallocation months).

---

### `create_planned_transaction`

Create a pending planned debit, credit, or refund. It does not affect monthly activity or realized totals until completed.

**Inputs**:
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `budget_id` | int | ✅ | Owned budget/category |
| `planned_date` | string `Y-m-d` | ✅ | Expected movement date; past dates are allowed and become overdue |
| `amount` | number | ✅ | Positive amount (> 0, max 9999999999999.99) |
| `transaction_type` | string | ✅ | `debit`, `credit`, or `refund` |
| `description` | string \| null | ❌ | Optional description (max 255 chars) |

**Output**: the serialized planned transaction, using the shape documented for `list_planned_transactions`. New rows have `status = pending`, `actual_date = null`, `matched_transaction_id = null`, and `date = planned_date`.

**Notes**:
- Debits use `is_credit = false`; credits and refunds use `true`.
- Creation never matches or closes the plan automatically. Read `list_planned_transactions` later to get current suggestions.

---

### `complete_planned_transaction`

Complete a pending planned transaction either manually with an actual date or by linking an available matching actual transaction.

**Inputs**:
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `transaction_id` | int | ✅ | ID of one of your pending planned transactions |
| `actual_date` | string `Y-m-d` | ❌ | Manual actual date; mutually exclusive with `matched_transaction_id` |
| `matched_transaction_id` | int | ❌ | Available suggested actual transaction ID; mutually exclusive with `actual_date` |

Exactly one of `actual_date` and `matched_transaction_id` must be provided.

**Output**: the completed serialized planned transaction.

**Notes**:
- Manual completion sets `status = completed`, stores `actual_date`, synchronizes `date`, and leaves `matched_transaction_id = null`. The plan row then appears once in ordinary transaction reads and realized totals.
- Matching is allowed only for an overdue pending plan and enforces the same rules as `list_planned_transactions`. It copies the actual row's date and sets `matched_transaction_id`; the actual row is unchanged and remains the only activity row counted.
- Invalid, foreign, already-linked, or non-matching actual IDs return a tool error and leave the plan pending.
- Completing an already completed plan returns a tool error.

---

### `update_transaction`

Update a transaction's amount, description, credit flag, or budget. Set `budget_id` to `null` to uncategorize it. **The date is immutable.**

**Inputs**:
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `transaction_id` | int | ✅ | ID of one of your transactions |
| `budget_id` | int \| null | ❌ | New budget, or `null` to uncategorize |
| `amount` | number | ❌ | New amount (> 0) |
| `description` | string \| null | ❌ | New description, or `null` to clear |
| `is_credit` | bool | ❌ | New credit flag |

**Output**: the updated serialized transaction.

**Notes**:
- Provide at least one field to update, otherwise: `"Provide at least one field to update."`
- Only the fields you pass are changed; others keep their current values.
- Pending planned transaction IDs and plans linked to an existing actual row are not found by this tool. Manually confirmed planned rows can be edited, but their status and planned/actual dates remain managed through the planning workflow. The independent actual row linked to a plan can be edited here.
- Changing `is_credit` synchronizes `transaction_type` to `credit` or `debit`; an unchanged refund keeps its distinct `refund` type.

---

### `delete_transaction`

Delete a transaction.

**Inputs**:
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `transaction_id` | int | ✅ | ID of one of your transactions |

**Output**:
```json
{ "deleted": true, "id": 42 }
```

**Notes**:
- Deleting a completed transaction immediately changes the budget's realized amount and envelope. Pending planned rows and plans linked to an existing actual row are not accessible through this tool. Deleting an independent actual row that has a linked plan also deletes that plan through the foreign-key cascade; deleting only the plan on `/planned-transactions` keeps the actual row.

---

### `create_reallocation`

Move money from one of your budgets (source) to another (recipient) for a given month.

**Inputs**:
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `recipient_budget_id` | int | ✅ | Budget receiving the money |
| `source_budget_id` | int | ✅ | Budget the money is taken from |
| `month` | string `Y-m` | ✅ | Month the reallocation applies to |
| `amount` | number | ✅ | Amount to move (> 0) |

**Output**:
```json
{
  "id": 7,
  "recipient_budget_id": 1,
  "source_budget_id": 2,
  "month": "2025-06",
  "amount": 200.0
}
```

**Notes**:
- **No self-reallocation**: source and recipient must be different budgets.
- **Unique per (recipient, source, month)**: creating a duplicate returns an error. Delete the existing one first.
- The reallocation affects both budgets' envelopes **from that month onward** (cumulative).
- The month **cannot be changed** afterwards. To correct a wrong month, delete and recreate.
- Amounts are **never repaid** — this is a permanent move between envelopes.
- Use this to resolve negative envelope months (see `get_budget` → `negative_months`).

---

### `delete_budget`

Delete a budget with its months, transactions, and reallocations.

**Inputs**:
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `budget_id` | int | ✅ | ID of one of your budgets |

**Output**:
```json
{ "deleted": true, "id": 5 }
```

**Notes**:
- **Destructive and irreversible.** All months, reallocations involving this budget, and **all transactions categorized into it — manual and bank-synced alike — are deleted** (via cascade). Only synced transactions that were uncategorized or categorized into *other* budgets survive.

---

### `create_category_rule`

Create a case-insensitive name rule that categorizes matching synced transactions into one of your budgets.

**Inputs**:
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `pattern` | string | ✅ | Substring to match in transaction descriptions (max 255 chars, lowercased+trimmed on save) |
| `budget_id` | int | ✅ | Budget to categorize matching transactions into |

**Output**:
```json
{
  "id": 3,
  "pattern": "supermarket",
  "budget_id": 1,
  "budget_name": "Food"
}
```

**Notes**:
- The pattern must be **unique per user** (case-insensitive).
- The pattern must contain at least one non-blank character.
- Rules are evaluated in creation order — the first match wins.
- New rules apply to **future** imports. Use `apply_category_rules` to categorize existing uncategorized transactions.

---

### `update_category_rule`

Change a category rule's pattern or target budget. Existing transactions keep their category.

**Inputs**:
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `category_rule_id` | int | ✅ | ID of one of your category rules |
| `pattern` | string | ✅ | New pattern |
| `budget_id` | int | ✅ | New target budget |

**Output**: the updated serialized category rule.

**Notes**:
- Both `pattern` and `budget_id` are required (full replace, not partial update).
- Changing a rule does **not** re-categorize existing transactions. Use `apply_category_rules` if needed (but note it only touches uncategorized transactions).

---

### `delete_category_rule`

Delete a category rule without changing existing transactions.

**Inputs**:
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `category_rule_id` | int | ✅ | ID of one of your category rules |

**Output**:
```json
{ "deleted": true, "id": 3 }
```

---

### `apply_category_rules`

Apply your rules to existing uncategorized bank-synced transactions. Already-categorized transactions are not changed.

**Inputs**: none.

**Output**:
```json
{ "categorized": 7 }
```

| Field | Type | Description |
|-------|------|-------------|
| `categorized` | int | Number of transactions newly categorized |

**Notes**:
- Only **uncategorized synced** transactions are considered (manual transactions and already-categorized ones are untouched).
- Rules are applied in creation order — first match wins.
- Useful after creating new rules or after importing transactions that didn't match any rule at import time.

---

### `sync_bank_account`

Queue a woob sync for an existing bank account.

**Inputs**:
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `bank_account_id` | int | ✅ | ID of one of your bank accounts |

**Output**:
```json
{
  "queued": true,
  "bank_account": {
    "id": 3,
    "name": "Checking",
    "backend": "cragr",
    "account_id": "12345678",
    "sync_status": "queued",
    "sync_result": null,
    "sync_since": "2025-01-01",
    "last_synced_at": "2025-06-15 14:30:00"
  }
}
```

**Notes**:
- The sync runs **asynchronously** in a background job. Poll `list_bank_accounts` to check progress (`sync_status` → `running` → `done`/`failed`, `sync_result` has the live counter).
- **Rate-limited**: 10 attempts/min per user+IP.
- Only one sync per account can run at a time. If one is already in progress: `"A sync is already in progress for this bank account (...)"`.
- Requires Woob in the runtime environment (included in the official Docker image). Bank accounts must have been created via the web UI first (MCP cannot create them).

---

### `rename_bank_account`

Rename an existing bank account without changing its credentials.

**Inputs**:
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `bank_account_id` | int | ✅ | ID of one of your bank accounts |
| `name` | string | ✅ | New name (max 255 chars) |

**Output**: the updated serialized bank account.

---

### `delete_bank_account`

Delete an existing bank account. Its synced transactions are **kept** but unlinked.

**Inputs**:
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `bank_account_id` | int | ✅ | ID of one of your bank accounts |

**Output**:
```json
{ "deleted": true, "id": 3 }
```

**Notes**:
- Synced transactions are **not deleted** — their `bank_account_id` is set to `null` (`nullOnDelete`). Categorized ones remain visible via their budget; uncategorized ones stay in the database but are no longer matched by owner-scoped queries.
- The encrypted credentials are deleted with the account.

---

## Error Handling

### JSON-RPC errors (protocol level)

Returned when the request itself is malformed:

| Code | Meaning |
|------|---------|
| `-32700` | Parse error (invalid JSON body) — HTTP 400 |
| `-32600` | Invalid Request (missing/wrong `method`, batch not supported, wrong `jsonrpc` version) — HTTP 400 |
| `-32601` | Method not found |
| `-32602` | Invalid params (unknown tool, missing `name`, `arguments` not an object) |
| `-32001` | Authentication failed (missing/invalid/revoked token) — HTTP 401 |

### Tool errors (application level)

Returned inside a successful JSON-RPC response when the tool call itself fails:

```json
{
  "jsonrpc": "2.0",
  "id": 2,
  "result": {
    "content": [{ "type": "text", "text": "Budget 99 not found." }],
    "isError": true
  }
}
```

Common tool errors:

| Error | Cause |
|-------|-------|
| `"Budget {id} not found."` | Invalid or foreign `budget_id` |
| `"Transaction {id} not found."` | Invalid or foreign `transaction_id` for ordinary transaction tools |
| `"Planned transaction {id} not found."` | Invalid or foreign `transaction_id` for planned transaction tools |
| `"Bank account {id} not found."` | Invalid or foreign `bank_account_id` |
| `"Category rule {id} not found."` | Invalid or foreign `category_rule_id` |
| `"Argument '{key}' must be ..."` | Validation failure on an input |
| `"Tool '{name}' requires a full-control token..."` | Write tool called with a read-only token |
| `"Previous month {Y-m} must be created first."` | Contiguity rule violation |
| `"A reallocation from this source already exists for that month..."` | Duplicate reallocation |
| `"Cannot reallocate within the same budget."` | Self-reallocation attempt |
| `"A category rule with this pattern already exists."` | Duplicate pattern |
| `"Provide exactly one of 'actual_date' or 'matched_transaction_id'."` | Planned completion input is missing or ambiguous |
| `"Only a pending planned transaction can be completed."` | Planned completion transition is invalid |
| `"The selected transaction is not an available match for this planned transaction."` | Match criteria, ownership, or availability check failed |
| `"Too many bank sync attempts. Please retry later."` | Bank sync rate limit exceeded |
| `"A sync is already in progress for this bank account..."` | Concurrent sync attempt |

All IDs are **owner-scoped**: referencing another user's resource returns "not found" (no information leakage).
