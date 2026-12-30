# Features — Detailed Documentation

This document describes each feature of Eagle in depth: the data model, the calculation formulas, and the business rules. For the HTTP endpoints, see [API.md](API.md). For the MCP tools, see [MCP.md](MCP.md).

---

## 1. Authentication & Users

### Data model

The `users` table identifies users by **`username`** (unique string, max 255), NOT `email` or `name` (Laravel default). There is no email field.

| Column | Type | Notes |
|--------|------|-------|
| `id` | PK | |
| `username` | string(255) | **Unique.** The login identifier |
| `password` | string | Hashed (bcrypt, `BCRYPT_ROUNDS=12` in dev, 4 in tests) |
| `remember_token` | string nullable | |
| `created_at`, `updated_at` | timestamp | |

### Registration

- Validates `username` (required, max:255, unique:users) + `password` (min:8, confirmed).
- Rate-limited: **10 attempts/min per IP** (`register` limiter).
- On success, redirects to login with a flash message. The user is NOT auto-logged-in.

### Login

- Uses `Auth::attempt(['username', 'password'])` — session-based.
- Rate-limited: **5 attempts/min per username+IP** (`login` limiter). Keyed on the submitted username + client IP so an attacker cannot lock out other accounts by spraying passwords.
- On success, the session is regenerated and the user is redirected to the intended page (default `/`).

### Password change

- Requires the current password (verified with `Hash::check`).
- New password: min 8 chars + confirmation.
- On change, `Auth::logoutOtherDevices()` is called. The `AuthenticateSession` middleware (registered in `bootstrap/app.php`) re-validates the session's recorded password hash on every request — sessions opened before the change are immediately signed out.

### Logout

- Invalidates the session and regenerates the CSRF token.

---

## 2. Budgets

### Data model

`budgets` table:

| Column | Type | Notes |
|--------|------|-------|
| `id` | PK | |
| `user_id` | FK → users.id | Owner (cascade delete) |
| `name` | string(255) | |
| `start_month` | date | First month of the budget (stored as `Y-m-01`) |
| `start_amount` | decimal(15,2) | Initial envelope balance (≥ 0) |
| `created_at`, `updated_at` | timestamp | |

`budget_months` table:

| Column | Type | Notes |
|--------|------|-------|
| `id` | PK | |
| `budget_id` | FK → budgets.id | Cascade delete |
| `month` | date | The month (stored as `Y-m-01`, no day component) |
| `budgeted_amount` | decimal(15,2) | Target amount for the month (≥ 0) |
| `created_at`, `updated_at` | timestamp | |

**Note:** `realized_amount` was originally a stored column on `budget_months` but was **dropped** (migration `2026_12_18_000002`). Realized amounts are now computed on the fly from transactions — see §5.

### Business rules

- A budget is owned by exactly one user (`User hasMany Budget` / `Budget belongsTo User`).
- Months are keyed by `month` (a date with no time component). The starting month is the first month with a budgeted amount.
- **Contiguity rule**: when creating a month after the start month, the previous month must already exist. You cannot skip months.
- **Range updates**: a single request can update at most **120 months** (`MAX_RANGE_MONTHS` in `BudgetController`). The range cannot start before the budget's start month.
- **Pre-fill**: when the displayed month has no stored record, the form pre-fills the budgeted amount with the most recent previous month's value (always editable); with no previous month it pre-fills 0; a stored value for the month takes precedence.
- Deleting a budget cascades to its months, transactions, and reallocations (via foreign keys).

---

## 3. The Envelope Model (core calculation)

All money metrics are computed on the fly in `app/Services/BudgetCalculator.php`. **Nothing is stored** — no running totals, no balances. This avoids desynchronization between stored data and computed metrics.

### 3.1 Realized amount (per month)

Realized amounts are computed from the **completed** transactions categorized into the budget:

```
realized(month) = Σ(completed debits) − Σ(completed credits)
```

- **Debits** (`is_credit = false`) count **positively** (money spent).
- **Credits** (`is_credit = true`, refunds/income) count **negatively** (money coming back).
- Pending planned movements are excluded until the user confirms them. Manual confirmation synchronizes `date` with `actual_date`, so the movement is realized in the actual month, not merely the planned month.
- A planned row matched to an existing actual transaction is also excluded through `matched_transaction_id`; the linked actual row remains in the calculation, preventing double counting.
- Months without completed transactions have a realized amount of `0`.

Implemented in `BudgetCalculator::realizedByMonth()` — returns a map `Y-m => float`.

### 3.2 Envelope at month M (cumulative running total)

```
S(M) = start_amount
     + Σ(months m ≤ M: budgeted(m) − realized(m))
     + Σ(reallocations r ≤ M where recipient=B: +r.amount)
     − Σ(reallocations r ≤ M where source=B:      +r.amount)
```

Implemented in `BudgetCalculator::tailTotal($budget, $month)`.

Because the computation is cumulative, editing any month — including pre-start months — changes the running total of every subsequent month.

**Worked example**:

Budget `B`: `start_amount = 1000`.

| Month | budgeted | realized | S(M) without reallocation |
|-------|----------|----------|---------------------------|
| Jan   | 300      | 200      | 1000 + (300−200) = **1100** |
| Feb   | 400      | 500      | 1100 + (400−500) = **1000** |

At Feb, `B` reallocates **200** from budget `A` into `B`:

- `B` from Feb onward: Feb `S = 1000 + 200 = 1200` (and every later month is +200).
- `A` from Feb onward: each later month is −200.

### 3.3 Envelope-positivity alert

For every budget, `S(M)` is evaluated month by month (`BudgetCalculator::negativeMonths()`). **If `S(M) < 0` for any month, the envelope went negative.**

- An alert banner is displayed on the dashboard and on the budget details page listing the affected budget(s) and the negative months.
- A dip below zero means a budget has not been properly represented (in real life budgets are always positive): it signals that a reallocation was performed but not yet reported by the user.
- The conflict is resolved by adding a reallocation (which raises `S` for the recipient from that month onward). The alert clears once all months are non-negative again.

### 3.4 Net borrowed (aggregate metric)

Per budget `B`, across **all** reallocations (month-independent):

```
net_borrowed(B) = Σ(all: reallocation_out by B) − Σ(all: reallocation_in by B)
```

- **Positive** ⇒ net lender (you lent more than you borrowed).
- **Negative** ⇒ net borrower (you borrowed more than you lent).

This is a single figure shown on the budget details page and the dashboard. It is **independent** of the per-month envelope math — it describes the user's borrowing behaviour, not the envelope balance.

Implemented in `BudgetCalculator::netBorrowed()`.

---

## 4. Reallocations (borrowing between budgets)

### Data model

`reallocations` table:

| Column | Type | Notes |
|--------|------|-------|
| `id` | PK | |
| `recipient_budget_id` | FK → budgets.id | Budget being funded |
| `source_budget_id` | FK → budgets.id | Budget borrowed from |
| `month` | date | The specific month (stored as `Y-m-01`) |
| `amount` | decimal(15,2) | **> 0.** Never repaid |
| `created_at`, `updated_at` | timestamp | |

Unique constraint: `unique(recipient_budget_id, source_budget_id, month)`.

### Business rules

- **Month-specific & cumulative**: a reallocation applies to a single month and affects both budgets from that month onward (the running partial sum includes `reallocation_in − reallocation_out`).
- **Unique**: one row per `(recipient, source, month)`; stacked rows are not allowed (rows are not summed). The store/update actions reject duplicates — both with a pre-check and by catching the `UniqueConstraintViolationException` (race-safe).
- **Month is immutable** after creation. Correcting a wrong month means deleting the reallocation and recreating it. Only the amount can be edited.
- **No self-reallocation**: `source_budget_id ≠ recipient_budget_id`.
- **No source restriction**: any budget can be a source, even one with a negative net. The selector on the budget details page lists all other budgets sorted by current net descending (negatives/zero not hidden).
- **Ownership**: source and recipient must both be owned by the authenticated user (sharing not yet implemented).
- **Never repaid**: amounts are never repaid. The reallocation is a permanent move of money between envelopes.
- Raw monthly data (`budgeted`/`realized`) is **never mutated** by a reallocation. Metrics are computed, so no desynchronization.

### UI behaviour

- The budget details page lists only the reallocations of the **month currently displayed**.
- The per-budget reallocations list page (`/budgets/{budget}/reallocations`) shows all months.
- When creating a reallocation from the budget details page, its month is always the month currently displayed on that page (no month input in the form; a hidden field submits it).

---

## 5. Transactions

### Data model

`transactions` table:

| Column | Type | Notes |
|--------|------|-------|
| `id` | PK | |
| `budget_id` | FK → budgets.id nullable | Category (null = uncategorized) |
| `bank_account_id` | FK → bank_accounts.id nullable | Set for synced transactions |
| `external_id` | string nullable | woob operation id (dedup key with bank_account_id) |
| `date` | date | Effective activity date: `actual_date` for confirmed plans, `planned_date` while pending, or the ordinary transaction date |
| `planned_date` | date nullable | Expected date; non-null identifies a planned movement |
| `actual_date` | date nullable | Date the money actually moved; null while pending |
| `matched_transaction_id` | FK → transactions.id nullable, unique | Actual transaction linked to a matched plan; cascade deletes the plan if the actual row is deleted |
| `status` | string | `pending` or `completed` (default for ordinary/synced rows) |
| `transaction_type` | string | `debit`, `credit`, or `refund` |
| `amount` | decimal(15,2) | Always **> 0** (absolute value) |
| `is_credit` | boolean | `true` = credit/refund, `false` = debit (default) |
| `description` | string(255) nullable | |
| `created_at`, `updated_at` | timestamp | |

Unique constraints: `unique(bank_account_id, external_id)` prevents duplicate imports; `unique(matched_transaction_id)` allows one actual transaction to be linked to at most one plan (multiple `NULL` values remain allowed).

### Business rules

- A transaction is categorized against one of the user's existing budgets (the budget acts as the category). `budget_id` can be `null` (uncategorized).
- `amount` is always stored as an **absolute positive value**; the `is_credit` flag carries the direction.
- The **net amount** of a transaction is: `is_credit ? +amount : −amount`.
- **Date is immutable** on the ordinary monthly form (like reallocation months). Amount, description, budget, and `is_credit` can be edited. The dedicated planning form can change a planned movement's expected date and, once confirmed, its actual date.
- Ordinary manual, bank-synced, and MCP-created transactions default to `status = completed`, `planned_date = null`, and `actual_date = date`. Their type is derived from `is_credit` unless explicitly supplied.
- A planned movement starts as `pending`: `date = planned_date`, `actual_date = null`, and it is excluded from monthly activity, MCP transaction reads, and realized calculations.
- Manually confirming a planned movement sets `status = completed`, stores the user-supplied `actual_date`, and synchronizes `date` to that actual date. The same database row then appears in monthly activity and realized calculations once; no second transaction is created.
- For an overdue pending plan, `PlannedTransactionMatcher` suggests ordinary completed actual transactions from **both manual entry and bank sync**. Candidates must have the same `budget_id`, exact decimal `amount`, and `is_credit` direction, have `date >= planned_date`, have no `planned_date` of their own, and not already be linked to another plan. Bank sync does not close plans automatically; newly imported rows become suggestions on the next planning-page or MCP read once they satisfy these rules.
- Matching sets the plan to `completed`, copies the actual row's date into `actual_date` and `date`, and stores `matched_transaction_id`. The actual row is unchanged. The completed scope excludes rows with a non-null `matched_transaction_id`, so monthly activity, MCP ordinary transaction reads, and realized calculations include the actual operation only once.
- Reopening an unmatched confirmed movement restores `status = pending`, clears `actual_date`, restores `date = planned_date`, and removes it from realized calculations. Reopening a matched plan also clears `matched_transaction_id` but keeps the independent actual row in activity; the actual row becomes available as a suggestion again.
- Deleting a matched plan keeps the actual transaction. Deleting the actual transaction cascades to its linked plan. Editing a matched plan keeps its actual date synchronized with the linked actual row.
- `debit` movements have a negative signed tracking amount; `credit` and `refund` movements have a positive one. For budget realized spending, the existing convention remains debits positive and credits/refunds negative.
- A transaction's budget must belong to the authenticated user.
- Deleting a budget cascades to its transactions (manual **and** synced ones categorized into it). Deleting a bank account **keeps** its synced transactions in the database and sets their `bank_account_id` to `null` (`nullOnDelete`). Categorized transactions remain visible via their budget; uncategorized ones are no longer matched by owner-scoped queries (they stay in the database but disappear from the UI).
- Categorized completed transactions drive realized amounts and computed metrics; they never mutate stored budgeted amounts.

### Monthly list page (`/transactions`)

- Shows one month at a time (`?month=YYYY-MM`, defaults to current month), with previous/next month navigation.
- Filters: `?filter=uncategorized` (only transactions without a budget), `?budget=ID` (only one budget — takes precedence over the uncategorized filter).
- Shows the month **net total**: `Σ(credits) − Σ(debits)`.
- Rows use read mode by default and disclose editing on demand (progressive disclosure).
- Synced transactions carry a "synced" badge.
- Only completed rows that represent actual activity are listed. A manually confirmed planned row carries a "confirmed plan" link back to the planning page; pending rows and plans linked to an existing actual row never appear here. An actual row linked to a plan carries a "linked plan" badge.

### Planned transaction page (`/planned-transactions`)

- The creation form offers **Debit**, **Credit**, and **Refund** radio cards, an optional description, a positive amount, an expected date (tomorrow by default), and one of the user's budgets.
- Pending and confirmed movements are separated into **Needs confirmation** and **Confirmed movements** sections. Overdue pending rows are explicitly labelled and show available manual and bank-synced match suggestions beneath them.
- Status, type, and budget filters are preserved after create, edit, confirm, reopen, and delete actions.
- Manual confirmation is a progressive-disclosure form with an actual date defaulting to today. Each suggestion is a button showing the actual transaction's description, date, category, amount, and manual/synced origin; clicking it closes the plan with that row. A confirmed matched plan links back to the actual row and explains that it is counted once. Editing is also disclosed rather than showing every form at once.
- Validation errors stay beside the relevant field, preserve entered values, identify the invalid control with `aria-invalid`/`aria-describedby`, and reopen only the relevant edit/confirmation disclosure.
- Every query and mutation is scoped to the authenticated user's budgets. Foreign transaction and budget IDs return 404 or a validation error as appropriate.

---

## 6. Category Rules (auto-categorization)

### Data model

`category_rules` table:

| Column | Type | Notes |
|--------|------|-------|
| `id` | PK | |
| `user_id` | FK → users.id | Owner |
| `budget_id` | FK → budgets.id | Target budget (category) |
| `pattern` | string(255) | Lowercased, trimmed |
| `created_at`, `updated_at` | timestamp | |

Unique constraint: `unique(user_id, pattern)`.

### Matching logic

Implemented in `app/Services/CategoryRuleService.php`:

1. Rules are evaluated **in creation order** (lowest `id` first) — the first match wins.
2. A rule matches when its `pattern` is **contained** (case-insensitive substring) in the transaction's `description`.
3. Patterns are stored lowercased and trimmed (model mutator). Blank patterns are rejected (they would match every transaction).
4. Rules pointing at a budget owned by someone else are **inert** (they never match) — defense in depth.

### When rules apply

- **At import time** (`BankSyncService::importOperation`): newly imported transactions matching a rule are filed under its budget instead of starting uncategorized.
- **On demand** (`applyToUncategorized`): the "Apply rules" action on `/category-rules` (or the `apply_category_rules` MCP tool) applies rules to existing uncategorized **synced** transactions. Already-categorized transactions are never touched.

---

## 7. Bank Sync (woob)

### Overview

Bank sync is **fully optional** — manual transactions keep working with zero bank accounts. It shells out to the [woob](https://woob.dev) CLI (`boobank` or the unified `woob bank` 3.x CLI) to fetch account history and import operations as transactions.

The official Docker image bundles Woob from pinned development commit `851379c4` (24 December 2026), including the Banque Postale fix !1146. It overrides `bp` and `linebourse` from `/opt/woob-dev-modules`, keeps other modules on the stable repository, and includes Firefox ESR with geckodriver 0.37.1. `HOME=/data` persists configuration and session data, while `WOOB_DATADIR=/opt/woob-data/woob` stores repository metadata. The entrypoint rewrites `sources.list` at boot so older modules in an existing `/data` volume are not reactivated.

Before copying the overridden modules, the build applies `docker/patches/bp-timeouts.patch`: the implicit Selenium wait is reduced from 300s to 15s, and strong-authentication polling raises `AppValidationExpired` after 300s rather than looping indefinitely. Python compilation, a fake-clock polling deadline test, and direct imports of `bp` and `linebourse` validate the patched modules during the build.

### Data model

`bank_accounts` table:

| Column | Type | Notes |
|--------|------|-------|
| `id` | PK | |
| `user_id` | FK → users.id | Owner |
| `name` | string(255) | From the woob account label (renamable) |
| `backend` | string | woob module name (e.g. `cragr`, `bnporc`) |
| `account_id` | string | woob account id within the backend |
| `credentials` | text | **Encrypted** (`encrypted:array` cast, AES-256-CBC via APP_KEY) |
| `sync_since` | date nullable | Only import operations from this date on |
| `sync_status` | string nullable | `queued`, `running`, `done`, `failed` |
| `sync_result` | string nullable | Human-readable progress/result message |
| `last_synced_at` | datetime nullable | Last successful sync |
| `last_sync_failed` | boolean | Set `true` while a sync runs, cleared only on confirmed completion |
| `sync_claimed_at` | datetime nullable | Lease timestamp for the sync claim |
| `created_at`, `updated_at` | timestamp | |

Unique constraint: `unique(user_id, backend, account_id)`.

### Adding a bank account (UI flow)

1. On the profile page, click "Add bank account" → `/bank-accounts/create`.
2. Pick a **backend** from a dropdown of woob modules installed in the runtime environment (fetched via `WoobClient::listModules()`; manual text input fallback when woob is missing).
3. Enter **credentials** (login, password, adaptive module options from `config/woob_modules.php`, extra module options hidden behind an "Advanced" collapsible). The Crédit Agricole module provides a dropdown of regional branches for its required `website` option. Required options and dropdown choices are validated server-side when credentials are supplied; advanced `key=value` options keep their existing precedence. Adaptive options are rejected without credentials so they cannot mask the host configuration, and manual backend values are preserved after validation errors.
4. Click **"Check connection"** → `POST /bank-accounts/accounts` calls `WoobClient::listAccounts()` and renders the bank's accounts as one card per account (label, id, balance).
5. Tick **one or several accounts** to import in a single submit. Each takes its name from its woob label (defaulting to the account id).
6. Optionally pick an **"Import transactions since"** date — operations older than it are ignored on every sync (empty = whole available history).

Credentials are stored **encrypted** (`encrypted:array` cast) and never put on the woob command line. Each sync materializes them into a unique temporary woob backends file (0600, passed via `WOOB_BACKENDS`) in a 0700 workdir that is wiped afterwards — multi-user setups never share woob state. Rows without credentials fall back to the runtime environment's own woob config.

### Sync flow

1. **Claim**: `BankAccount::claimSync($id)` atomically sets `sync_status='queued'` and `sync_claimed_at=now()`. Only one sync per account can run at a time (web + CLI share this claim). A claim left behind by an interrupted process becomes reclaimable after the calculated `WOOB_CLAIM_TTL` (minimum 660s by default).
2. **Dispatch**: `SyncBankAccount` job is queued (DB-backed queue). Only the account **id** is queued — serializing the model would put decrypted credentials into the jobs table payload.
3. **Stream**: `BankSyncService::syncAccount()` calls `WoobClient::streamHistory()` which runs `woob bank history <id>@<instance> --count <N> -f json_line` (or `boobank history ...` with the classic CLI) and consumes operations as they stream in (newest-first).
4. **Import**: each operation is imported via `importOperation()`:
   - Skip if no valid date or zero amount.
   - Skip if older than `sync_since` (counts toward the early-stop streak).
   - Dedup key: `(bank_account_id, external_id)` where `external_id` is the woob operation `id` (fallback: `sha256(date|amount|label)`).
   - `firstOrCreate` + unique index catch = race-safe dedup. Re-syncing never duplicates.
   - New transactions start **uncategorized** (`budget_id = null`) unless a category rule matches.
   - `is_credit` is set from the sign of the woob amount (`rawAmount > 0`).
5. **Progress**: the job updates `sync_result` with a live counter ("12 operations checked · 3 new"), at most once per second. The profile page polls `GET /bank-accounts/statuses` every 2s.
6. **Completion**: on success, `last_synced_at` is set, `last_sync_failed` is cleared, and the claim is released. On failure, `sync_status='failed'`, the error message is stored (credentials redacted), and `last_sync_failed` stays `true`.

Synchronization never confirms a planned movement by itself. Imported transactions are evaluated by `PlannedTransactionMatcher` when suggestions are read, alongside manual transactions; categorization rules or manual categorization must give them the same budget as the plan before they can match.

### Early stopping & operation cap

- **`WOOB_KNOWN_STREAK`** (default 10): stop after N consecutive known/old operations. New operations reset the streak; invalid operations also reset it. `0` disables early stopping. Assumes newest-first history.
- **`WOOB_MAX_OPERATIONS`** (default 200): hard cap on operations checked per sync. One **extra** operation is fetched only to detect truncation — if history continues beyond the cap, the sync is marked **incomplete** rather than done. Raise the cap and retry.
- **Retry after failure**: when `last_sync_failed` is `true`, early stopping is **disabled** on the next sync so the missing older tail is reached.

### CLI sync

```bash
php artisan bank:sync                      # sync all accounts
php artisan bank:sync --account=5          # sync one account
php artisan bank:sync --user=2             # sync all accounts of one user
```

Uses the same atomic per-account claim as the web flow. Suitable for cron.

### Configuration

| Variable | Default | Description |
|----------|---------|-------------|
| `WOOB_BINARY` | `boobank` on the host, `woob` in Docker | woob CLI binary (`boobank` or `woob`) |
| `WOOB_APP` | *(auto)* | App subcommand override (auto-detected as `bank` when binary is `woob`) |
| `WOOB_DATADIR` | `/opt/woob-data/woob` in Docker | Repository metadata and downloaded stable modules |
| `WOOB_TIMEOUT` | `480` | Per-process timeout, including up to 300s for strong authentication; the job timeout is 60s higher |
| `WOOB_MAX_OPERATIONS` | `200` | Hard cap on operations per sync (0 = unlimited) |
| `WOOB_KNOWN_STREAK` | `10` | Early-stop streak (0 = disabled) |
| `WOOB_CLAIM_TTL` | `660` | Minimum claim lease in seconds; lower values are raised 60s above the queue retry delay |
| `WOOB_MAX_OUTPUT` | `5242880` | Max bytes of woob stdout/stderr kept |
| `QUEUE_CONNECTION` | `database` in Docker | Supervisor starts and restarts the queue worker automatically for the database driver; `sync` disables the worker |
| `DB_QUEUE_RETRY_AFTER` | `600` | Minimum queue retry delay; lower values are raised 60s above the job timeout |

The timeout invariant is enforced during configuration loading: `job = WOOB_TIMEOUT + 60`, `retry = max(DB_QUEUE_RETRY_AFTER, job + 60)`, and `claim = max(WOOB_CLAIM_TTL, retry + 60)`. This preserves higher values and automatically raises lower legacy values so a queued attempt cannot become available before its worker timeout, and an active claim cannot expire before the queue retry delay.

### Security

- Credentials are **encrypted at rest** (AES-256-CBC via APP_KEY) and **never on the command line** (visible in `ps`).
- Each sync uses an **isolated per-sync woob workdir** (0700) with a backends file (0600), wiped afterwards.
- Credential values are **redacted** from all error messages before they reach logs/UI.
- Sync endpoints are **rate-limited**: 10 attempts/min per user+IP (`bank-sync` limiter).
- Woob module names and account ids are validated against a strict charset (`^[A-Za-z0-9_]+$` for modules, no leading `-` for ids) to prevent command injection.

---

## 8. Dashboard

The dashboard (`/`) shows a summary for one explicitly selected month (`?month=YYYY-MM`, defaulting to the current month):

- **Per budget**: running net (envelope at the selected month), budgeted amount, realized amount, net-borrowed metric.
- **Envelope chart**: signed bar chart of each budget's envelope (Chart.js, loaded by dynamic import only on pages with charts). A data-table alternative is provided for accessibility.
- **Cash-flow chart**: budgeted vs realized per budget for the selected month. Data-table alternative included.
- **Envelope-positivity alerts**: a banner listing budgets whose running total dipped below zero for any month, with links to resolve the conflict via reallocation.
- **Totals row**: sum of envelopes, budgeted, and realized across all budgets.
- Previous/next month navigation.

---

## 9. MCP Server

MCP ordinary transaction reads use the same actual-activity scope as the web monthly list. Pending plans and plans linked to an existing actual transaction are hidden from that list. The dedicated `list_planned_transactions` tool exposes pending and confirmed plans, planning metadata, matched actual transactions, and suggestions for overdue rows. `create_planned_transaction` and `complete_planned_transaction` support the full planning workflow; completion accepts either an actual date or a suggested actual transaction ID.

A built-in [Model Context Protocol](https://modelcontextprotocol.io) server at `POST /mcp` lets each user connect an AI agent to their account. See **[MCP.md](MCP.md)** for the full tool reference.

Key facts:
- Stateless JSON-RPC 2.0 over Streamable HTTP transport (`application/json` responses, notifications get 202).
- Per-user bearer tokens (`Authorization: Bearer eagle_...`), stored hashed (SHA-256) in the `mcp_tokens` table.
- Two scopes: **read-only** (7 read tools) and **full control** (16 additional write tools).
- Rate-limited: 60 req/min per token+IP, hard cap 120 req/min per IP. Bank sync tools: 10 req/min per user+IP.
- CSRF-exempt (MCP clients authenticate with the bearer token, not the browser session).
- All tools are scoped to the token owner's data. Bank credentials are never accepted or returned.

---

## 10. UI & Accessibility

- Shared Blade layouts in `resources/views/layouts/`; feedback and form errors in `resources/views/partials/`.
- Tailwind CSS 4 with semantic theme tokens in `@theme` (`resources/css/app.css`): `--color-primary`, `--color-secondary`, `--color-alert`, etc. Light/dark color tokens, WCAG AA contrast.
- Instrument Sans is self-hosted in `public/fonts/` with its OFL license.
- Money and currency formatting is centralized in `app/Support/Money.php`; configured with `APP_LOCALE` / `APP_CURRENCY`. French locale uses `1 234,56 €` format; English uses `$1,234.56`.
- Native accessible dialogs (`<dialog>`), associated form labels, visible validation feedback, progressive disclosure for advanced settings and destructive actions.
- Chart.js is loaded by dynamic import only on pages with charts.
- Security headers on every response (CSP, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`) via the `SecurityHeaders` middleware.

---

## 11. Backlog

- **Budget sharing**: invite other users to view and edit shared budgets. Reallocations currently assume both budgets are owned by the same user; when sharing is added, ensure reallocations only link budgets the user can edit.
