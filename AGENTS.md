# AGENTS.md

## Project Overview
Eagle is a Laravel 13 personal budget management web app (single full-stack app, not a monorepo).
Backend: PHP/Laravel + SQLite/MySQL/PostgreSQL. Frontend: Blade templates + Tailwind CSS 4 via Vite.
Testing: PHPUnit (no Pest). No test CI, no pre-commit hooks (a Docker image CI workflow exists, see Conventions & Gotchas).

- Feature specification (implemented vs planned): see `SPECS.md`.
- Detailed feature docs (data model, calculations): see `docs/FEATURES.md`.
- MCP tool reference: see `docs/MCP.md`.
- HTTP routes reference: see `docs/API.md`.

## Developer Commands
```bash
composer setup      # deps, copy .env, key:generate, migrate, npm install, npm run build
composer dev        # php artisan serve + queue:listen + logs + vite (queue/cache/session are DB-backed)
composer test       # config:clear then php artisan test
php artisan test    # run tests directly
vendor/bin/pint     # PHP formatter/linter (PSR-12); no custom config
npm run dev         # Vite dev server (hot reload)
npm run build       # compile assets to public/build
npm run test:browser # Playwright + axe (uses /tmp/eagle-browser.sqlite and 127.0.0.1:8000)
```

## Testing
- `tests/TestCase.php` disables CSRF (`PreventRequestForgery`) for ALL tests → feature tests need no CSRF tokens.
- PHPUnit forces in-memory SQLite (`DB_DATABASE=:memory:`) regardless of `.env` → every test starts fresh; don't rely on state persisting across tests.
- `phpunit.xml` sets `BCRYPT_ROUNDS=4` (dev `.env` uses 12) → password hashing is fast in tests.
- `composer test` clears the config cache before running.
- Run one test: `php artisan test --filter=RegisterTest` or `vendor/bin/phpunit tests/Unit/RegisterTest.php`.
- Browser tests: run `npx playwright install chromium` once, then `npm run test:browser`. They recreate `/tmp/eagle-browser.sqlite`, never the development database, and serve only on `127.0.0.1:8000`. Set `PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH` to use an existing Chromium binary.

## Auth & Users
- The `users` table identifies users by **`username`** (unique string), NOT `email` or `name` (Laravel default).
- Registration validates `username` (required, max:255, unique:users) + `password` (min:8, confirmed). There is no email field.
- Login uses `Auth::attempt(['username', 'password'])`.

## Budget Domain
- Ownership: `User hasMany Budget` / `Budget belongsTo User`; `Budget hasMany BudgetMonth`.
- Months are keyed by `month` (a **date** with no time component); `start_month` is cast to `date`.
- Envelope model: `start_amount` is the offset when summing monthly cash flow for the total; keep the envelope non-negative (enforce in logic/alerts).
- Reallocation ledger: `Reallocation` (`recipient_budget_id`, `source_budget_id`, `month`, `amount > 0`, unique per recipient/source/month) records borrowing between budgets of the same user; cumulative from its month onward (in = +, out = −).
- All money metrics are computed on the fly in `app/Services/BudgetCalculator.php` (envelope/tail total, negative months, net borrowed = Σ out − Σ in, positive ⇒ net lender); nothing is stored.
- `Reallocation.month` uses the `date:Y-m-d` cast so it is stored without a time component.

## Frontend
- Vite inputs: `resources/css/app.css`, `resources/js/app.js`; compiled output goes to `public/build`. Chart.js is loaded by dynamic import only on pages with charts.
- Shared layouts live in `resources/views/layouts/`; feedback and form errors are in `resources/views/partials/`.
- Tailwind CSS 4 uses semantic theme tokens in `@theme` in `resources/css/app.css`. Instrument Sans is self-hosted in `public/fonts/` with its OFL license.
- Money and currency formatting is centralized in `app/Support/Money.php`; browser charts use the locale/currency data attributes rendered by the layouts.

## Localization
- UI strings live in `lang/<locale>/<group>.php` (`en` and `fr`); views and controllers use `__('group.key')` / `trans_choice()`, never hardcoded English. Keep `en` and `fr` files structurally identical (same keys).
- The display language is chosen per session: `SetLocale` middleware (appended to the web group in `bootstrap/app.php`) reads `session('locale')`, and `LocaleController` (`GET /locale/{locale}`, route `locale.switch`) stores the choice. Supported locales: `SetLocale::SUPPORTED_LOCALES`.
- The switcher is `resources/views/partials/locale-switcher.blade.php`, included in the header and the guest layout; it redirects back to a local path only (open-redirect safe).
- Dates use `translatedFormat()` (Carbon locale is aligned in `SetLocale`); full-date patterns come from `common.date_format` / `common.date_time_format` so each locale keeps its own word order. ISO formats (`Y-m-d`, `Y-m`) stay as-is for inputs and `datetime` attributes.
- `Money::format()` follows `config('app.locale')`, which `App::setLocale()` updates — no change needed there.
- JS user-facing strings (sync chips, bank-account picker, chart dataset labels) are passed from Blade through `data-i18n-*` / `data-label-*` attributes because the CSP forbids inline scripts; the JS files keep English fallbacks.
- Framework lines (validation, auth, pagination, passwords) are only overridden for `fr` in `lang/fr/`; English comes from the framework.

## Conventions & Gotchas
- Standard Laravel layout: `app/`, `routes/web.php`, `database/`, `resources/views`. Tests split into `tests/Unit` and `tests/Feature`.
- DB: SQLite by default (`database/database.sqlite`, git-ignored). MySQL/PostgreSQL possible per `SPECS.md`.
- `.gitignore` ignores `database/*.sqlite`, `_ide_helper.php`, `.phpunit.result.cache`, and `/public/build`.
- Conventional commits (`feat`/`fix`/`chore`/`docs`/`color`/`package`); single `main` branch; GitHub remote via SSH.
- CI workflows exist at `.github/workflows/docker-image.yml` (builds & pushes the Docker image to GHCR on push to `main` and `v*` tags) and `.github/workflows/docker-pr.yml` (builds pull request images without pushing). No PHP test CI, no pre-commit hooks.

## Versioning
- The app version is hardcoded in `config/app.php` (`'version' => 'x.y.z'`), **not** read from `.env`. It follows semver.
- **Bump it manually before tagging each GitHub release**: patch (`0.1.0` → `0.1.1`) for fixes, minor (`0.1.0` → `0.2.0`) for new features, major (`0.1.0` → `1.0.0`) for breaking changes.
- The version is displayed in the footer (`resources/views/partials/footer.blade.php`) and sent in MCP server responses (`app/Services/McpServer.php` reads `config('app.version')`).
- Public informational pages live at `/about`, `/legal`, `/privacy` (routes in `routes/web.php`, views in `resources/views/`, translations in `lang/<locale>/about.php`, `legal.php`, `privacy.php`).
