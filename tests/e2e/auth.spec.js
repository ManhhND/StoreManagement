import { test, expect } from '@playwright/test';

// Seeded accounts (scripts/e2e-server.sh): admin@example.com / password
// ("Administrator"), staff@example.com / password ("Staff Member").
// POST /login is throttled to 5 requests/minute per email + IP, so each
// account signs in only a few times in this file.

const ADMIN = { email: 'admin@example.com', password: 'password', name: 'Administrator' };
const STAFF = { email: 'staff@example.com', password: 'password', name: 'Staff Member' };

async function fillLogin(page, { email, password }) {
    await page.getByPlaceholder('Your Email').fill(email);
    await page.getByPlaceholder('Your Password').fill(password);
    await page.getByRole('button', { name: 'Sign In' }).click();
}

async function login(page, user) {
    await page.goto('/login');
    await fillLogin(page, user);
    await expect(page.getByTestId('user-greeting')).toHaveText(`Hi, ${user.name}`);
}

async function logout(page) {
    await page.getByTestId('user-menu').hover();
    await page.getByRole('button', { name: 'Logout' }).click();
    await expect(page).toHaveURL(/\/login$/);
}

/** URL is /login?redirect=<path> (Vue Router may leave "/" unencoded in the query). */
async function expectLoginRedirect(page, path) {
    await expect(page).toHaveURL((url) => url.pathname === '/login' && url.searchParams.get('redirect') === path);
}

const sidebar = (page) => page.getByRole('navigation', { name: 'Main menu' });

test.describe('guest', () => {
    test('a protected route redirects to /login with the original path', async ({ page }) => {
        await page.goto('/products');

        await expectLoginRedirect(page, '/products');
        await expect(page.getByText('WELCOME')).toBeVisible();
        await expect(page.getByRole('button', { name: 'Sign In' })).toBeVisible();
    });

    test('unknown paths show the 404 page without signing in', async ({ page }) => {
        await page.goto('/no-such-page');

        await expect(page.getByText('Page not found')).toBeVisible();
    });
});

// Everything below needs POST /login and GET /api/user (ticket W1-A).
test.describe('signed in', () => {
    test('wrong credentials show the error under the form', async ({ page }) => {
        await page.goto('/login');
        await fillLogin(page, { email: 'nobody@example.com', password: 'wrong-password' });

        await expect(page.getByTestId('login-errors')).toContainText('These credentials do not match our records.');
        await expect(page).toHaveURL(/\/login$/);
    });

    test('admin signs in, sees the dashboard and the User menu, then signs out', async ({ page }) => {
        await login(page, ADMIN);

        await expect(page).toHaveURL(/\/$/);
        await expect(sidebar(page).getByRole('link', { name: 'User', exact: true })).toBeVisible();

        // Already signed in: /login goes back to the dashboard.
        await page.goto('/login');
        await expect(page).toHaveURL(/\/$/);
        await expect(page.getByTestId('user-greeting')).toBeVisible();

        await logout(page);

        // The session is really gone on the server: a fresh page load is a guest again.
        await page.goto('/customers');
        await expectLoginRedirect(page, '/customers');
    });

    test('after signing in the user returns to the page they asked for', async ({ page }) => {
        await page.goto('/product-types');
        await expectLoginRedirect(page, '/product-types');

        await fillLogin(page, ADMIN);

        await expect(page).toHaveURL(/\/product-types$/);
        await expect(page.getByRole('cell', { name: 'Drinks', exact: true })).toBeVisible();
    });

    test('staff does not see User in the sidebar and /users goes to the dashboard', async ({ page }) => {
        await login(page, STAFF);

        await expect(sidebar(page).getByRole('link', { name: 'Product Type' })).toBeVisible();
        await expect(sidebar(page).getByRole('link', { name: 'User', exact: true })).toHaveCount(0);

        await page.goto('/users');
        await expect(page).toHaveURL(/\/$/);
        await expect(page.getByTestId('user-greeting')).toHaveText(`Hi, ${STAFF.name}`);

        // Staff can read product types but has no add/edit/delete buttons.
        await sidebar(page).getByRole('link', { name: 'Product Type' }).click();
        await expect(page.getByRole('cell', { name: 'Drinks', exact: true })).toBeVisible();
        await expect(page.getByRole('button', { name: 'Add Product Type' })).toHaveCount(0);
        await expect(page.getByRole('columnheader', { name: 'Action' })).toHaveCount(0);
    });

    test('product types screen: 422 under the field, create, edit, search, 409 and delete', async ({ page }) => {
        await login(page, ADMIN);
        await sidebar(page).getByRole('link', { name: 'Product Type' }).click();
        await expect(page.getByRole('cell', { name: 'Drinks', exact: true })).toBeVisible();

        // 422: empty name.
        await page.getByRole('button', { name: 'Add Product Type' }).click();
        const dialog = page.getByRole('dialog', { name: 'Add New Product Type' });
        await dialog.getByRole('button', { name: 'Save' }).click();
        await expect(dialog.locator('[data-error-for="name"]')).toContainText('The name field is required.');

        // Create.
        await dialog.getByLabel('Name').fill('Frozen Food');
        await dialog.getByLabel('Description').fill('Ice cream and frozen meals');
        await dialog.getByRole('button', { name: 'Save' }).click();
        await expect(dialog).toHaveCount(0);
        await expect(page.getByRole('cell', { name: 'Frozen Food', exact: true })).toBeVisible();

        // Edit.
        await page.getByRole('button', { name: 'Edit Frozen Food' }).click();
        const editDialog = page.getByRole('dialog', { name: 'Edit Product Type' });
        await editDialog.getByLabel('Name').fill('Frozen Foods');
        await editDialog.getByRole('button', { name: 'Update' }).click();
        await expect(page.getByRole('cell', { name: 'Frozen Foods', exact: true })).toBeVisible();

        // Search (debounced, server side).
        await page.getByPlaceholder('Search Type..').fill('frozen');
        await expect(page.getByRole('cell', { name: 'Drinks', exact: true })).toHaveCount(0);
        await expect(page.getByRole('cell', { name: 'Frozen Foods', exact: true })).toBeVisible();
        await page.getByPlaceholder('Search Type..').fill('');
        await expect(page.getByRole('cell', { name: 'Drinks', exact: true })).toBeVisible();

        // 409: Drinks still has products.
        await page.getByRole('button', { name: 'Delete Drinks' }).click();
        await page.getByRole('alertdialog').getByRole('button', { name: 'Delete' }).click();
        await expect(page.getByTestId('app-notification').filter({ hasText: 'still has products' })).toBeVisible();
        await expect(page.getByRole('cell', { name: 'Drinks', exact: true })).toBeVisible();

        // Delete.
        await page.getByRole('button', { name: 'Delete Frozen Foods' }).click();
        await page.getByRole('alertdialog').getByRole('button', { name: 'Delete' }).click();
        await expect(page.getByRole('cell', { name: 'Frozen Foods', exact: true })).toHaveCount(0);
    });
});
