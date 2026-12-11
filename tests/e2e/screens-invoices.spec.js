import { test, expect } from '@playwright/test';

// Invoices list/detail and dashboard screens (ticket W3-A).
// Shared seeded database: invoices are made from products created here, so seed
// stock never changes; today's totals are never asserted as absolute numbers.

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
const stamp = () => `${Date.now()}${Math.floor(Math.random() * 1000)}`;
/** "1.234.000 ₫" (the space may be a no-break space). */
const money = (digits) => new RegExp(`^\\s*${digits.replaceAll('.', '\\.')}\\s*₫\\s*$`);

/** Creates a product (admin session) and returns it. */
async function createProduct(page, name, { price, stock }) {
    const [types, vendors] = await Promise.all([
        api(page, 'GET', '/api/product-types?per_page=100'),
        api(page, 'GET', '/api/vendors?per_page=100'),
    ]);
    const { data } = await api(page, 'POST', '/api/products', {
        name,
        product_type_id: types.data[0].id,
        vendor_id: vendors.data[0].id,
        price,
        stock,
    });
    return data;
}

test('admin: invoice list and detail; staff cannot see it', async ({ page, browser }) => {
    const id = stamp();
    await login(page, ADMIN);

    const tea = await createProduct(page, `E2E Tea ${id}`, { price: 12500, stock: 50 });
    const cake = await createProduct(page, `E2E Cake ${id}`, { price: 30000, stock: 50 });
    const customers = await api(page, 'GET', `/api/customers?search=${encodeURIComponent('Nguyen Van An')}`);
    const customer = customers.data[0];

    const { data: invoice } = await api(page, 'POST', '/api/invoices', {
        customer_id: customer.id,
        discount: 5000,
        note: 'E2E note',
        items: [
            { product_id: tea.id, quantity: 2 },
            { product_id: cake.id, quantity: 3 },
        ],
    });
    // 2 × 12.500 + 3 × 30.000 = 115.000; − 5.000 = 110.000
    expect(invoice.total).toBe(110000);

    // List.
    await sidebar(page).getByRole('link', { name: 'Invoice', exact: true }).click();
    await expect(page).toHaveURL(/\/invoices$/);
    await expect(page.getByRole('link', { name: 'Add Invoice' })).toHaveAttribute('href', '/sale');
    await expect(page.getByRole('columnheader', { name: 'Staff' })).toBeVisible();

    await page.getByPlaceholder('Search Invoice..').fill(String(invoice.id));
    const row = page.getByRole('row').filter({ has: page.getByRole('cell', { name: String(invoice.id), exact: true }) });
    await expect(row).toHaveCount(1);
    const cells = row.getByRole('cell');
    await expect(cells.nth(1)).toHaveText(/^\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}$/);
    await expect(cells.nth(2)).toHaveText(customer.name);
    await expect(cells.nth(3)).toHaveText(ADMIN.name);
    await expect(cells.nth(4)).toHaveText(money('110.000'));
    await expect(page.getByRole('button', { name: /^(Edit|Delete) / })).toHaveCount(0);

    // Detail.
    await row.getByRole('link', { name: `Detail of invoice ${invoice.id}` }).click();
    await expect(page).toHaveURL(new RegExp(`/invoices/${invoice.id}$`));
    await expect(page.getByRole('heading', { name: `Invoice #${invoice.id}` })).toBeVisible();
    await expect(sidebar(page).getByRole('link', { name: 'Invoice', exact: true })).toHaveClass(/is-active/);

    await expect(page.getByTestId('invoice-customer')).toHaveText(customer.name);
    await expect(page.getByText(customer.phone, { exact: true })).toBeVisible();
    await expect(page.getByText('E2E note', { exact: true })).toBeVisible();

    const items = page.getByTestId('invoice-items');
    const teaRow = items.getByRole('row').filter({ hasText: tea.name });
    await expect(teaRow.getByRole('cell').nth(0)).toHaveText('1');
    await expect(teaRow.getByRole('cell').nth(2)).toHaveText('2');
    await expect(teaRow.getByRole('cell').nth(3)).toHaveText(money('12.500'));
    await expect(teaRow.getByRole('cell').nth(4)).toHaveText(money('25.000'));
    const cakeRow = items.getByRole('row').filter({ hasText: cake.name });
    await expect(cakeRow.getByRole('cell').nth(4)).toHaveText(money('90.000'));
    await expect(page.getByTestId('invoice-subtotal')).toHaveText(money('115.000'));
    await expect(page.getByTestId('invoice-discount')).toHaveText(money('5.000'));
    await expect(page.getByTestId('invoice-total')).toHaveText(money('110.000'));

    await page.getByRole('link', { name: 'Back to invoices' }).click();
    await expect(page).toHaveURL(/\/invoices$/);

    // Staff: the admin's invoice is not listed, and its detail page says "not found".
    const context = await browser.newContext();
    const staff = await context.newPage();
    await login(staff, STAFF);

    const { data: own } = await api(staff, 'POST', '/api/invoices', {
        customer_id: null,
        items: [{ product_id: tea.id, quantity: 1 }],
    });

    await staff.goto('/invoices');
    await expect(staff.getByRole('cell', { name: String(own.id), exact: true })).toBeVisible();
    const ownRow = staff.getByRole('row').filter({ has: staff.getByRole('cell', { name: String(own.id), exact: true }) });
    await expect(ownRow.getByRole('cell').nth(2)).toHaveText('Walk-in customer');
    await expect(ownRow.getByRole('cell').nth(3)).toHaveText(STAFF.name);

    await staff.getByPlaceholder('Search Invoice..').fill(String(invoice.id));
    await expect(staff.getByText('No invoices.')).toBeVisible();

    await staff.goto(`/invoices/${invoice.id}`);
    await expect(staff.getByTestId('invoice-not-found')).toHaveText('Invoice not found.');
    await expect(staff).toHaveURL(new RegExp(`/invoices/${invoice.id}$`));
    await context.close();
});

test('invoice detail of a missing invoice says not found', async ({ page }) => {
    await login(page, ADMIN);
    await page.goto('/invoices/999999');
    await expect(page.getByTestId('invoice-not-found')).toHaveText('Invoice not found.');
    await expect(page.getByRole('link', { name: 'Back to invoices' })).toBeVisible();
});

test('dashboard: tiles, low stock list and its link to products', async ({ page }) => {
    const name = `E2E Low Stock ${stamp()}`;
    await login(page, ADMIN);
    await createProduct(page, name, { price: 1000, stock: 0 });

    await page.goto('/');
    await expect(page.getByTestId('tile-revenue')).toContainText("Today's revenue");
    await expect(page.getByTestId('tile-revenue').locator('.title')).toHaveText(/₫/);
    await expect(page.getByTestId('tile-invoices')).toContainText("Today's invoices");
    await expect(page.getByTestId('tile-invoices').locator('.title')).toHaveText(/^\s*\d+\s*$/);
    await expect(page.getByTestId('tile-low-stock')).toContainText('Low stock products');
    await expect(page.getByTestId('tile-low-stock').locator('.title')).toHaveText(/^\s*[1-9]\d*\s*$/);

    const card = page.getByTestId('low-stock-card');
    await expect(card).toContainText('Low stock (≤ 5)');
    const row = card.getByRole('row').filter({ hasText: name });
    await expect(row).toContainText('Stock: 0');

    await row.getByRole('link', { name: `View ${name}` }).click();
    await expect(page).toHaveURL(/\/products\?search=/);
    await expect(page.getByPlaceholder('Search Product..')).toHaveValue(name);
    await expect(page.getByRole('cell', { name, exact: true })).toBeVisible();
    await expect(page.getByRole('cell', { name: 'Mineral Water 500ml', exact: true })).toHaveCount(0);

    // The sidebar link (no ?search=) on the same page clears the filter.
    await sidebar(page).getByRole('link', { name: 'Product', exact: true }).click();
    await expect(page).toHaveURL(/\/products$/);
    await expect(page.getByPlaceholder('Search Product..')).toHaveValue('');
    await expect(page.getByRole('cell', { name: 'Mineral Water 500ml', exact: true })).toBeVisible();

    // Quick link to the Sale screen.
    await page.goto('/');
    await page.getByTestId('tile-new-sale').click();
    await expect(page).toHaveURL(/\/sale$/);
});
