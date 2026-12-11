import { defineConfig, devices } from '@playwright/test';

// E2E runs against a fresh seeded app on port E2E_PORT (default 8001) started by
// scripts/e2e-server.sh. Use a different E2E_PORT per worktree to run suites in parallel.
// Seeded accounts: admin@example.com / password, staff@example.com / password.
const port = process.env.E2E_PORT || '8001';

export default defineConfig({
    testDir: 'tests/e2e',
    fullyParallel: false,
    workers: 1,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? 'github' : 'list',
    use: {
        baseURL: `http://127.0.0.1:${port}`,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
    webServer: {
        command: `E2E_PORT=${port} sh scripts/e2e-server.sh`,
        url: `http://127.0.0.1:${port}/up`,
        reuseExistingServer: false,
        timeout: 120_000,
        stdout: 'ignore',
        stderr: 'pipe',
    },
});
