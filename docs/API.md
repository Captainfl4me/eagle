# HTTP Routes — API Reference

Every HTTP endpoint exposed by Eagle, with inputs, outputs, and comments. All routes are defined in `routes/web.php`.

> **Note**: Eagle is a server-rendered Blade application, not a JSON REST API. Most endpoints accept form-encoded input and return HTML pages or redirects. The exceptions are the MCP endpoint (`POST /mcp`, JSON-RPC) and the bank account statuses/accounts endpoints (JSON). See [MCP.md](MCP.md) for the MCP protocol reference.

---

## Table of Contents

- [Authentication](#authentication)
- [Dashboard](#dashboard)
- [Informational Pages](#informational-pages)
- [Profile](#profile)
- [MCP Tokens](#mcp-tokens)
- [Budgets](#budgets)
- [Reallocations](#reallocations)
- [Transactions](#transactions)
- [Planned Transactions](#planned-transactions)
- [Category Rules](#category-rules)
- [Bank Accounts](#bank-accounts)
- [MCP Endpoint](#mcp-endpoint)
- [Rate Limiting Summary](#rate-limiting-summary)

---

## Authentication

### `GET /login` — Show login form

**Auth**: guest only. **Returns**: HTML page (`login.blade.php`).

### `POST /login` — Authenticate

**Auth**: guest only. **Rate limit**: 5/min per username+IP (`throttle:login`).

**Input** (form-encoded):
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `username` | string | ✅ | The user's username |
| `password` | string | ✅ | The user's password |

**Output**: redirect to intended page (default `/`) on success; redirect back with errors on failure.

**Notes**:
- Session is regenerated on success (session fixation protection).
- Error message is generic: "The provided credentials do not match our records." (no user enumeration).

### `GET /register` — Show registration form

**Auth**: guest only. **Returns**: HTML page (`register.blade.php`).

### `POST /register` — Create account

**Auth**: guest only. **Rate limit**: 10/min per IP (`throttle:register`).

**Input** (form-encoded):
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `username` | string | ✅ | Unique username (max 255) |
| `password` | string | ✅ | Min 8 characters |
| `password_confirmation` | string | ✅ | Must match `password` |

**Output**: redirect to `/login` with success flash message.

**Notes**:
- There is no email field. The username is the sole identifier.
- The user is NOT auto-logged-in after registration.

### `POST /logout` — Log out

**Auth**: required. **Input**: none (CSRF token required).

**Output**: redirect to `/`.

**Notes**: invalidates the session and regenerates the CSRF token.

---

## Dashboard

### `GET /` — Dashboard (authenticated) or welcome page (guest)

**Auth**: optional (shows dashboard if logged in, welcome page otherwise).

**Query parameters**:
| Field | Type | Description |
|-------|------|-------------|
| `month` | string `Y-m` | Month to display (defaults to current month; malformed values are ignored) |

**Returns**: HTML page (`dashboard.blade.php` or `welcome.blade.php`).

**Page contents** (authenticated):
- Per-budget cards: envelope (running total at selected month), budgeted, realized, net-borrowed.
- Envelope chart (signed bars) + data-table alternative.
- Cash-flow chart (budgeted vs realized) + data-table alternative.
- Envelope-positivity alert banner for budgets with negative months.
- Totals row. Previous/next month navigation.

---

## Informational Pages

All informational routes are public (no authentication required).

### `GET /about` — About page

**Auth**: none. **Returns**: HTML page (`about.blade.php`).

Describes the application, its features, and open-source license (MIT). Displays the current app version from `config('app.version')`.

### `GET /legal` — Legal notices

**Auth**: none. **Returns**: HTML page (`legal.blade.php`).

Legal notices: editor identity and contact, self-hosting model (each user hosts their own instance), intellectual property (MIT license).

### `GET /privacy` — Privacy policy

**Auth**: none. **Returns**: HTML page (`privacy.blade.php`).

Privacy policy: explains the self-hosted data model (all data stays on the user's own instance, no telemetry), data stored locally, third-party services (optional woob bank sync), cookies (session only), and user rights.

---

## Profile

All profile routes require authentication (`auth` middleware).

### `GET /profile` — Show profile page

**Returns**: HTML page (`profile.blade.php`) with:
- Username display.
- Change password form.
- MCP token management (create, change scope, revoke).
- Bank accounts list with live sync status (polled every 2s via `/bank-accounts/statuses`).
- Link to add a bank account.

### `POST /profile/password` — Change password

**Input** (form-encoded):
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `current_password` | string | ✅ | Must match the current password |
| `new_password` | string | ✅ | Min 8 characters |
| `new_password_confirmation` | string | ✅ | Must match `new_password` |

**Output**: redirect to `/profile` with status message.

**Notes**:
- On success, all **other** browser sessions are logged out (`Auth::logoutOtherDevices`). The current session is kept.
- The `AuthenticateSession` middleware re-validates the session's password hash on every request, so stolen old sessions die immediately.

---

## MCP Tokens

All routes require authentication. Managed from the profile page.

### `POST /profile/mcp-tokens` — Create a token

**Input** (form-encoded):
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `name` | string | ✅ | Token name (max 255, e.g. "My AI assistant") |
| `scope` | string | ✅ | `read` or `full` |

**Output**: redirect to `/profile`. The plain-text token is flashed to the session and displayed **exactly once**.

**Notes**:
- Token format: `eagle_<48 random chars>`. Stored as SHA-256 hash.
- See [MCP.md](MCP.md) for what each scope allows.

### `PATCH /profile/mcp-tokens/{id}` — Change token scope

**Input** (form-encoded):
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `scope` | string | ✅ | `read` or `full` |

**Output**: redirect to `/profile` with status message.

### `DELETE /profile/mcp-tokens/{id}` — Revoke a token

**Output**: redirect to `/profile` with status message.

**Notes**: the token stops working immediately.

---

## Budgets

All routes require authentication. All budgets are owner-scoped (`where('user_id', Auth::id())`) — accessing another user's budget returns 404.

### `GET /budgets` — List budgets

**Returns**: HTML page (`budgets/index.blade.php`) with each budget's name, current envelope, and net-borrowed metric. Ordered by `created_at` descending.

### `GET /budgets/create` — Show create form

**Returns**: HTML page (`budgets/create.blade.php`).

### `POST /budgets` — Create a budget

**Input** (form-encoded):
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `name` | string | ✅ | Budget name (max 255) |
| `start_month` | string `Y-m` | ✅ | Starting month (HTML month input) |
| `start_amount` | number | ✅ | Initial envelope balance (≥ 0) |

**Output**: redirect to `/` with status message.

### `GET /budgets/{id}` — Budget details

**Query parameters**:
| Field | Type | Description |
|-------|------|-------------|
| `month` | string `Y-m` | Month to display (defaults to the most recent month with data, clamped to ≥ start month) |

**Returns**: HTML page (`budgets/show.blade.php`) with:
- Month navigation and the month's budgeted/realized amounts.
- Running envelope at the displayed month.
- Inline "Month details" form (pre-filled with the previous month's budgeted value).
- Reallocations for the displayed month (add/edit/delete).
- Reallocation source selector: all other budgets sorted by current net descending.
- Negative-months alert if the envelope dipped below zero.
- Link to the full reallocations list.

### `POST /budgets/{id}/month` — Update one month's budgeted amount

**Input** (form-encoded):
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `month` | string `Y-m-d` | ✅ | The month (first day, e.g. `2025-06-01`) |
| `budgeted_amount` | number | ✅ | Target amount (≥ 0) |

**Output**: redirect back to the budget details page for that month.

**Notes**:
- **Contiguity rule**: if the month is after the start month, the previous month must already exist.
- Creates the month record if it doesn't exist (`firstOrCreate`).
- Realized amount is NOT editable here — it's computed from transactions.

### `POST /budgets/{id}/months-range` — Update a range of months

**Input** (form-encoded):
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `from_month` | string `Y-m` | ✅ | First month of the range |
| `to_month` | string `Y-m` | ✅ | Last month of the range (≥ `from_month`) |
| `budgeted_amount` | number | ✅ | Amount to set for every month in the range (≥ 0) |

**Output**: redirect to the budget details page for `to_month`.

**Notes**:
- Maximum range: **120 months** per request.
- `from_month` cannot be before the budget's start month.
- Same contiguity rule: if the range doesn't start at the start month, the month right before the range must exist.

### `DELETE /budgets/{id}` — Delete a budget

**Output**: redirect to `/budgets` with status message.

**Notes**: cascades to months, transactions, and reallocations.

---

## Reallocations

All routes require authentication. Owner-scoped.

### `GET /budgets/{budget}/reallocations` — List all reallocations for a budget

**Returns**: HTML page (`reallocations/index.blade.php`) showing all reallocations (all months) where the budget is source or recipient, with edit/delete forms.

### `POST /budgets/{budget}/reallocations` — Create a reallocation

**Input** (form-encoded):
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `source_budget_id` | int | ✅ | Budget to borrow from (must be owned by the user, ≠ recipient) |
| `month` | string `Y-m` | ✅ | Month (submitted via hidden field = currently displayed month) |
| `amount` | number | ✅ | Amount (> 0) |

**Output**: redirect to the budget details page for that month.

**Notes**:
- The recipient is the budget in the URL path.
- **Unique per (recipient, source, month)** — duplicates are rejected (pre-check + unique index catch for race safety).
- No self-reallocation.

### `PATCH /budgets/{budget}/reallocations/{reallocation}` — Update a reallocation

**Input** (form-encoded):
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `amount` | number | ✅ | New amount (> 0) |
| `month` | string `Y-m` | ❌ | Used only for the redirect target (the month itself is immutable) |

**Output**: redirect to the budget details page.

**Notes**: only the **amount** can be edited. The month, source, and recipient are immutable. Returns 403 if the reallocation doesn't involve the budget in the URL.

### `DELETE /budgets/{budget}/reallocations/{reallocation}` — Delete a reallocation

**Input** (form-encoded):
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `month` | string `Y-m` | ❌ | Used only for the redirect target |

**Output**: redirect to the budget details page.

---

## Transactions

All routes require authentication. Owner-scoped (transactions belonging to the user's budgets or bank accounts). Only `completed` rows representing actual activity appear here; pending planned movements and plans linked to an existing actual transaction are managed on `/planned-transactions`. Manually confirmed planned rows appear once in their actual month with a `confirmed plan` badge. Actual rows linked to a plan carry a `linked plan` badge.

### `GET /transactions` — Monthly transaction list

**Query parameters**:
| Field | Type | Description |
|-------|------|-------------|
| `month` | string `Y-m` | Month to display (defaults to current month) |
| `filter` | string | `uncategorized` = only transactions without a budget |
| `budget` | int | Only transactions categorized into this budget (takes precedence over `filter`) |

**Returns**: HTML page (`transactions/index.blade.php`) with:
- Month navigation (previous/next).
- Net total for the month (credits − debits).
- Transaction rows in read mode by default, with disclosed editing.
- Add transaction dialog.
- "Synced" badge on bank-imported transactions.

### `POST /transactions` — Add a transaction

**Query parameters**: `month` (string `Y-m`) — the currently displayed month (used to validate the date is within it).

**Input** (form-encoded, error bag: `storeTransaction`):
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `budget_id` | int | ✅ | Budget to categorize into (must be owned by the user) |
| `date` | string `Y-m-d` | ✅ | Must be within the displayed month |
| `amount` | number | ✅ | Amount (≥ 0.01, always positive) |
| `description` | string | ❌ | Max 255 chars |

**Output**: redirect to `/transactions?month=...` with status message.

**Notes**:
- Manual transactions on this form are always completed debits (`is_credit = false`). Use `/planned-transactions` to plan a debit, credit, or refund, or MCP to create an immediate credit.
- The date must fall within the month shown in the query string.
- Pending planned rows cannot be updated or deleted through these ordinary routes; use the dedicated planning routes below.

### `PATCH /transactions/{transaction}` — Update a transaction

**Input** (form-encoded):
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `budget_id` | int \| null | ❌ | New budget, or null to uncategorize |
| `amount` | number | ✅ | New amount (≥ 0.01) |
| `description` | string \| null | ❌ | Max 255 chars |
| `filter` | string | ❌ | Carried by hidden input to preserve the list filter on redirect |
| `budget` | int | ❌ | Carried by hidden input to preserve the budget filter on redirect |

**Output**: redirect to `/transactions` (preserving month and filters).

**Notes**: the **date is immutable**. `is_credit` is not editable via this form (only via MCP).

### `DELETE /transactions/{transaction}` — Delete a transaction

**Input** (form-encoded): `filter`, `budget` (optional, for redirect preservation).

**Output**: redirect to `/transactions` (preserving month and filters).

**Notes**: deleting an actual transaction that is linked to a plan also deletes the linked plan through `matched_transaction_id` cascade. Deleting the plan separately keeps the actual transaction.

---

## Planned Transactions

All routes require authentication and are scoped to transactions categorized into the authenticated user's budgets. Pending rows are excluded from ordinary monthly activity and realized totals. Manual confirmation changes the same row; matching links the plan to an existing actual row and excludes the linked plan from activity totals so no duplicate is counted.

### `GET /planned-transactions` — Planning dashboard

**Query parameters**:
| Field | Type | Description |
|-------|------|-------------|
| `status` | string | `all`, `pending`, or `completed` (displayed as Confirmed) |
| `type` | string | `all`, `debit`, `credit`, or `refund` |
| `budget` | int | Only movements in this owned budget; foreign IDs return 404 |

**Returns**: HTML page (`planned-transactions/index.blade.php`) with the creation form, signed pending/confirmed summaries, filters, overdue highlighting, and separate pending/confirmed sections. Each overdue pending row lists available actual transactions from manual entry and bank sync with the same amount, category, and direction, dated on or after the planned date. Suggestions exclude actual rows already linked to another plan.

### `POST /planned-transactions` — Plan a movement

**Input** (form-encoded, error bag: `storePlannedTransaction`):
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `transaction_type` | string | ✅ | `debit`, `credit`, or `refund` |
| `description` | string \| null | ❌ | Max 255 chars |
| `amount` | number | ✅ | Positive amount (≥ 0.01) |
| `planned_date` | string `Y-m-d` | ✅ | Expected movement date; past dates are allowed and flagged overdue |
| `budget_id` | int | ✅ | Owned budget/category |
| `filter_status`, `filter_type`, `filter_budget` | string | ❌ | Hidden values used to preserve the current filtered view |

**Output**: redirect to `/planned-transactions` with a status message. The new row is `pending`, has `actual_date = null`, and does not affect realized totals.

### `PATCH /planned-transactions/{transaction}` — Edit a planned movement

**Input**: the same fields as creation, plus `actual_date` (required by the UI for a confirmed row) and hidden `transaction_id`/`filter_*` values. Error bag: `updatePlannedTransaction`.

**Output**: redirect to the preserved filtered planning view. For a confirmed row, `date` and `actual_date` stay synchronized; for a matched plan they always come from the linked actual row. For a pending row, `date` follows `planned_date` and `actual_date` remains null.

### `POST /planned-transactions/{transaction}/complete` — Confirm a movement

**Input** (error bag: `completePlannedTransaction`):
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `actual_date` | string `Y-m-d` | ✅ | Date the money actually moved (defaults to today in the UI) |
| `transaction_id`, `filter_*` | string | ❌ | Hidden context for error scoping and redirect preservation |

**Output**: redirect with a confirmation message. Only a pending row can be confirmed manually; the row becomes `completed`, `matched_transaction_id` stays null, and `date` is set to `actual_date` so it appears once in that month's activity and realized totals.

### `POST /planned-transactions/{transaction}/match` — Close with a suggested actual transaction

**Input** (error bag: `matchPlannedTransaction`):
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `matched_transaction_id` | int | ✅ | ID of an available actual transaction satisfying the suggestion criteria |
| `transaction_id`, `filter_*` | string | ❌ | Hidden context for error scoping and redirect preservation |

**Output**: redirect with a confirmation message. Only an overdue pending row can be matched. The plan becomes `completed`, copies the actual row's date into `actual_date` and `date`, and stores `matched_transaction_id`. The actual row is unchanged and remains the only row included in monthly activity and realized totals. Invalid, foreign, already-linked, or non-matching IDs return a validation error and leave the plan pending.

### `POST /planned-transactions/{transaction}/reopen` — Return to pending

**Input**: hidden `filter_*` values only.

**Output**: redirect with a status message. Only a confirmed row can be reopened. Its `actual_date` and `matched_transaction_id` are cleared and `date` returns to `planned_date`. An unmatched row leaves realized totals; for a matched plan, the independent actual transaction remains in activity and becomes available for matching again.

### `DELETE /planned-transactions/{transaction}` — Delete a planned movement

**Input**: hidden `filter_*` values only.

**Output**: redirect with a status message. Deleting an unmatched confirmed row also removes its contribution to realized totals. Deleting a matched plan keeps the linked actual transaction and its activity contribution.

---

## Category Rules

All routes require authentication. Owner-scoped. Managed at `/category-rules`.

### `GET /category-rules` — List rules + add form

**Returns**: HTML page (`category-rules/index.blade.php`) with all rules (in match order), the add form, and an "Apply rules" button.

### `POST /category-rules` — Create a rule

**Input** (form-encoded):
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `pattern` | string | ✅ | Substring to match (max 255, lowercased+trimmed on save, must contain a non-blank char, unique per user) |
| `budget_id` | int | ✅ | Target budget (must be owned by the user) |

**Output**: redirect to `/category-rules` with status message.

### `PATCH /category-rules/{rule}` — Update a rule

**Input**: same as create (`pattern` + `budget_id`, both required).

**Output**: redirect to `/category-rules`.

**Notes**: existing transactions keep their category.

### `DELETE /category-rules/{rule}` — Delete a rule

**Output**: redirect to `/category-rules`.

**Notes**: existing transactions keep their category.

### `POST /category-rules/apply` — Apply rules to uncategorized transactions

**Input**: none.

**Output**: redirect to `/category-rules` with "N transaction(s) newly categorized."

**Notes**: applies rules to existing **uncategorized synced** transactions only. Already-categorized and manual transactions are untouched.

---

## Bank Accounts

All routes require authentication. Owner-scoped. The account list lives on the **profile page**.

### `GET /bank-accounts/statuses` — JSON sync status feed

**Returns**: JSON polled by the profile page every 2s:
```json
{
  "accounts": [
    {
      "id": 3,
      "status": "running",
      "result": "12 operations checked · 3 new",
      "synced_at": "Jun 15, 2025 14:30",
      "claim_stale": false
    }
  ]
}
```

| Field | Type | Description |
|-------|------|-------------|
| `status` | string \| null | `queued`, `running`, `done`, `failed`, or `null` |
| `result` | string \| null | Live progress counter or final result/error message |
| `claim_stale` | bool | `true` if the claim looks abandoned (past `WOOB_CLAIM_TTL`) — the UI then offers an enabled retry |

### `GET /bank-accounts/create` — Show add-account form

**Returns**: HTML page (`bank-accounts/create.blade.php`) with:
- Backend dropdown (fed by `WoobClient::listModules()`; text input fallback when woob is missing).
- Credentials fields (login, password, adaptive module options from `config/woob_modules.php`, extra options behind an "Advanced" collapsible).
- "Check connection" button.
- "Import transactions since" date picker.

### `POST /bank-accounts/accounts` — Check connection & list accounts

**Rate limit**: 10/min per user+IP (`throttle:bank-sync`).

**Input** (form-encoded):
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `backend` | string | ✅ | woob module name (`^[A-Za-z0-9_]+$`) |
| `login` | string | ❌ | Bank login |
| `password` | string | ❌ | Bank password |
| `module_options` | object | ❌ | Adaptive options from `config/woob_modules.php`; they require login, password, or advanced options, required options are enforced and configured choices are validated |
| `extra_options` | string | ❌ | `key=value` lines (max 2000 chars) for module-specific options |

**Returns**: JSON — either the account list:
```json
{
  "accounts": [
    { "id": "12345@cragr", "account_id": "12345", "label": "Checking", "balance": 1250.50 }
  ]
}
```
or an error (HTTP 422): `{"error": "..."}` for Woob failures, or Laravel's `{"message": "...", "errors": {...}}` validation format (credentials redacted).

**Notes**:
- Credentials are used **only for this one call** — nothing is saved at this step.
- The user then ticks one or several accounts and submits the main form.

### `POST /bank-accounts` — Save bank account(s)

**Input** (form-encoded):
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `account_selection` | string | ✅ | JSON array `[{id, label}, ...]` of selected accounts (max 65535 chars) |
| `backend` | string | ✅ | woob module name |
| `login` | string | ❌ | Bank login |
| `password` | string | ❌ | Bank password |
| `module_options` | object | ❌ | Adaptive options from `config/woob_modules.php`; they require login, password, or advanced options, required options are enforced and configured choices are validated |
| `extra_options` | string | ❌ | `key=value` lines |
| `sync_since` | string `Y-m-d` | ❌ | Only import operations from this date on (empty = whole history) |

**Output**: redirect to `/profile` with "Added N bank account(s)." (skips duplicates).

**Notes**:
- One `bank_accounts` row is created per selected account. The name comes from the woob label (defaulting to the account id).
- Credentials are stored **encrypted** (`encrypted:array` cast). Null when none provided (host woob config fallback).
- Duplicates (same user + backend + account_id) are skipped.

### `GET /bank-accounts/{id}/edit` — Show rename form

**Returns**: HTML page (`bank-accounts/edit.blade.php`).

### `PATCH /bank-accounts/{id}` — Rename a bank account

**Input** (form-encoded):
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `name` | string | ✅ | New name (max 255) |

**Output**: redirect to `/profile`.

### `DELETE /bank-accounts/{id}` — Delete a bank account

**Output**: redirect to `/profile`.

**Notes**: synced transactions are **kept** (unlinked). Encrypted credentials are deleted.

### `POST /bank-accounts/{id}/sync` — Queue a sync

**Rate limit**: 10/min per user+IP (`throttle:bank-sync`).

**Output**: redirect to `/profile` with "Sync queued for '<name>'." or "A sync is already in progress..." if another sync holds the claim.

**Notes**:
- Uses the same atomic per-account claim as the CLI (`bank:sync`).
- The sync runs asynchronously via the `SyncBankAccount` job (DB queue). Progress is polled via `/bank-accounts/statuses`.

---

## MCP Endpoint

### `POST /mcp` — MCP JSON-RPC endpoint

**Auth**: bearer token (`Authorization: Bearer eagle_...`) via the `mcp.token` middleware. **CSRF-exempt**.

**Rate limit**: 60/min per token+IP, hard cap 120/min per IP (`throttle:mcp`).

**Input**: one JSON-RPC 2.0 message per request (batch not supported).

**Output**: JSON-RPC 2.0 response (`application/json`). Notifications (no `id`) get `202 Accepted` with an empty body.

**Notes**: see **[MCP.md](MCP.md)** for the full protocol and tool reference.

---

## Rate Limiting Summary

| Limiter | Limit | Key | Applies to |
|---------|-------|-----|-----------|
| `login` | 5/min | username + IP | `POST /login` |
| `register` | 10/min | IP | `POST /register` |
| `mcp` | 60/min per token+IP, 120/min per IP | token hash + IP | `POST /mcp` |
| `bank-sync` | 10/min | user ID + IP | `POST /bank-accounts/accounts`, `POST /bank-accounts/{id}/sync` |
| MCP bank sync tools | 10/min | user ID + IP | `sync_bank_account` MCP tool |

Exceeding a limit returns HTTP `429 Too Many Requests`.

---

## Security Notes

- **Owner scoping**: every resource query is filtered by `Auth::id()` (or the MCP token owner). Accessing another user's resource returns 404 (web) or a "not found" tool error (MCP) — no information leakage.
- **CSRF**: enabled for all browser routes (disabled in tests). The `/mcp` endpoint is exempt (bearer-token auth).
- **Security headers**: CSP, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy` on every response (`SecurityHeaders` middleware).
- **Session security**: `SESSION_SECURE_COOKIE=true` and `SESSION_ENCRYPT=true` are shipped enabled in `.env.example` (the config-level defaults are off). `AuthenticateSession` middleware invalidates stale sessions after a password change.
- **Trusted proxies**: `X-Forwarded-*` headers are only honored from IPs listed in `TRUSTED_PROXIES` (unset = trust no proxy).
- **Credentials**: bank credentials are encrypted at rest (AES-256-CBC via APP_KEY), never on the woob command line, and redacted from all error messages.
