import { test, expect } from '@playwright/test';

// Products and vendors screens (ticket W3-A).
// Shared seeded database: never edit or delete seed rows; create uniquely named data instead.

const ADMIN = { email: 'admin@example.com', password: 'password', name: 'Administrator' };
const STAFF = { email: 'staff@example.com', password: 'password', name: 'Staff Member' };

async function login(page, user) {
    await page.goto('/login');
    await page.getByPlaceholder('Your Email').fill(user.email);
    await page.getByPlaceholder('Your Password').fill(user.password);
    await page.getByRole('button', { name: 'Sign In' }).click();
    await expect(page.getByTestId('user-greeting')).toHaveText(`Hi, ${user.name}`);
}

/** JSON API call with the signed-in browser session (Sanctum SPA: XSRF header + same-origin Referer). */
async function api(page, method, url, data) {
    const origin = new URL(page.url()).origin;
    const xsrf = (await page.context().cookies()).find((c) => c.name === 'XSRF-TOKEN');
    const response = await page.request.fetch(url, {
        method,
        data,
        headers: {
            Accept: 'application/json',
            Referer: `${origin}/`,
            'X-XSRF-TOKEN': decodeURIComponent(xsrf?.value ?? ''),
        },
    });
    expect(response.ok(), `${method} ${url} → ${response.status()} ${await response.text()}`).toBeTruthy();
    return response.status() === 204 ? null : response.json();
}

const sidebar = (page) => page.getByRole('navigation', { name: 'Main menu' });
const unique = (label) => `${label} ${Date.now()}`;
const money = (digits) => new RegExp(`^\\s*${digits.replaceAll('.', '\\.')}\\s*₫\\s*$`);

/** Creates a product through the API (admin session) and returns it. */
async function createProduct(page, name, { price = 1000, stock = 10, vendorId } = {}) {
    const [types, vendors] = await Promise.all([
        api(page, 'GET', '/api/product-types?per_page=100'),
        api(page, 'GET', '/api/vendors?per_page=100'),
    ]);
    const { data } = await api(page, 'POST', '/api/products', {
        name,
        product_type_id: types.data[0].id,
        vendor_id: vendorId ?? vendors.data[0].id,
        price,
        stock,
    });
    return data;
}

/** Waits for the next successful GET of `path` (list endpoints) and returns its JSON. */
function listResponse(page, path) {
    return page
        .waitForResponse((r) => r.request().method() === 'GET' && new URL(r.url()).pathname === path && r.ok())
        .then((r) => r.json());
}

test('admin: products add (type + vendor), edit price, search and delete', async ({ page }) => {
    const name = unique('E2E Cookies');
    await login(page, ADMIN);
    // Newest first: a product created now is on page 1 whatever other specs left behind.
    const other = await createProduct(page, unique('E2E Other Product'));
    await sidebar(page).getByRole('link', { name: 'Product', exact: true }).click();
    await expect(page).toHaveURL(/\/products$/);
    await expect(page.getByRole('cell', { name: other.name, exact: true })).toBeVisible();

    // 422 under the fields.
    await page.getByRole('button', { name: 'Add Product' }).click();
    const dialog = page.getByRole('dialog', { name: 'Add New Product' });
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(dialog.locator('[data-error-for="name"]')).toContainText('required');
    await expect(dialog.locator('[data-error-for="product_type_id"]')).toBeVisible();
    await expect(dialog.locator('[data-error-for="vendor_id"]')).toBeVisible();

    // Create.
    await dialog.getByLabel('Name').fill(name);
    await dialog.getByLabel('Product Type').selectOption({ label: 'Snacks' });
    await dialog.getByLabel('Price').fill('15000');
    await dialog.getByLabel('Quantity').fill('7');
    await dialog.getByLabel('Vendor').selectOption({ label: 'XYZ Trading' });
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(dialog).toHaveCount(0);

    const row = page.getByRole('row').filter({ has: page.getByRole('cell', { name, exact: true }) });
    await expect(row).toHaveCount(1);
    const cells = row.getByRole('cell');
    await expect(cells.nth(2)).toHaveText(money('15.000'));
    await expect(cells.nth(3)).toHaveText('7');
    await expect(cells.nth(4)).toHaveText('Snacks');
    await expect(cells.nth(5)).toHaveText('XYZ Trading');

    // Edit the price; the selects keep the current type and vendor.
    await page.getByRole('button', { name: `Edit ${name}` }).click();
    const editDialog = page.getByRole('dialog', { name: 'Edit Product' });
    await expect(editDialog.getByLabel('Product Type')).toHaveValue(/\d+/);
    await expect(editDialog.getByLabel('Product Type').locator('option:checked')).toHaveText('Snacks');
    await editDialog.getByLabel('Price').fill('20000');
    await editDialog.getByRole('button', { name: 'Update' }).click();
    await expect(editDialog).toHaveCount(0);
    await expect(cells.nth(2)).toHaveText(money('20.000'));
    await expect(cells.nth(4)).toHaveText('Snacks');

    // Search (server side).
    await page.getByPlaceholder('Search Product..').fill(name);
    await expect(page.getByRole('cell', { name: other.name, exact: true })).toHaveCount(0);
    await expect(row).toHaveCount(1);

    // Delete.
    await page.getByRole('button', { name: `Delete ${name}` }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Delete' }).click();
    await expect(page.getByRole('cell', { name, exact: true })).toHaveCount(0);
    await expect(page.getByText('No data.')).toBeVisible();

    await api(page, 'DELETE', `/api/products/${other.id}`);
});

test('staff: products are read-only', async ({ page }) => {
    await login(page, STAFF);
    const list = listResponse(page, '/api/products');
    await page.goto('/products');
    const { data } = await list;

    expect(data.length).toBeGreaterThan(0);
    await expect(page.getByRole('cell', { name: data[0].name, exact: true }).first()).toBeVisible();
    await expect(page.locator('tbody tr')).toHaveCount(data.length);
    await expect(page.getByRole('button', { name: 'Add Product' })).toHaveCount(0);
    await expect(page.getByRole('columnheader', { name: 'Action' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: /^(Edit|Delete) / })).toHaveCount(0);
});

test('admin: vendors add, edit, 409 while it has products, then delete', async ({ page }) => {
    const name = unique('E2E Vendor');
    await login(page, ADMIN);
    await sidebar(page).getByRole('link', { name: 'Vendor', exact: true }).click();
    await expect(page).toHaveURL(/\/vendors$/);
    await expect(page.getByRole('columnheader', { name: 'Vendor Phone' })).toBeVisible();

    // Create.
    await page.getByRole('button', { name: 'Add Vendor' }).click();
    const dialog = page.getByRole('dialog', { name: 'Add New Vendor' });
    await dialog.getByLabel('Name').fill(name);
    await dialog.getByLabel('Address').fill('1 Test Street');
    await dialog.getByLabel('Phone').fill('0280000001');
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(dialog).toHaveCount(0);
    const row = page.getByRole('row').filter({ has: page.getByRole('cell', { name, exact: true }) });
    await expect(row).toContainText('1 Test Street');
    await expect(row).toContainText('0280000001');

    // Edit.
    await page.getByRole('button', { name: `Edit ${name}` }).click();
    const editDialog = page.getByRole('dialog', { name: 'Edit Vendor' });
    await expect(editDialog.getByLabel('Name')).toHaveValue(name);
    await editDialog.getByLabel('Phone').fill('0280000002');
    await editDialog.getByRole('button', { name: 'Update' }).click();
    await expect(row).toContainText('0280000002');

    // A product of this vendor blocks the delete (409 shown by the api client).
    const vendors = await api(page, 'GET', `/api/vendors?search=${encodeURIComponent(name)}`);
    const vendorId = vendors.data[0].id;
    const product = await createProduct(page, unique('E2E Vendor Product'), { vendorId });

    await page.getByRole('button', { name: `Delete ${name}` }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Delete' }).click();
    await expect(page.getByTestId('app-notification').filter({ hasText: 'This vendor still has products' })).toBeVisible();
    await expect(page.getByRole('alertdialog')).toHaveCount(0);
    await expect(row).toHaveCount(1);

    // Without products it can be deleted.
    await api(page, 'DELETE', `/api/products/${product.id}`);
    await page.getByRole('button', { name: `Delete ${name}` }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Delete' }).click();
    await expect(page.getByRole('cell', { name, exact: true })).toHaveCount(0);
});
