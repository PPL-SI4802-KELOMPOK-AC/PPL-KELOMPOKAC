import { defineConfig } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { resolve } from 'node:path';

process.env.PBI06_SQLITE_TESTS = '1';
if (!process.env.PBI06_TEST_DATABASE) {
    const database = resolve('storage/framework/testing', `pbi06-e2e-${randomUUID()}.sqlite`);
    process.env.PBI06_TEST_DATABASE = database;
    process.env.PBI06_GENERATED_DATABASE = database;
}

const executablePath = process.env.PBI06_CHROME_EXECUTABLE;

export default defineConfig({
    testDir: './tests/Browser',
    testMatch: 'location-form.spec.js',
    workers: 1,
    timeout: 60000,
    expect: { timeout: 15000 },
    globalTeardown: './tests/Support/location-browser-teardown.js',
    use: {
        baseURL: 'http://127.0.0.1:8016',
        ...(executablePath ? { launchOptions: { executablePath } } : { channel: 'chrome' }),
        viewport: { width: 1440, height: 1000 },
        trace: 'retain-on-failure',
    },
    webServer: {
        command: 'php tests/Support/location-browser-fixture.php && php artisan serve --no-reload --host=127.0.0.1 --port=8016',
        url: 'http://127.0.0.1:8016/up',
        reuseExistingServer: false,
        env: {
            APP_ENV: 'testing', APP_KEY: 'base64:bGxsbGxsbGxsbGxsbGxsbGxsbGxsbGxsbGxsbGxsbGw=',
            APP_URL: 'http://127.0.0.1:8016', DB_CONNECTION: 'sqlite', DB_DATABASE: process.env.PBI06_TEST_DATABASE,
            SESSION_DRIVER: 'file', CACHE_STORE: 'array', QUEUE_CONNECTION: 'sync',
            PBI06_SQLITE_TESTS: '1', PBI06_TEST_DATABASE: process.env.PBI06_TEST_DATABASE,
        },
    },
});
