# Project specification

This file describes the specification of this project and should always be up-to-date with the latest guidelines from the project owner. It describes what the application should be, not only its current state: implemented items are listed under "Implemented," and planned items are clearly labelled under "Backlog." For the accurate, code-verified status (commands, tests, auth, ownership), refer to `AGENTS.md`.

## Technology stack

The application is a Laravel 13 full-stack project (single app, not a monorepo).

- Backend: PHP, Laravel 13 + Tailwind.
- Database: SQLite by default. The test suite runs against an in-memory SQLite database (`DB_DATABASE=:memory:`), and MySQL or PostgreSQL are possible alternatives.
- Frontend: Blade templates styled with Tailwind CSS 4, compiled through Vite. Vite inputs are `resources/css/app.css` and `resources/js/app.js`; the compiled assets are published to `public/build`.
- Styling: a custom theme defined with `@theme` tokens (for example `--color-primary`, `--color-secondary`, `--color-alert`) and the Instrument Sans font.
- Testing: PHPUnit for unit and feature tests.

## Testing and quality

Unit tests must cover critical business logic such as authentication and money calculations.
Feature tests validate the end-to-end behaviour of the main flows.
Playwright and axe-core tests cover browser flows, keyboard focus, automated WCAG checks, and 320px reflow against an isolated SQLite database.
Tests are expected to run both through a CI pipeline and locally before commits. CI and pre-commit hooks are planned but not yet wired up.
Formatting and linting use `pint` (PSR-12, no custom configuration).

## Main objectives

Eagle is a web application to manage personal budgets. It should never become too complex; the goal is to match the requirements defined below and not more.

## Implemented features

These features are already coded.

User accounts: users can create an account and log in with a username and password. The `users` table identifies users by `username` (unique, max 255 characters); there is no email field.
Account management: an account page lets users manage their profile and change their password.
Budget creation: a page to create a budget with a name, a starting month, and a start amount (initial envelope balance).
Budget listing: a page listing the user's budgets.
Budget details: a page showing budget-specific information.
Update a budget's state for a month: edit the budgeted amount for the starting month or later. Realized amounts are computed from categorized completed transactions (debits minus credits). The inline “Month details” form on the budget details page covers the former “month details page” backlog item.
Budgeted amount pre-fill: when the displayed month has no stored record, the form pre-fills the budgeted amount with the most recent previous month's value (always editable); with no previous month it pre-fills 0; a stored value for the month takes precedence.
Dashboard: a summary of budget information for one explicitly selected month (`?month=YYYY-MM`, defaulting to the current month), including running net per budget, signed envelope and cash-flow charts with data-table alternatives, actionable envelope-positivity alerts, and the net-borrowed metric per budget.
Borrowing / reallocation: the user can reallocate money from one budget to another:
- Persisted as a **month-specific reallocation ledger** (`reallocations` table: `recipient_budget_id`, `source_budget_id`, `month`, `amount > 0`). Raw monthly data (`budgeted`/`realized`) is never mutated; metrics are computed, so no desynchronization.
- **Month-specific & cumulative**: a reallocation applies to a single month and affects both budgets from that month onward — the running partial sum includes `reallocation_in − reallocation_out`. When creating a reallocation from the budget details page, its month is always the month currently displayed on that page (no month input in the form; a hidden field submits it). The month can never be edited afterwards — correcting a wrong month means deleting the reallocation and recreating it.
- **Unique**: one row per `(recipient, source, month)`; stacked rows are not allowed (rows are not summed). The store/update actions reject duplicates.
- **Aggregate net borrowed** is a separate metric: sum of money lent minus money borrowed across all reallocations, shown as a single figure per budget (independent of the per-month envelope); positive ⇒ net lender.
- Reallocations can be edited (amount only — the month is immutable after creation) or deleted, on the budget details page and the per-budget reallocations list; nets are recomputed dynamically, no triggers needed.
- The budget details page lists only the reallocations of the **month currently displayed**; the per-budget reallocations list page (`/budgets/{budget}/reallocations`) shows all months.
- Reallocation selector on the budget details page lists **all** other budgets sorted by current net descending (negatives/zero not hidden) so the user can choose the source. Any budget can be a source; borrowing is **not** restricted to budgets with a positive net.
- Source and recipient must both be owned by the authenticated user (sharing not yet implemented); self-reallocation is rejected.
Envelope-positivity alert: an alert banner is displayed on the dashboard and on the budget details page when the running total of a budget dips below zero for any month; it clears once the user resolves the conflict with a reallocation. A dip below zero means a budget has not been properly represented (in real life budgets are always positive): it signals that a reallocation was performed but not yet reported by the user.
Login and register pages.
User interface: shared Blade layouts, responsive active navigation, associated form labels, native accessible dialogs, global and inline validation feedback, preserved month/filter context, semantic light/dark color tokens, self-hosted Instrument Sans, and centralized locale/currency formatting. Advanced budget settings and destructive actions use progressive disclosure.
Monthly transaction list: a dedicated page (`/transactions`) shows the completed transactions of one month at a time (previous/next month navigation, `?month=YYYY-M` in the query string, defaults to the current month). Each transaction is categorized against one of the user's existing budgets (the budget acts as the category), has a date within the displayed month, an amount > 0 and an optional description. The page shows the month total and lets the user add, edit (amount, description and budget — the date is immutable, like reallocation months) and delete transactions. Rows use read mode by default and disclose editing on demand. Categorized completed transactions drive realized amounts and computed metrics; they never mutate stored budgeted amounts. A transaction's budget must belong to the authenticated user; deleting a budget cascades to its transactions.
Planned transaction tracking: a separate page (`/planned-transactions`) lets the user enter dated future debits, credits, and refunds, then follow whether each movement is still pending or has been confirmed. Pending rows are excluded from monthly activity and realized budget totals. Confirming records the actual date and includes the same row in the appropriate monthly activity exactly once; reopening returns it to pending and removes it from realized totals. The page provides signed pending/confirmed totals, overdue highlighting, status/type/budget filters, disclosed editing, and owner-scoped create/update/delete/confirm/reopen actions. Planning fields live on the existing `transactions` row (`status`, `planned_date`, `actual_date`, `transaction_type`), so confirmation never creates a duplicate. Ordinary manual and bank-synced transactions remain completed by default.
Bank account sync via [woob](https://woob.dev) (`boobank`), fully optional — manual transactions keep working with zero bank accounts. A dedicated page (`/bank-accounts`) lets the user register bank accounts entirely from the UI: woob backend picked from a dropdown of the modules installed on the host (manual entry fallback when they cannot be listed), credentials (extra module options hidden behind an "Advanced" collapsible), and a **"Check connection"** button that verifies the credentials and renders the bank's accounts as one card per account (label, id, balance) — the user ticks **one or several accounts** to import in a single submit; each takes its name from its woob label (defaulting to the account id; renamable later on the bank accounts page; a manual id entry fallback exists for modules that cannot list accounts). Credentials are stored encrypted (`encrypted:array` cast, APP_KEY) and never put on the woob command line: each sync materializes them into a unique temporary woob backends file (0600, passed via `WOOB_BACKENDS`) that is wiped afterwards, so multi-user setups never share woob state; rows without credentials fall back to the host's own woob config. Both CLI generations are supported: classic `boobank` and the unified woob 3.x CLI (`woob bank ...`, auto-detected). The account list lives on the **profile page**: "Sync now" queues a background job (DB-backed queue) whose progress is displayed live (queued → animated "Syncing…" bar with a real-time checked/new counter ("12 operations checked · 3 new"), updated about once per second as operations stream → result chip or red error, polled by the page every 2s); `php artisan bank:sync [--account=] [--user=]` remains for cron. When adding an account the user can pick an **"Import transactions since"** date — operations older than it are ignored on every sync (empty = whole available history). Syncing streams the bank history command with `-f json_line` and imports each operation as a transaction (date, `abs(amount)`, credit flag, label as description) with dedup on the woob operation id — re-syncing never duplicates. The stream stops after `WOOB_KNOWN_STREAK` consecutive known/old operations (default 10; 0 disables early stopping), while `WOOB_MAX_OPERATIONS` caps operations checked/imported (default 200; one extra operation is fetched only to detect truncation). If history continues beyond the cap, the sync is marked incomplete rather than done; raise the cap and retry. Early stopping assumes newest-first history and is disabled on the retry after a failed, capped, or interrupted sync so missing older operations are filled. Web and CLI syncs share an atomic per-account claim. Every attempt sets `last_sync_failed` while running and clears it only on confirmed completion, so even a hard-killed worker leaves full-retry evidence; the database queue retry delay (default 360s) exceeds the job timeout (300s). Claims carry a `sync_claimed_at` lease and become reclaimable after `WOOB_CLAIM_TTL` (default 420s, above the woob, job, and queue-retry delays); the profile marks such claims as interrupted and re-enables Sync now. Zero-operation output is accepted for an account with no transactions, including a retry after failure; for an account with existing transactions it fails and preserves retry protection. Imported transactions start **uncategorized** (`budget_id` nullable) and are categorized manually on `/transactions`; synced ones carry a `bank_account_id`/`external_id` (shown with a "synced" badge), can be re-categorized/edited/deleted like manual ones, and deleting a bank account keeps them (unlinked). The host needs woob installed (`WOOB_BINARY`/`WOOB_TIMEOUT` configurable); missing binary surfaces a friendly error, never a 500. Sync endpoints are rate-limited and owner-scoped.

Built-in MCP server: `POST /mcp` exposes the app to AI agents over the Model Context Protocol (stateless JSON-RPC 2.0, Streamable HTTP transport with `application/json` responses; notifications get 202). Authentication uses per-user bearer tokens (`Authorization: Bearer eagle_...`) stored hashed (`mcp_tokens` table) and managed on the profile page: each token has a permission — **read-only** or **full control** — which the user can create, edit and revoke; the plain token is shown exactly once at creation. Read tools cover budgets, computed realized amounts, completed transactions (including bank-synced, uncategorized, and confirmed planned rows, with month/budget/uncategorized filters), reallocations, bank account status and category rules. Pending planned rows are not exposed through MCP; confirmed rows include their status, type, planned date, and actual date. Full-control tokens can additionally manage budgets, transactions, reallocations and category rules, apply rules to existing uncategorized transactions, and rename, sync or delete existing bank accounts. Bank tools never accept or return credentials and cannot create bank accounts. All tools are scoped to the token owner's data. The endpoint is rate-limited (60/min per token + IP, with a hard cap of 120/min per IP), bank sync tools are additionally limited to 10/min per user + IP, and the endpoint is exempt from CSRF because MCP clients authenticate with the bearer token.

## Requirements — money domain

The following rules describe how budgets, months, and the envelope behave once the related features are built.

A user owns one or more budgets. Budgets can be shared between users so that two or more users can view and edit them.
A budget has a name, a starting month, and a start amount (the initial envelope balance).
Budgets are updated on a monthly basis, so dates contain no day component. The starting month is the first month with a budgeted amount and computed realized activity.
Months are stored with only their month and budgeted amount (the target amount). Realized amounts are computed from categorized completed transactions; pending plans are excluded. No running total or balance is stored; all metrics are computed from these values, which avoids desynchronization between stored data and computed metrics.
The envelope total is the start amount offset plus the cumulative sum of monthly cash flow (budgeted minus realized) and of all reallocations up to that month (`reallocation_in − reallocation_out`), computed chronologically from the earliest month onward.
Because the computation is cumulative, editing any month — including pre-start months — changes the running total of every subsequent month.
The budgeted amount is analogous to the amount of money injected into the budget. When editing a month, the form pre-fills the budgeted amount with the previous month's value by default, but it is always editable; the stored value reflects whatever the user enters.
The remainder of a budget for a month is the difference between the budgeted amount and the realized amount; it can be positive (under-spent) or negative (over-spent).
The envelope must stay positive at all times. Envelope positivity is checked on any running partial sum of the cumulative computation, so the alert triggers if the running total dips below zero at any point, not only on the final total.
When the running total goes negative, the user resolves the conflict by adding a reallocation (borrowing money from another budget). Envelope positivity is re-checked after the reallocation.
Budgets can borrow money from other budgets. Borrowing is a manual user action used to resolve budget conflicts. Amounts do not need to be repaid.
The net amount borrowed per budget is the aggregate of money borrowed minus money lent across all reallocations, shown as a single figure.

## Backlog — future features

These features are designed but not yet coded. They must not be forgotten.

Budget sharing page: invite other users to view and edit shared budgets. Reallocations currently assume both budgets are owned by the same user; when sharing is added, ensure reallocations only link budgets the user can edit.

## Open design questions

_None at this time._ (Reallocation month alignment is resolved: the create form always uses the month currently displayed on the budget details page, which the controller clamps to the budget's start month or later.)
