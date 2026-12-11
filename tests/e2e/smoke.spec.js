import { test, expect } from '@playwright/test';

// Infrastructure check from wave 0: the E2E server starts and serves the SPA.
test('serves the SPA shell', async ({ page }) => {
    const response = await page.goto('/');
    expect(response?.status()).toBe(200);
    await expect(page.locator('#app')).not.toBeEmpty();
});
