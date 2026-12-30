import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const axeSource = fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
const month = new Date().toISOString().slice(0, 7);
const today = new Date().toISOString().slice(0, 10);

function monthPlus(offset) {
    const date = new Date(`${month}-01T00:00:00Z`);
    date.setUTCMonth(date.getUTCMonth() + offset);
    return date.toISOString().slice(0, 7);
}

async function login(page) {
    await page.goto('/login');
    await page.locator('#username').fill('browser');
    await page.locator('#password').fill('browser-password');
    await page.getByRole('button', { name: 'Sign in', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Dashboard', exact: true })).toBeVisible();
}

async function chooseCragr(page) {
    const backend = page.locator('#backend');
    if (await backend.evaluate((field) => field.tagName === 'SELECT')) {
        if (await backend.locator('option[value="cragr"]').count()) {
            await backend.selectOption('cragr');
        } else {
            await page.locator('#backend-manual-toggle').click();
            await page.locator('#backend').fill('cragr');
        }
    } else {
        await backend.fill('cragr');
    }
}

async function audit(page, name) {
    await page.evaluate(axeSource);
    const violations = await page.evaluate(async () => {
        const result = await axe.run(document, {
            runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa'] },
        });
        return result.violations.map((violation) => ({
            id: violation.id,
            impact: violation.impact,
            nodes: violation.nodes.map((node) => ({ target: node.target, summary: node.failureSummary })),
        }));
    });
    expect(violations, `${name}: ${JSON.stringify(violations, null, 2)}`).toEqual([]);
}

test.beforeEach(async ({ page }) => {
    await login(page);
});

test('Credit Agricole requires a regional branch only when credentials are provided', async ({ page }) => {
    const requestPayloads = [];
    await page.route('**/bank-accounts/accounts', async (route) => {
        requestPayloads.push(route.request().postDataJSON());
        await route.fulfill({
            contentType: 'application/json',
            body: JSON.stringify({ accounts: [] }),
        });
    });

    await page.goto('/bank-accounts/create');
    await chooseCragr(page);
    const website = page.locator('#module-option-cragr-website');
    await expect(website).toBeVisible();
    await expect(website).toBeDisabled();
    expect(await website.evaluate((field) => field.required)).toBe(false);

    await page.locator('#check-connection').click();
    await expect(page.locator('#check-connection-hint')).toContainText('Connection OK');
    expect(requestPayloads).toHaveLength(1);
    expect(requestPayloads[0].module_options).toEqual({});

    await page.locator('#login').fill('jane');
    await expect(website).toBeEnabled();
    expect(await website.evaluate((field) => field.required)).toBe(true);
    await page.locator('#check-connection').click();
    expect(await website.evaluate((field) => field.validity.valueMissing)).toBe(true);
    expect(requestPayloads).toHaveLength(1);

    await website.selectOption('www.ca-paris.fr');
    await page.locator('#check-connection').click();
    await expect(page.locator('#check-connection-hint')).toContainText('Connection OK');
    expect(requestPayloads).toHaveLength(2);
    expect(requestPayloads[1].module_options).toEqual({ website: 'www.ca-paris.fr' });

    await page.locator('#advanced-options summary').click();
    await page.locator('#extra_options').fill('website=www.ca-normandie.fr');
    expect(await website.evaluate((field) => field.required)).toBe(false);
});

test('Bank connection failures use the alert color and clear on retry', async ({ page }) => {
    let attempt = 0;
    await page.route('**/bank-accounts/accounts', async (route) => {
        attempt++;
        await route.fulfill({
            status: attempt === 1 ? 422 : 200,
            contentType: 'application/json',
            body: JSON.stringify(attempt === 1 ? { error: 'Bug(eagle_preview): test failure' } : { accounts: [] }),
        });
    });

    await page.goto('/bank-accounts/create');
    await chooseCragr(page);
    const hint = page.locator('#check-connection-hint');

    await page.locator('#check-connection').click();
    await expect(hint).toContainText('Connection failed: Bug(eagle_preview): test failure');
    await expect(hint).toHaveClass(/connection-error/);

    const colors = await page.evaluate(() => {
        const context = document.createElement('canvas').getContext('2d');
        const normalize = (color) => {
            context.fillStyle = color;
            return context.fillStyle;
        };

        return {
            hint: normalize(getComputedStyle(document.getElementById('check-connection-hint')).color),
            alert: normalize(getComputedStyle(document.documentElement).getPropertyValue('--theme-alert')),
        };
    });
    expect(colors.hint).toBe(colors.alert);

    await page.locator('#check-connection').click();
    await expect(hint).toContainText('Connection OK');
    await expect(hint).not.toHaveClass(/connection-error/);
});

test('Credit Agricole empty advanced option preserves validation feedback', async ({ page }) => {
    const requestPayloads = [];
    page.on('request', (request) => {
        if (request.url().includes('/bank-accounts/accounts')) {
            requestPayloads.push(request.postDataJSON());
        }
    });

    await page.goto('/bank-accounts/create');
    await chooseCragr(page);
    await page.locator('#login').fill('jane');
    await page.locator('#advanced-options summary').click();
    await page.locator('#extra_options').fill('website=www.ca-normandie.fr\nwebsite=');

    const website = page.locator('#module-option-cragr-website');
    expect(await website.evaluate((field) => field.required)).toBe(true);
    await page.locator('#check-connection').click();
    expect(await website.evaluate((field) => field.validity.valueMissing)).toBe(true);
    expect(requestPayloads).toHaveLength(0);

    await website.selectOption('www.ca-paris.fr');
    await page.locator('#check-connection').click();
    await expect(page.locator('#check-connection-hint')).toContainText('Regional branch');
    expect(requestPayloads).toHaveLength(1);
});

test('Credit Agricole server validation preserves the form input', async ({ page }) => {
    await page.goto('/bank-accounts/create');
    await chooseCragr(page);
    await page.locator('#login').fill('jane');
    await page.locator('#account-selection').evaluate((field) => {
        field.value = JSON.stringify([{ id: '73941722595', label: 'Checking' }]);
    });
    await page.locator('#bank-account-form').evaluate((form) => { form.noValidate = true; });
    await page.getByRole('button', { name: 'Add bank account', exact: true }).click();

    await expect(page.locator('[data-error-summary]')).toContainText('Regional branch');
    await expect(page.locator('#backend')).toHaveValue('cragr');
    await expect(page.locator('#login')).toHaveValue('jane');
    await expect(page.locator('#module-option-cragr-website')).toBeVisible();
});

test('core pages pass automated WCAG checks', async ({ page }) => {
    const pages = [
        ['dashboard', `/?month=${month}`],
        ['budgets', '/budgets'],
        ['budget detail', `/budgets/1?month=${month}`],
        ['transactions', `/transactions?month=${month}`],
        ['planned transactions', '/planned-transactions'],
        ['profile', '/profile'],
        ['category rules', '/category-rules'],
        ['add bank', '/bank-accounts/create'],
    ];

    for (const [name, url] of pages) {
        await page.goto(url, { waitUntil: 'networkidle' });
        await audit(page, name);
    }
});

test('dark mode passes automated WCAG checks', async ({ page }) => {
    await page.emulateMedia({ colorScheme: 'dark' });
    for (const [name, url] of [
        ['dark dashboard', `/?month=${month}`],
        ['dark budget detail', `/budgets/1?month=${month}`],
        ['dark transactions', `/transactions?month=${month}`],
        ['dark planned transactions', '/planned-transactions'],
    ]) {
        await page.goto(url, { waitUntil: 'networkidle' });
        await audit(page, name);
    }
});

test('button controls use a pointer cursor', async ({ page }) => {
    const controls = [
        [`/?month=${month}`, ['Go']],
        [`/transactions?month=${month}`, ['Filter']],
        ['/profile', ['Update Password', 'Log out', 'Sync now', 'Remove']],
    ];

    for (const [url, names] of controls) {
        await page.goto(url);
        for (const name of names) {
            const button = page.getByRole('button', { name, exact: true });
            await expect(button).toBeVisible();
            await expect(button).toHaveCSS('cursor', 'pointer');
        }
    }
});

test('profile shows live sync counters while polling', async ({ page }) => {
    let checked = 7;
    await page.addInitScript(() => {
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelector('[data-sync-for]')?.setAttribute('data-active', '');
        });
    });
    await page.route('**/bank-accounts/statuses', async (route) => {
        await route.fulfill({
            contentType: 'application/json',
            body: JSON.stringify({
                accounts: [{
                    id: 1,
                    status: 'running',
                    result: `${checked} operations checked · 2 new`,
                    synced_at: null,
                }],
            }),
        });
    });

    await page.goto('/profile');
    const status = page.locator('[data-sync-for="1"]');
    await expect(status).toContainText('7 operations checked · 2 new');
    await expect(page.locator('[data-sync-button="1"]')).toBeDisabled();

    checked = 8;
    await expect(status).toContainText('8 operations checked · 2 new', { timeout: 5000 });
});

test('profile offers retry for an interrupted sync claim', async ({ page }) => {
    await page.addInitScript(() => {
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelector('[data-sync-for]')?.setAttribute('data-active', '');
        });
    });
    await page.route('**/bank-accounts/statuses', async (route) => {
        await route.fulfill({
            contentType: 'application/json',
            body: JSON.stringify({
                accounts: [{
                    id: 1,
                    status: 'running',
                    result: '10 operations checked · 2 new',
                    synced_at: null,
                    claim_stale: true,
                }],
            }),
        });
    });

    await page.goto('/profile');
    await expect(page.locator('[data-sync-for="1"]')).toContainText('previous sync was interrupted · sync again');
    await expect(page.locator('[data-sync-button="1"]')).toBeEnabled();
});

test('transaction dialog contains and restores keyboard focus', async ({ page }) => {
    await page.goto(`/transactions?month=${month}`);
    const opener = page.locator('[data-modal-open="add-transaction-modal"]').first();
    await opener.click();
    const dialog = page.locator('#add-transaction-modal');
    await expect(dialog).toBeVisible();
    await expect(page.locator('#add-transaction-budget')).toBeFocused();

    await page.keyboard.press('Shift+Tab');
    expect(await page.evaluate(() => document.querySelector('#add-transaction-modal').contains(document.activeElement))).toBe(true);

    await page.keyboard.press('Escape');
    await expect(dialog).not.toBeVisible();
    await expect(opener).toBeFocused();
    await audit(page, 'transactions after dialog close');
});

test('validation errors are visible and preserve the selected month', async ({ page }) => {
    await page.goto(`/budgets/1?month=${month}`);
    const sourceValue = await page.locator('#source_budget_id option').evaluateAll((options) => {
        return options.find((option) => option.textContent.trim().startsWith('Rent'))?.value;
    });

    await page.locator('#source_budget_id').selectOption(sourceValue);
    await page.locator('#reallocation_amount').fill('50');
    await page.getByRole('button', { name: 'Add Transfer' }).click();
    await expect(page.getByText('Transfer added.', { exact: true })).toBeVisible();
    expect(page.url()).toContain(`month=${month}`);

    await page.locator('#source_budget_id').selectOption(sourceValue);
    await page.locator('#reallocation_amount').fill('50');
    const duplicateResponse = page.waitForResponse((response) => response.request().method() === 'POST' && response.url().includes('/reallocations'));
    await page.getByRole('button', { name: 'Add Transfer' }).click();
    await duplicateResponse;
    await page.waitForLoadState('networkidle');
    await expect(page.getByText('A reallocation from this source already exists for that month. Edit it instead.', { exact: true }).first()).toBeVisible();
    expect(await page.evaluate(() => document.activeElement.hasAttribute('data-error-summary'))).toBe(true);

    const invalidMonth = monthPlus(2);
    await page.goto(`/budgets/1?month=${invalidMonth}`);
    await page.locator('#budgeted_amount').fill('100');
    const monthResponse = page.waitForResponse((response) => response.request().method() === 'POST' && response.url().endsWith('/month'));
    await page.getByRole('button', { name: 'Save Month' }).click();
    await monthResponse;
    await page.waitForLoadState('networkidle');
    await expect(page.getByText(/must be created first/).first()).toBeVisible();
    expect(page.url()).toContain(`month=${invalidMonth}`);
});

test('transactions use read mode and disclose editing', async ({ page }) => {
    await page.goto(`/transactions?month=${month}`);
    const row = page.locator('li').filter({ hasText: 'Weekly market' });
    await expect(row.getByText('Weekly market', { exact: true })).toBeVisible();
    await expect(row.locator('details')).not.toHaveAttribute('open');

    await row.getByText('Edit', { exact: true }).click();
    await row.locator('input[name="description"]').fill('Weekly market updated');
    await row.getByRole('button', { name: 'Save changes' }).click();
    await expect(page.getByText('Weekly market updated', { exact: true })).toBeVisible();

    await page.locator('#budget-filter').selectOption({ label: 'Rent' });
    await expect(page).toHaveURL(new RegExp(`budget=2`));
    await expect(page.getByText('December rent', { exact: true })).toBeVisible();
    await expect(page.getByText('Weekly market updated', { exact: true })).toHaveCount(0);
});

test('planned movements can be created and confirmed with an actual date', async ({ page }) => {
    await page.goto('/planned-transactions');
    await expect(page.getByRole('heading', { name: 'Planned transactions', exact: true })).toBeVisible();
    await expect(page.getByText('Future insurance', { exact: true })).toBeVisible();
    await expect(page.getByText('Expected reimbursement', { exact: true })).toBeVisible();
    await expect(page.getByText('Previous confirmed bill', { exact: true })).toBeVisible();

    await page.locator('#create-type-credit').check();
    await page.locator('#create-description').fill('Browser planned credit');
    await page.locator('#create-amount').fill('75.25');
    await page.locator('#create-planned-date').fill(`${monthPlus(1)}-15`);
    await page.locator('#create-budget').selectOption({ label: 'Groceries' });
    await page.getByRole('button', { name: 'Add to plan', exact: true }).click();

    const row = page.locator('li[data-transaction-id]').filter({ hasText: 'Browser planned credit' });
    await expect(row).toBeVisible();
    await expect(row.getByText('Pending', { exact: true })).toBeVisible();
    await row.getByText('Confirm movement', { exact: true }).click();
    await row.locator('input[name="actual_date"]').fill(today);
    await row.getByRole('button', { name: 'Confirm and include in totals', exact: true }).click();

    await expect(row.getByText('Confirmed', { exact: true })).toBeVisible();
    await expect(row.getByText('Actual date:', { exact: true })).toBeVisible();
    await page.goto(`/transactions?month=${month}`);
    await expect(page.getByText('Browser planned credit', { exact: true })).toBeVisible();
    await expect(page.getByText('confirmed plan', { exact: true })).toBeVisible();

    await page.goto(`/transactions?month=${monthPlus(1)}`);
    await expect(page.getByText('Future insurance', { exact: true })).toHaveCount(0);
    await expect(page.getByText('Expected reimbursement', { exact: true })).toHaveCount(0);
});

test('overdue planned movements suggest manual and synced matches and can be closed', async ({ page }) => {
    await page.goto('/planned-transactions');
    const row = page.locator('li[data-transaction-id]').filter({ hasText: 'Overdue planned bill' });
    await expect(row.getByText('Suggested matches', { exact: true })).toBeVisible();

    const manualMatch = row.getByRole('button', { name: /Close with transaction: Overdue bill manual match/ });
    const syncedMatch = row.getByRole('button', { name: /Close with transaction: Overdue bill synced match/ });
    await expect(manualMatch).toBeVisible();
    await expect(syncedMatch).toBeVisible();
    await audit(page, 'planned transaction match suggestions');

    await manualMatch.click();
    await expect(row.getByText('Confirmed', { exact: true })).toBeVisible();
    await expect(row.getByText('Matched actual transaction', { exact: true })).toBeVisible();
    await expect(row.getByText(/Overdue bill manual match/)).toBeVisible();

    await page.goto(`/transactions?month=${month}`);
    await expect(page.getByText('Overdue bill manual match', { exact: true })).toBeVisible();
    await expect(page.getByText('linked plan', { exact: true })).toBeVisible();
});

test('planned form errors stay next to the field and preserve input', async ({ page }) => {
    await page.goto('/planned-transactions');
    await page.locator('#create-description').fill('Keep this description');
    await page.locator('#create-amount').fill('0');
    await page.locator('#create-planned-date').fill(`${monthPlus(1)}-15`);
    await page.locator('#create-budget').selectOption({ label: 'Groceries' });
    await page.locator('#create-amount').evaluate((input) => { input.form.noValidate = true; });
    await page.getByRole('button', { name: 'Add to plan', exact: true }).click();

    await expect(page.locator('#create-amount-error')).toBeVisible();
    await expect(page.locator('#create-description')).toHaveValue('Keep this description');
    await expect(page.locator('#create-amount')).toHaveAttribute('aria-invalid', 'true');
    await expect(page.locator('#create-amount')).toHaveAttribute('aria-describedby', 'create-amount-error');
    await audit(page, 'planned transactions validation error');
});

test('dashboard uses one month and provides chart data tables', async ({ page }) => {
    await page.goto(`/?month=${month}`, { waitUntil: 'networkidle' });
    await expect(page.locator('#envelope-chart')).toBeVisible();
    await expect(page.locator('#cashflow-chart')).toBeVisible();
    await expect(page.locator('#pie-chart')).toHaveCount(0);
    await expect(page.locator('#dashboard-month')).toHaveValue(month);

    await page.getByText('View envelope data table', { exact: true }).click();
    await expect(page.getByRole('table', { name: `Envelope balances for ${new Date(`${month}-01T00:00:00Z`).toLocaleString('en', { month: 'long', year: 'numeric', timeZone: 'UTC' })}` })).toBeVisible();
    await page.getByText('View cash flow data table', { exact: true }).click();
    await expect(page.getByRole('table', { name: /Budgeted and spent net amounts/ })).toBeVisible();

    const affordances = await page.locator('summary').evaluateAll((summaries) => {
        return summaries.map((summary) => getComputedStyle(summary, '::after').content);
    });
    expect(affordances.every((content) => content !== 'none' && content !== 'normal')).toBe(true);
});

test('pages reflow without horizontal overflow at 320px', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 844 });
    const pages = [
        `/?month=${month}`,
        '/budgets',
        `/budgets/1?month=${month}`,
        `/transactions?month=${month}`,
        '/planned-transactions',
        '/profile',
        '/category-rules',
        '/bank-accounts/create',
    ];

    for (const url of pages) {
        await page.goto(url, { waitUntil: 'networkidle' });
        const dimensions = await page.evaluate(() => ({
            viewport: window.innerWidth,
            document: document.documentElement.scrollWidth,
        }));
        expect(dimensions.document, `${url} overflows: ${JSON.stringify(dimensions)}`).toBeLessThanOrEqual(dimensions.viewport);

        if (url.startsWith('/?')) {
            const monthInputWidth = await page.locator('#dashboard-month').evaluate((input) => input.getBoundingClientRect().width);
            expect(monthInputWidth).toBeGreaterThanOrEqual(200);
        }
    }
});
