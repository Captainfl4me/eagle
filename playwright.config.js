import { defineConfig, devices } from '@playwright/test';

const databasePath = process.env.EAGLE_BROWSER_DB || '/tmp/eagle-browser.sqlite';

export default defineConfig({
    testDir: './tests/Browser',
    testMatch: '**/*.spec.js',
    globalSetup: './tests/Browser/global-setup.js',
    fullyParallel: false,
    workers: 1,
    reporter: 'list',
    outputDir: '/tmp/eagle-playwright-results',
    use: {
        baseURL: 'http://127.0.0.1:8000',
        headless: true,
        trace: 'retain-on-failure',
        launchOptions: {
            executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined,
        },
    },
    projects: [
        {
            name: 'chromium',
            use: {
                ...devices['Desktop Chrome'],
                viewport: { width: 1440, height: 1000 },
            },
        },
    ],
    webServer: {
        command: 'php artisan serve --host=127.0.0.1 --port=8000',
        url: 'http://127.0.0.1:8000',
        reuseExistingServer: false,
        timeout: 30000,
        env: {
            DB_DATABASE: databasePath,
            APP_ENV: 'local',
            SESSION_DRIVER: 'file',
            CACHE_STORE: 'array',
            QUEUE_CONNECTION: 'sync',
        },
    },
});
