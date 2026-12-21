# Eagle

Eagle is a Laravel 13 personal budget management web app. Users register, log in, manage a profile, and create/edit budgets with an envelope (monthly cash-flow) model.

## Features

- **Auth**: register (unique `username`, password min 8 chars + confirmation), login/logout, session-based. No email field — accounts are keyed by `username`.
- **Profile**: view username, change password with current-password verification.
- **Budgets**: create budgets with a starting month (`date`) and `start_amount` (initial envelope balance); list, view, and delete budgets; record budgeted amounts per month (pre-filled with the previous month's budgeted value) — realized amounts are computed on the fly from the transactions categorized into each budget (debits minus credits).
- **Reallocations / borrowing**: move money between budgets of the same user, persisted as a month-specific ledger (`reallocations`), with a computed per-month envelope and aggregate net-borrowed metric.
- **Dashboard**: selected-month summary at `/`, with signed envelope and cash-flow charts, data-table alternatives, and actionable envelope-positivity alerts.
- **Transactions**: monthly transaction list at `/transactions` with read-first rows, disclosed editing, filters, and manual add/edit/delete. Categorized transactions drive realized amounts.
- **Bank sync (optional)**: bank accounts are managed on the profile page (backend picked from a dropdown of the woob modules installed on the host, several accounts can be added at once, optional "import transactions since" date) and synced via [woob](https://woob.dev) (`boobank`) through a background job with a live checked/new counter and adaptive early stopping — imported transactions are deduplicated and arrive uncategorized, ready to be categorized on `/transactions`. Requires woob installed on the host (`pip install woob` / `apt install weboob`, no credentials needed there) and a running queue worker (`composer dev` includes `queue:listen`); configure with `WOOB_BINARY`, `WOOB_TIMEOUT`, `WOOB_MAX_OPERATIONS`, and `WOOB_KNOWN_STREAK` (0 disables early stopping). Early stopping assumes newest-first history; set the streak to 0 for a catch-up sync after late-posted operations. The operation cap uses one extra fetched operation to detect truncation: if history continues, the sync is marked incomplete rather than done, and retrying with a raised `WOOB_MAX_OPERATIONS` disables early stopping so the older tail is reached. Web and CLI syncs share an atomic per-account claim; each attempt is marked as failed while running and cleared only on confirmed completion, so the next sync after an interruption runs without early stopping. The queue retry delay defaults to 360s (above the 300s job timeout) and fails an abandoned job, releasing its claim. Other abandoned web/CLI claims expire after `WOOB_CLAIM_TTL` (default 420s), and the profile then offers an enabled retry instead of waiting forever. Credentials entered in the UI are stored encrypted and used only inside an isolated per-sync woob workdir. Also syncable from cron: `php artisan bank:sync`.
- **UI**: shared Blade layouts styled with Tailwind CSS 4, responsive navigation, accessible forms and native dialogs, visible validation feedback, WCAG AA color tokens, and self-hosted Instrument Sans. Money formatting is centralized in `app/Support/Money.php` and configured with `APP_LOCALE` / `APP_CURRENCY`.
- **MCP server**: a built-in [Model Context Protocol](https://modelcontextprotocol.io) server at `POST /mcp` lets each user connect an AI agent to their account with a personal token (see below).

## Connecting an agent (MCP)

Eagle ships a built-in MCP server so an AI agent can read (and, with permission, edit) your budgets on your behalf.

1. On the **Profile** page, create an MCP token with a permission:
   - **Read-only**: the agent can list budgets, computed realized amounts, transactions, reallocations, bank account status and category rules.
   - **Full control**: the agent can also manage budgets, transactions, reallocations and category rules, apply rules to existing transactions, and sync, rename or delete existing bank accounts. Bank credentials are never accepted or returned, and bank accounts cannot be created through MCP.
2. Copy the token shown once at creation (it is stored hashed and never displayed again). You can change a token's permission or revoke it at any time on the same page.
3. Point your agent at the endpoint with the token as a bearer token:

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

The endpoint speaks stateless JSON-RPC 2.0 (Streamable HTTP transport, `application/json` responses) and is limited to 60 requests/min per token and IP, with a hard cap of 120 requests/min per IP. Read tools are `list_budgets`, `get_budget`, `list_transactions`, `list_reallocations`, `list_bank_accounts` and `list_category_rules`. Full-control tools are `create_budget`, `update_budget_month`, `create_transaction`, `update_transaction`, `delete_transaction`, `create_reallocation`, `delete_budget`, `create_category_rule`, `update_category_rule`, `delete_category_rule`, `apply_category_rules`, `sync_bank_account`, `rename_bank_account` and `delete_bank_account`. Transaction listing supports month, budget and uncategorized filters; realized amounts are computed from categorized debits and credits rather than set directly. All tools are scoped to the token owner's data, and bank sync tools are limited to 10 attempts per minute per user and IP.

## Getting Started

```bash
composer setup      # deps, .env, key:generate, migrate, npm install, npm run build
composer dev        # php artisan serve + queue:listen + logs + vite
npm run build       # compile assets to public/build
```

SQLite is the default database. For MySQL/PostgreSQL, set the credentials in `.env`.

## Docker

A prebuilt image is published to the GitHub Container Registry
(`ghcr.io/captainfl4me/eagle`) via a GitHub Action on every push to `main` and on
`v*` tags. Run it without cloning the repo:

```bash
# Pull the latest release / main build
docker run -d --name eagle -p 80:8080 \
  -e APP_URL=http://your-host \
  -v eagle-data:/data \
  ghcr.io/captainfl4me/eagle:latest
```

- The container serves the app on port **8080** internally (map it to any host port).
- SQLite data is stored in **`/data`** (`.env` default `DB_DATABASE=/data/eagle.sqlite`);
  mount a volume there (e.g. `-v eagle-data:/data`) to keep your budgets across runs.
- On first boot the entrypoint generates an `APP_KEY`, creates the SQLite database and
  runs the migrations automatically. Restarting the container re-runs migrations
  idempotently and keeps existing data.
- Override config via `-e` at run time: `APP_NAME`, `APP_URL`, `APP_ENV`, `APP_DEBUG`,
  `DB_CONNECTION`/`DB_HOST`/`DB_PASSWORD` (MySQL/PostgreSQL), `APP_PORT`, …

### Local build & run

```bash
docker build -t eagle .
docker run -d --name eagle -p 80:8080 -v eagle-data:/data \
  -e APP_URL=http://localhost:80 eagle
```

### Docker Compose

A `docker-compose.yml` is provided so the app can be run with a persistent SQLite volume and port mapping:

```yaml
# docker-compose.yml
docker-compose -f docker-compose.yml up --build
```

```yaml
# docker-compose.yml
version: '3.8'
services:
  eagle:
    build: .
    image: ghcr.io/captainfl4me/eagle
    container_name: eagle
    restart: unless-stopped
    environment:
      - DB_DATABASE=/data/eagle.sqlite
      - APP_ENV=production
      - APP_URL=http://localhost
      - CACHE_STORE=file
      - SESSION_DRIVER=file
      - QUEUE_CONNECTION=sync
      - MAIL_MAILER=log
    volumes:
      - ./data:/data
    ports:
      - '8080:8080'
```

Run it:

```bash
docker-compose -f docker-compose.yml up -d
docker-compose -f docker-compose.yml logs -f
```

To build the image locally instead of pulling `ghcr.io/captainfl4me/eagle`, remove the `image:` line and run:

```bash
docker-compose -f docker-compose.yml build
```

### Security & production notes

- The container runs the app through `php artisan serve` (PHP's built-in web
  server). It is fine for this single-user personal app, especially behind an
  HTTPS reverse proxy with TLS (e.g. Traefik), but it is not a hardened
  production web server. For a multi-user or internet-exposed deployment,
  prefer running the app through Nginx/FPM (or Caddy/FrankenPHP) instead.
- **Pin a stable `APP_KEY`.** By default the entrypoint generates a fresh
  `APP_KEY` on first boot when none is provided. That key encrypts session
  cookies, so regenerating it on every new container invalidates all existing
  sessions. Generate one key (`docker run --rm ghcr.io/captainfl4me/eagle php
  artisan key:generate --show`) and pass it explicitly, e.g.
  `-e APP_KEY=base64:...` or via a Docker/Compose secret:

  ```bash
  docker run -d --name eagle -p 80:8080 \
    -e APP_URL=https://eagle.example.com \
    -e APP_KEY=base64:... \
    -v eagle-data:/data \
    ghcr.io/captainfl4me/eagle:latest
  ```

- Secrets never end up in the image: the repo's `.dockerignore` excludes
  `.env*` and the local SQLite file, so make sure you configure them via
  `-e`/secrets at run time only.
- When serving over HTTPS behind a reverse proxy, set
  `-e SESSION_SECURE_COOKIE=true` (or a corresponding env var) so browsers
  never send the session cookie over plain HTTP. The trusted-proxy middleware
  already honors `X-Forwarded-Proto`.
- The `SecurityHeaders` middleware (`app/Http/Middleware/SecurityHeaders.php`,
  registered globally in `bootstrap/app.php`) adds defensive HTTP headers (CSP,
  `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`,
  `Permissions-Policy`) to every response.

## Running & Testing

```bash
composer test       # config:clear then php artisan test
php artisan test --filter=RegisterTest   # run one test
npx playwright install chromium          # once, for browser tests
npm run test:browser                     # Playwright + axe, isolated SQLite DB
```

Notes:
- PHPUnit forces in-memory SQLite (`phpunit.xml`), so every test starts fresh.
- CSRF middleware is disabled for all tests (`tests/TestCase.php`).
- Playwright recreates `/tmp/eagle-browser.sqlite` and serves only on `127.0.0.1:8000`; it does not use the development database. Set `PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH` to reuse an existing Chromium binary.

## Project Structure

```
app/Models/          User, Budget, BudgetMonth, Reallocation
app/Services/        BudgetCalculator (envelope, net-borrowed, negative months)
app/Support/         Money (localized amount and currency formatting)
app/Http/Controllers/   Login, Register, Profile, Dashboard, Budget, Reallocation
database/migrations/  users, budgets, budget_months, reallocations
database/factories/   User, Budget, BudgetMonth, Reallocation
resources/views/     layouts/, partials/, login, register, profile, dashboard, budgets/, reallocations/, welcome
routes/web.php
tests/Unit/          Login, Register, Profile, ReallocationCalculator, Money
tests/Feature/       Budget(routes, ownership, months), Reallocation, UiFeedback
tests/Browser/       Playwright flows, axe-core WCAG checks, keyboard and responsive coverage
```

## Notes

- `users.username` is the unique identifier, not `email`/`name`.
- Budgets are owned by a user (`User hasMany Budget`); months are keyed by a `date` (no day).
- The envelope (`start_amount`) is the offset when summing monthly cash flow; it should stay non-negative.
- Reallocations are month-specific (one row per `(recipient, source, month)`, amounts never repaid); the envelope and net-borrowed metric are computed on the fly — nothing is stored.
- Backlog (designed, not yet implemented): budget sharing.
