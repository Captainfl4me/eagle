# Eagle

Eagle is a Laravel 13 personal budget management web app. Users register, log in, manage a profile, and create/edit budgets with an envelope (monthly cash-flow) model.

## Features

- **Auth**: register (unique `username`, password min 8 chars + confirmation), login/logout, session-based. No email field — accounts are keyed by `username`.
- **Profile**: view username, change password with current-password verification, manage MCP tokens and bank accounts.
- **Budgets**: create budgets with a starting month and `start_amount` (initial envelope balance); list, view, and delete budgets; record budgeted amounts per month (pre-filled with the previous month's value) — realized amounts are computed on the fly from categorized completed transactions.
- **Reallocations / borrowing**: move money between budgets of the same user, persisted as a month-specific ledger, with a computed per-month envelope and aggregate net-borrowed metric.
- **Dashboard**: selected-month summary at `/`, with signed envelope and cash-flow charts, data-table alternatives, and actionable envelope-positivity alerts.
- **Transactions**: monthly transaction list at `/transactions` with read-first rows, disclosed editing, filters, and manual add/edit/delete. Categorized completed transactions drive realized amounts.
- **Planned transactions**: a dedicated `/planned-transactions` page for future debits, credits, and refunds. Pending movements stay out of realized totals; confirm the actual date manually or choose a suggested match when a plan is overdue. Suggestions cover manual and bank-synced transactions with the same amount, category, and direction, dated on or after the planned date. Matching links the plan to the actual transaction without counting it twice. Includes overdue highlighting, signed totals, and status/type/budget filters.
- **Category rules**: auto-categorize synced transactions by name pattern (e.g. "super u" → Food), managed at `/category-rules`.
- **Bank sync (optional)**: bank accounts managed on the profile page, synced via [woob](https://woob.dev) through a background job with live progress counter and adaptive early stopping. Imported transactions are deduplicated and arrive uncategorized (unless a category rule matches).
- **UI**: shared Blade layouts styled with Tailwind CSS 4, responsive navigation, accessible forms and native dialogs, visible validation feedback, WCAG AA color tokens, and self-hosted Instrument Sans.
- **MCP server**: a built-in [Model Context Protocol](https://modelcontextprotocol.io) server at `POST /mcp` lets each user connect an AI agent to their account with a personal token. Agents can list planned transactions and their match suggestions, create plans, and complete them with a full-control token.

## Documentation

| Document | Description |
|----------|-------------|
| [docs/FEATURES.md](docs/FEATURES.md) | Detailed feature documentation: data model, calculation formulas, business rules |
| [docs/MCP.md](docs/MCP.md) | MCP server reference: every tool with inputs, outputs, and examples |
| [docs/API.md](docs/API.md) | HTTP routes reference: every endpoint with inputs, outputs, and comments |
| [SPECS.md](SPECS.md) | Project specification: implemented features vs backlog |
| [AGENTS.md](AGENTS.md) | Developer/agent guidelines: commands, conventions, gotchas |

## Quick Start (local development)

```bash
composer setup      # deps, .env, key:generate, migrate, npm install, npm run build
composer dev        # php artisan serve + queue:listen + logs + vite
```

SQLite is the default database. For MySQL/PostgreSQL, set the credentials in `.env`.

## Docker Installation Guide

### Option A: Pull the prebuilt image (recommended)

A prebuilt image is published to the GitHub Container Registry (`ghcr.io/captainfl4me/eagle`) via a GitHub Action on every push to `main` and on `v*` tags.

```bash
# 1. Pull and run the latest build
docker run -d --name eagle -p 8080:8080 \
  -e APP_URL=http://localhost:8080 \
  -v eagle-data:/data \
  ghcr.io/captainfl4me/eagle:latest

# 2. Open http://localhost:8080 in your browser
# 3. Register your account on the /register page
```

The container serves the app on port **8080** internally. SQLite data is stored in **`/data`** — mount a volume there to keep your budgets across runs. On first boot the entrypoint generates an `APP_KEY`, creates the SQLite database, and runs migrations automatically. It also starts the database queue worker used by bank synchronization.

### Option B: Build the image locally

```bash
# 1. Clone the repository
git clone https://github.com/Captainfl4me/eagle.git
cd eagle

# 2. Build the image (multi-stage: composer deps + npm assets + PHP runtime)
docker build -t eagle .

# 3. Run it
docker run -d --name eagle -p 8080:8080 \
  -e APP_URL=http://localhost:8080 \
  -v eagle-data:/data \
  eagle
```

### Option C: Docker Compose

A `docker-compose.yml` is provided. Edit it first to set your `APP_URL`, then:

```bash
# 1. Edit docker-compose.yml — set APP_URL to your public URL
# 2. Start the app
docker-compose up -d --build

# 3. Follow logs
docker-compose logs -f

# 4. Stop
docker-compose down
```

### Docker environment variables

All configuration is done via `-e` flags or the `environment:` section in compose. No `.env` file is shipped in the image.

| Variable | Default | Description |
|----------|---------|-------------|
| `APP_NAME` | `Eagle` | Application name |
| `APP_ENV` | `production` | Environment (`local`, `production`) |
| `APP_DEBUG` | `false` | Debug mode — keep `false` in production |
| `APP_URL` | `http://localhost` | Public URL of the app (scheme included). Use `https://` behind a TLS proxy |
| `APP_KEY` | *(auto-generated)* | Encryption key. **Pin it** in production (see below) |
| `APP_PORT` | `8080` | Internal port the app listens on |
| `APP_LOCALE` | `en` | Locale for money formatting (`en`, `fr`, ...) |
| `APP_CURRENCY` | `USD` | Currency code for money formatting and symbols (`USD` → `$`, `EUR` → `€`, `GBP` → `£`; any ISO code). Also used by the browser charts |
| `DB_CONNECTION` | `sqlite` | Database driver (`sqlite`, `mysql`, `pgsql`) |
| `DB_DATABASE` | `/data/eagle.sqlite` | SQLite file path (inside the `/data` volume) |
| `DB_HOST` / `DB_PORT` / `DB_USERNAME` / `DB_PASSWORD` | — | MySQL/PostgreSQL credentials |
| `SESSION_DRIVER` | `file` | Session storage (`file`, `database`, `cookie`) |
| `SESSION_SECURE_COOKIE` | `true` | Only send session cookie over HTTPS. Set `false` for plain-HTTP local use |
| `SESSION_ENCRYPT` | `true` | Encrypt session payload at rest |
| `CACHE_STORE` | `file` | Cache driver |
| `QUEUE_CONNECTION` | `database` | Queue driver. Supervisor starts and restarts the worker automatically for `database`; `sync` runs jobs inline without a worker |
| `DB_QUEUE_RETRY_AFTER` | `600` | Minimum queue retry delay; lower values are raised 60s above the job timeout |
| `TRUSTED_PROXIES` | *(unset)* | Comma-separated proxy IPs/CIDRs whose `X-Forwarded-*` headers are trusted. Set to your reverse proxy's IP when terminating TLS |
| `WOOB_BINARY` | `boobank` on the host, `woob` in Docker | woob CLI binary (`boobank` or `woob` for the unified 3.x CLI) |
| `WOOB_DATADIR` | `/opt/woob-data/woob` in Docker | Woob repository metadata and downloaded stable modules |
| `WOOB_TIMEOUT` | `480` | Per-process timeout, including up to 300s for strong authentication; the job timeout is 60s higher |
| `WOOB_MAX_OPERATIONS` | `200` | Hard cap on operations per sync (0 = unlimited) |
| `WOOB_KNOWN_STREAK` | `10` | Stop after N consecutive known operations (0 = disable early stopping) |
| `WOOB_CLAIM_TTL` | `660` | Minimum seconds after which an abandoned sync claim expires; lower values are raised 60s above the queue retry delay |

Bank-sync timeouts are calculated together: `job = WOOB_TIMEOUT + 60`, `retry = max(DB_QUEUE_RETRY_AFTER, job + 60)`, and `claim = max(WOOB_CLAIM_TTL, retry + 60)`. Higher configured values are preserved, while lower legacy values are raised automatically to prevent overlapping queue attempts and claim recovery.

### Pinning APP_KEY (important for production)

By default the entrypoint generates a fresh `APP_KEY` on first boot. That key encrypts session cookies and bank credentials — regenerating it invalidates all sessions and makes stored credentials unreadable. Generate one key and pass it explicitly:

```bash
# Generate a key once
docker run --rm ghcr.io/captainfl4me/eagle php artisan key:generate --show

# Use it on every run
docker run -d --name eagle -p 8080:8080 \
  -e APP_URL=https://eagle.example.com \
  -e APP_KEY=base64:... \
  -v eagle-data:/data \
  ghcr.io/captainfl4me/eagle:latest
```

### HTTPS behind a reverse proxy

When serving over HTTPS behind a reverse proxy (Traefik, Nginx, Caddy):

1. Set `APP_URL=https://your-domain.com` — in production, Laravel forces https for all generated URLs.
2. Set `TRUSTED_PROXIES` to the proxy's IP or CIDR (e.g. `10.0.0.0/8`) so `X-Forwarded-Proto`/`X-Forwarded-Host` are honored.
3. Keep `SESSION_SECURE_COOKIE=true` so browsers never send the session cookie over plain HTTP.

### Bank sync in Docker

The official Docker image bundles Woob from the pinned development commit `851379c4` (24 December 2026), which contains the Banque Postale fix !1146 not yet available in a stable release. The `bp` and `linebourse` modules are overridden from `/opt/woob-dev-modules`; other modules continue to use the stable repository. Firefox ESR and geckodriver 0.37.1 are included for the Banque Postale Selenium login, and the Woob/geckodriver archives plus the stable repository keyring are verified with SHA-256 during the build.

The reviewed `docker/patches/bp-timeouts.patch` is applied before the runtime modules are copied. It reduces the implicit Selenium wait from 300s to 15s and makes strong-authentication polling expire after 300s instead of looping indefinitely, preserving time for history retrieval within `WOOB_TIMEOUT`. The build compiles the patched files, tests the polling deadline with a fake clock, and imports both overridden modules to catch syntax and dependency errors.

The image configures `HOME=/data` for persistent configuration and session data, and `WOOB_DATADIR=/opt/woob-data/woob` for repository metadata. The entrypoint rewrites `sources.list` at each boot so an existing `/data` volume cannot reactivate an older `bp` module. The container needs internet access for stable modules and bank websites.

To use bank sync:

1. Keep `/data` on a persistent volume writable by `www-data`.
2. Keep `QUEUE_CONNECTION=database` (the default). Supervisor starts `php artisan queue:work` automatically and restarts it if it exits; custom images must run a supervised worker themselves.
3. Configure `WOOB_TIMEOUT`, etc. as needed. `WOOB_BINARY` defaults to `woob` in the image; override it only for a classic `boobank` setup.

For non-Docker installations, install Woob on the host (`pip install woob` or `apt install weboob`), configure `WOOB_BINARY`, set `QUEUE_CONNECTION=database`, and run `php artisan queue:work`. Using the Banque Postale development fix additionally requires the same pinned commit and timeout patch, Firefox ESR/geckodriver, and the local `bp`/`linebourse` override described above.

Without Woob, all manual features (budgets, transactions, reallocations) work normally.

### Security notes

- The container runs the app through PHP's built-in web server under Supervisor, without an intermediate `artisan serve` process. Fine for a single-user personal app behind an HTTPS reverse proxy, but not a hardened production server. For multi-user or internet-exposed deployments, prefer Nginx/FPM or Caddy/FrankenPHP.
- Secrets never end up in the image: `.dockerignore` excludes `.env*` and the local SQLite file.
- The `SecurityHeaders` middleware adds defensive HTTP headers (CSP, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`) to every response.

## Running & Testing

```bash
composer test       # config:clear then php artisan test
php artisan test --filter=RegisterTest   # run one test
vendor/bin/pint     # PHP formatter/linter (PSR-12)
npx playwright install chromium          # once, for browser tests
npm run test:browser                     # Playwright + axe, isolated SQLite DB
```

Notes:
- PHPUnit forces in-memory SQLite (`phpunit.xml`), so every test starts fresh.
- CSRF middleware is disabled for all tests (`tests/TestCase.php`).
- Playwright recreates `/tmp/eagle-browser.sqlite` and serves only on `127.0.0.1:8000`.

## Connecting an agent (MCP)

Eagle ships a built-in MCP server so an AI agent can read (and, with permission, edit) your budgets on your behalf. See **[docs/MCP.md](docs/MCP.md)** for the full tool reference.

1. On the **Profile** page, create an MCP token with a permission:
   - **Read-only**: list budgets, transactions, planned transactions and match suggestions, reallocations, bank accounts, category rules.
   - **Full control**: also create/edit/delete budgets, transactions, reallocations, category rules, create/complete planned transactions, and sync/rename/delete bank accounts.
2. Copy the token shown once at creation (stored hashed, never displayed again).
3. Point your agent at the endpoint:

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

## Project Structure

```
app/Models/              User, Budget, BudgetMonth, Reallocation, Transaction,
                         BankAccount, CategoryRule, McpToken
app/Services/            BudgetCalculator, BankSyncService, WoobClient,
                         CategoryRuleService, PlannedTransactionMatcher, McpServer
app/Support/             Money (localized amount and currency formatting)
app/Http/Controllers/    Login, Register, Profile, Dashboard, Budget, Reallocation,
                         Transaction, PlannedTransaction, BankAccount, CategoryRule, Mcp, McpToken
app/Http/Middleware/     SecurityHeaders, AuthenticateMcpToken
app/Jobs/                SyncBankAccount
app/Console/Commands/    BankSyncCommand (bank:sync)
database/migrations/     users, budgets, budget_months, reallocations, transactions,
                         bank_accounts, category_rules, mcp_tokens
database/factories/      User, Budget, BudgetMonth, Reallocation, BankAccount
resources/views/         layouts/, partials/, login, register, profile, dashboard,
                         budgets/, reallocations/, transactions/, planned-transactions/, bank-accounts/,
                         category-rules/, errors/, welcome
routes/web.php           All HTTP routes (web + MCP endpoint)
tests/Unit/              Money, auth, calculator, woob, bank sync, category rules
tests/Feature/           Routes, ownership, security, MCP, bank accounts, transactions
tests/Browser/           Playwright flows, axe-core WCAG checks
docs/                    FEATURES.md, MCP.md, API.md
```

## Notes

- `users.username` is the unique identifier, not `email`/`name`.
- Budgets are owned by a user (`User hasMany Budget`); months are keyed by a `date` (no day).
- The envelope (`start_amount`) is the offset when summing monthly cash flow; it should stay non-negative.
- Reallocations are month-specific (one row per `(recipient, source, month)`, amounts never repaid); the envelope and net-borrowed metric are computed on the fly — nothing is stored.
- Realized amounts are computed from categorized **completed** transactions (debits minus credits), never stored. Pending planned movements are excluded until confirmed with an actual date. A plan matched to an existing actual transaction is linked to it and excluded from activity totals so the operation is counted only once.
- Backlog (designed, not yet implemented): budget sharing.
