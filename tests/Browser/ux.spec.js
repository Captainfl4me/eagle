import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const axeSource = fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
const month = new Date().toISOString().slice(0, 7);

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

test('core pages pass automated WCAG checks', async ({ page }) => {
    const pages = [
        ['dashboard', `/?month=${month}`],
        ['budgets', '/budgets'],
        ['budget detail', `/budgets/1?month=${month}`],
        ['transactions', `/transactions?month=${month}`],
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

test('dashboard uses one month and provides chart data tables', async ({ page }) => {
    await page.goto(`/?month=${month}`, { waitUntil: 'networkidle' });
    await expect(page.locator('#envelope-chart')).toBeVisible();
    await expect(page.locator('#cashflow-chart')).toBeVisible();
    await expect(page.locator('#pie-chart')).toHaveCount(0);
    await expect(page.locator('#dashboard-month')).toHaveValue(month);

    await page.getByText('View envelope data table', { exact: true }).click();
    await expect(page.getByRole('table', { name: `Envelope balances for ${new Date(`${month}-01T00:00:00Z`).toLocaleString('en', { month: 'long', year: 'numeric', timeZone: 'UTC' })}` })).toBeVisible();
    await page.getByText('View cash flow data table', { exact: true }).click();
    await expect(page.getByRole('table', { name: /Planned and spent net amounts/ })).toBeVisible();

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
