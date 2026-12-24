import { defineConfig } from '@playwright/test';

const PORT = 8123;
const BASE_URL = `http://127.0.0.1:${PORT}`;
const DB_FILE = '/tmp/eli_playwright.sqlite';

export default defineConfig({
    testDir: './tests/e2e',
    timeout: 90_000,
    expect: { timeout: 15_000 },
    fullyParallel: false,
    workers: 1,
    retries: process.env.CI ? 1 : 0,
    reporter: [
        ['list'],
        ['html', { outputFolder: 'playwright-report', open: 'never' }],
        ['json', { outputFile: 'playwright-report/results.json' }],
    ],
    use: {
        baseURL: BASE_URL,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        video: 'off',
        locale: 'fa-IR',
    },
    webServer: {
        // Run PHP's built-in server directly so the test environment variables below apply.
        // `php artisan serve` filters environment variables and would fall back to .env.
        command: `rm -f ${DB_FILE} && touch ${DB_FILE} && php artisan migrate:fresh --seed --force && cd public && php -S 127.0.0.1:${PORT} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
        url: BASE_URL,
        reuseExistingServer: false,
        timeout: 180_000,
        env: {
            APP_ENV: 'local',
            APP_DEBUG: 'false',
            APP_URL: BASE_URL,
            DB_CONNECTION: 'sqlite',
            DB_DATABASE: DB_FILE,
            DB_FOREIGN_KEYS: 'true',
            CACHE_STORE: 'database',
            SESSION_DRIVER: 'database',
            QUEUE_CONNECTION: 'sync',
            MAIL_MAILER: 'log',
            SMS_DRIVER: 'log',
            OTP_TEST_CODE: '123456',
            PAYMENT_TEST_MODE: 'true',
        },
    },
    projects: [
        { name: 'chromium', use: { browserName: 'chromium' } },
    ],
});
