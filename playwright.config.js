import { defineConfig, devices } from '@playwright/test';

// E2E runs against a fresh seeded app on port 8001 (scripts/e2e-server.sh).
// Seeded accounts: admin@example.com / password, staff@example.com / password.
export default defineConfig({
    testDir: 'tests/e2e',
    fullyParallel: false,
    workers: 1,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? 'github' : 'list',
    use: {
        baseURL: 'http://127.0.0.1:8001',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
    webServer: {
        command: 'sh scripts/e2e-server.sh',
        url: 'http://127.0.0.1:8001/up',
        reuseExistingServer: false,
        timeout: 120_000,
        stdout: 'ignore',
        stderr: 'pipe',
    },
});
