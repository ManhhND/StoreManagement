import { test as base, expect } from '@playwright/test';

// Sale screen (/sale): the cart lives in the browser and is sent once to
// POST /api/invoices. The E2E database is shared by every spec, so these tests
// never change seeded rows: each one creates its own products (unique names)
// through the API as admin and checks stock / invoices through the API.

const ADMIN = { email: 'admin@example.com', password: 'password', name: 'Administrator' };
const STAFF = { email: 'staff@example.com', password: 'password', name: 'Staff Member' };

let counter = 0;
const unique = (prefix) => `${prefix} ${Date.now()}-${++counter}`;

/**
 * Admin JSON client with its own cookie jar (Sanctum SPA session): the
 * XSRF-TOKEN cookie goes back as X-XSRF-TOKEN, and Referer makes the
 * request "stateful" for Sanctum.
 */
async function createAdminApi(playwright, baseURL) {
    const ctx = await playwright.request.newContext({
        baseURL,
        extraHTTPHeaders: { Accept: 'application/json', Referer: `${baseURL}/` },
    });

    async function xsrf() {
        const { cookies } = await ctx.storageState();
        const cookie = cookies.find((c) => c.name === 'XSRF-TOKEN');
        return cookie ? decodeURIComponent(cookie.value) : '';
    }

    async function call(method, url, data) {
        const headers = method === 'get' ? {} : { 'X-XSRF-TOKEN': await xsrf() };
        const response = await ctx[method](url, { headers, data });
        const body = response.status() === 204 ? null : await response.json();
        return { status: response.status(), body };
    }

    await ctx.get('/sanctum/csrf-cookie');
    const login = await call('post', '/login', { email: ADMIN.email, password: ADMIN.password });
    expect(login.status, 'admin API login').toBe(200);

    const api = {
        get: (url) => call('get', url),
        post: (url, data) => call('post', url, data),
        put: (url, data) => call('put', url, data),
        dispose: () => ctx.dispose(),

        async createProduct({ name = unique('Sale E2E'), price = 7000, stock = 10 } = {}) {
            const types = await api.get('/api/product-types?per_page=100');
            const vendors = await api.get('/api/vendors?per_page=100');
            const created = await api.post('/api/products', {
                name,
                price,
                stock,
                product_type_id: types.body.data[0].id,
                vendor_id: vendors.body.data[0].id,
            });
            expect(created.status, 'create product').toBe(201);
            return created.body.data;
        },

        /** PUT with every field of the product form, some of them changed. */
        async updateProduct(product, changes) {
            const updated = await api.put(`/api/products/${product.id}`, {
                name: product.name,
                price: product.price,
                stock: product.stock,
                product_type_id: product.product_type_id,
                vendor_id: product.vendor_id,
                ...changes,
            });
            expect(updated.status, 'update product').toBe(200);
            return updated.body.data;
        },

        async product(id) {
            const { status, body } = await api.get(`/api/products/${id}`);
            expect(status).toBe(200);
            return body.data;
        },

        async invoice(id) {
            const { status, body } = await api.get(`/api/invoices/${id}`);
            expect(status).toBe(200);
            return body.data;
        },

        async invoiceCount() {
            const { body } = await api.get('/api/invoices?per_page=1');
            return body.meta.total;
        },
    };
    return api;
}

const test = base.extend({
    admin: async ({ playwright, baseURL }, use) => {
        const api = await createAdminApi(playwright, baseURL);
        await use(api);
        await api.dispose();
    },
});

async function signIn(page, user) {
    await page.goto('/login');
    await page.getByPlaceholder('Your Email').fill(user.email);
    await page.getByPlaceholder('Your Password').fill(user.password);
    await page.getByRole('button', { name: 'Sign In' }).click();
    await expect(page.getByTestId('user-greeting')).toHaveText(`Hi, ${user.name}`);
}

async function openSaleAsStaff(page) {
    await signIn(page, STAFF);

    await page.goto('/sale');
    await expect(page.getByTestId('sale-user')).toHaveValue(`User: ${STAFF.name}`);
    await expect(page.getByTestId('cart-empty')).toHaveText('Cart is empty. Search for a product to start.');
}

async function addToCart(page, product) {
    await page.getByTestId('product-search').fill(product.name);
    await page.getByTestId('product-result').filter({ hasText: product.name }).click();
    await expect(page.getByTestId('product-results')).toBeHidden();
    await expect(page.getByTestId('product-search')).toHaveValue('');
    return cartRow(page, product);
}

const cartRow = (page, product) => page.locator(`[data-testid="cart-row"][data-product-id="${product.id}"]`);
const rowError = (page, product) => page.locator(`[data-testid="cart-row-error"][data-product-id="${product.id}"]`);

/** Clicks Save and returns the id from the "Invoice #N saved." banner. */
async function saveInvoice(page) {
    await page.getByTestId('sale-save').click();
    const banner = page.getByTestId('sale-success');
    await expect(banner).toContainText(/Invoice #\d+ saved\./);
    const id = Number((await banner.textContent()).match(/Invoice #(\d+)/)[1]);
    await expect(page.getByTestId('sale-success-total')).toHaveText(/₫$/);
    await expect(page.getByTestId('cart-empty')).toBeVisible();
    return id;
}

// Intl VND format uses non-breaking spaces.
const vnd = (text) => new RegExp(`^${text.replace('.', '\\.')}\\s₫$`);

test('staff sells a product to a customer: stock and invoice are right', async ({ page, admin }) => {
    const product = await admin.createProduct({ price: 7000, stock: 10 });
    await openSaleAsStaff(page);

    const row = await addToCart(page, product);
    await expect(row).toContainText(product.name);
    await row.getByTestId('cart-inc').click();
    await row.getByTestId('cart-inc').click();
    await expect(row.getByTestId('cart-qty')).toHaveValue('3');
    await expect(row.getByTestId('cart-row-total')).toHaveText(vnd('21.000'));

    await page.getByTestId('customer-search').fill('Nguyen Van An');
    await page.getByTestId('customer-result').filter({ hasText: 'Nguyen Van An' }).click();
    await expect(page.getByTestId('customer-name')).toHaveText('Nguyen Van An');

    await page.getByTestId('sale-discount').fill('1000');
    await page.getByTestId('sale-note').fill('Paid in cash');
    await expect(page.getByTestId('sale-subtotal')).toHaveText(vnd('21.000'));
    await expect(page.getByTestId('sale-total')).toHaveText(vnd('20.000'));

    const invoiceId = await saveInvoice(page);

    // Everything is back to a fresh sale.
    await expect(page.getByTestId('customer-name')).toHaveText('Walk-in customer');
    await expect(page.getByTestId('sale-discount')).toHaveValue('');
    await expect(page.getByTestId('sale-note')).toHaveValue('');
    await expect(page.getByTestId('sale-total')).toHaveText(vnd('0'));

    expect((await admin.product(product.id)).stock).toBe(7);

    const invoice = await admin.invoice(invoiceId);
    expect(invoice).toMatchObject({
        subtotal: 21000,
        discount: 1000,
        total: 20000,
        note: 'Paid in cash',
        customer: { name: 'Nguyen Van An' },
        user: { name: STAFF.name },
    });
    expect(invoice.items).toHaveLength(1);
    expect(invoice.items[0]).toMatchObject({ product_id: product.id, quantity: 3, unit_price: 7000, line_total: 21000 });

    // The banner links to the invoice.
    await page.getByTestId('sale-success-link').click();
    await expect(page).toHaveURL(new RegExp(`/invoices/${invoiceId}$`));
});

test('stock sold out meanwhile: the server error shows on the right row and nothing is saved', async ({ page, admin }) => {
    const other = await admin.createProduct({ price: 5000, stock: 50 });
    const product = await admin.createProduct({ price: 9000, stock: 2 });
    await openSaleAsStaff(page);

    await addToCart(page, other);
    const row = await addToCart(page, product);
    await row.getByTestId('cart-inc').click();
    await expect(row.getByTestId('cart-qty')).toHaveValue('2');
    await expect(rowError(page, product)).toHaveCount(0);

    // Someone else sells one before we press Save.
    await admin.updateProduct(product, { stock: 1 });
    const invoicesBefore = await admin.invoiceCount();

    await page.getByTestId('sale-save').click();

    await expect(rowError(page, product)).toContainText(`Only 1 left in stock for "${product.name}".`);
    await expect(row).toHaveClass(/is-invalid/);
    await expect(rowError(page, other)).toHaveCount(0);
    await expect(page.getByTestId('sale-errors')).toBeVisible();
    await expect(page.getByTestId('sale-success')).toHaveCount(0);

    // The cart is kept for the seller to fix.
    await expect(page.getByTestId('cart-row')).toHaveCount(2);
    await expect(row.getByTestId('cart-qty')).toHaveValue('2');

    expect((await admin.product(product.id)).stock).toBe(1);
    expect((await admin.product(other.id)).stock).toBe(50);
    expect(await admin.invoiceCount()).toBe(invoicesBefore);

    // Back to what is in stock: the row is fine again and the sale goes through.
    await row.getByTestId('cart-dec').click();
    await expect(rowError(page, product)).toHaveCount(0);
    await expect(page.getByTestId('sale-errors')).toHaveCount(0);

    const invoiceId = await saveInvoice(page);
    expect((await admin.product(product.id)).stock).toBe(0);
    expect((await admin.invoice(invoiceId)).items.map((i) => [i.product_id, i.quantity])).toEqual([
        [other.id, 1],
        [product.id, 1],
    ]);
});

test('walk-in customer: invoice without a customer, quantity typed in', async ({ page, admin }) => {
    const product = await admin.createProduct({ price: 12000, stock: 20 });
    await openSaleAsStaff(page);

    await expect(page.getByTestId('customer-name')).toHaveText('Walk-in customer');

    // Enter picks the first result.
    await page.getByTestId('product-search').fill(product.name);
    await expect(page.getByTestId('product-result').first()).toContainText(product.name);
    await page.getByTestId('product-search').press('Enter');
    const row = cartRow(page, product);

    await row.getByTestId('cart-qty').fill('4');
    await row.getByTestId('cart-qty').press('Tab');
    await expect(row.getByTestId('cart-row-total')).toHaveText(vnd('48.000'));

    // Not a whole number ≥ 1: the cart keeps 1.
    await row.getByTestId('cart-qty').fill('0');
    await row.getByTestId('cart-qty').press('Tab');
    await expect(row.getByTestId('cart-qty')).toHaveValue('1');
    await row.getByTestId('cart-qty').fill('4');
    await row.getByTestId('cart-qty').press('Tab');

    const invoiceId = await saveInvoice(page);

    const invoice = await admin.invoice(invoiceId);
    expect(invoice.customer).toBeNull();
    expect(invoice).toMatchObject({ subtotal: 48000, discount: 0, total: 48000 });
    expect(invoice.items[0]).toMatchObject({ product_id: product.id, quantity: 4, unit_price: 12000 });
    expect((await admin.product(product.id)).stock).toBe(16);
});

test('discount above the total disables Save', async ({ page, admin }) => {
    const product = await admin.createProduct({ price: 7000, stock: 5 });
    await openSaleAsStaff(page);

    const save = page.getByTestId('sale-save');
    await expect(save).toBeDisabled(); // empty cart

    await addToCart(page, product);
    await expect(save).toBeEnabled();

    await page.getByTestId('sale-discount').fill('8000');
    await expect(page.getByTestId('discount-error')).toHaveText('Discount cannot exceed the total.');
    await expect(save).toBeDisabled();
    await expect(page.getByTestId('sale-total')).toHaveText(vnd('0'));

    // Adding one more makes the discount fit.
    await cartRow(page, product).getByTestId('cart-inc').click();
    await expect(page.getByTestId('discount-error')).toHaveCount(0);
    await expect(save).toBeEnabled();
    await expect(page.getByTestId('sale-total')).toHaveText(vnd('6.000'));

    // What the input shows is what the store kept.
    await page.getByTestId('sale-discount').fill('-5');
    await page.getByTestId('sale-discount').blur();
    await expect(page.getByTestId('sale-discount')).toHaveValue('');
    await expect(page.getByTestId('sale-total')).toHaveText(vnd('14.000'));
    await page.getByTestId('sale-discount').fill('1500.7');
    await page.getByTestId('sale-discount').blur();
    await expect(page.getByTestId('sale-discount')).toHaveValue('1500');
    await expect(page.getByTestId('sale-total')).toHaveText(vnd('12.500'));

    // Removing the line: empty cart, Save disabled again.
    await cartRow(page, product).getByTestId('cart-remove').click();
    await expect(page.getByTestId('cart-empty')).toBeVisible();
    await expect(save).toBeDisabled();
    expect((await admin.product(product.id)).stock).toBe(5);
});

test('a product with no stock shows "Out of stock" and cannot be added', async ({ page, admin }) => {
    const product = await admin.createProduct({ price: 3000, stock: 0 });
    await openSaleAsStaff(page);

    await page.getByTestId('product-search').fill(product.name);
    const result = page.getByTestId('product-result').filter({ hasText: product.name });
    await expect(result).toContainText('Out of stock');
    await expect(result).toContainText('Stock: 0');

    // aria-disabled: Playwright would wait for it to be enabled, so click anyway like a user would.
    await expect(result).toHaveAttribute('aria-disabled', 'true');
    await result.click({ force: true });
    await page.getByTestId('product-search').press('Enter');

    await expect(page.getByTestId('cart-row')).toHaveCount(0);
    await expect(page.getByTestId('cart-empty')).toBeVisible();

    // Esc closes the list.
    await page.getByTestId('product-search').press('Escape');
    await expect(page.getByTestId('product-results')).toBeHidden();
});

test('Enter adds the first result that is in stock', async ({ page, admin }) => {
    const prefix = unique('Sale E2E Enter');
    const inStock = await admin.createProduct({ name: `${prefix} available`, stock: 3 });
    // Newest first: the sold-out one is listed above the available one.
    await admin.createProduct({ name: `${prefix} sold out`, stock: 0 });
    await openSaleAsStaff(page);

    await page.getByTestId('product-search').fill(prefix);
    await expect(page.getByTestId('product-result')).toHaveCount(2);
    await expect(page.getByTestId('product-result').first()).toContainText('Out of stock');
    await page.getByTestId('product-search').press('Enter');

    await expect(page.getByTestId('cart-row')).toHaveCount(1);
    await expect(cartRow(page, inStock)).toContainText(inStock.name);
});

test('the server total is shown when the price changed after adding to the cart', async ({ page, admin }) => {
    const product = await admin.createProduct({ price: 7000, stock: 10 });
    await openSaleAsStaff(page);

    const row = await addToCart(page, product);
    await row.getByTestId('cart-inc').click();
    await expect(page.getByTestId('sale-total')).toHaveText(vnd('14.000'));

    await admin.updateProduct(product, { price: 8000 });

    const invoiceId = await saveInvoice(page);
    await expect(page.getByTestId('sale-success')).toContainText(`Invoice #${invoiceId} saved.`);
    await expect(page.getByTestId('sale-success-total')).toHaveText(vnd('16.000'));
    const invoice = await admin.invoice(invoiceId);
    expect(invoice).toMatchObject({ subtotal: 16000, total: 16000 });
    expect(invoice.items[0]).toMatchObject({ unit_price: 8000, quantity: 2 });
});

test('after a 422 the cart reloads prices: a discount that no longer fits is shown', async ({ page, admin }) => {
    const product = await admin.createProduct({ price: 7000, stock: 10 });
    await openSaleAsStaff(page);

    await addToCart(page, product);
    await page.getByTestId('sale-discount').fill('7000');
    await expect(page.getByTestId('sale-save')).toBeEnabled();

    // Price drops below the discount before Save: the server refuses (422 on discount).
    await admin.updateProduct(product, { price: 5000 });
    const invoicesBefore = await admin.invoiceCount();
    await page.getByTestId('sale-save').click();

    await expect(page.getByTestId('sale-subtotal')).toHaveText(vnd('5.000'));
    await expect(cartRow(page, product).getByTestId('cart-row-total')).toHaveText(vnd('5.000'));
    await expect(page.getByTestId('discount-error')).toHaveText('Discount cannot exceed the total.');
    await expect(page.getByTestId('sale-save')).toBeDisabled();
    await expect(page.getByTestId('sale-success')).toHaveCount(0);
    expect(await admin.invoiceCount()).toBe(invoicesBefore);

    await page.getByTestId('sale-discount').fill('1000');
    const invoiceId = await saveInvoice(page);
    await expect(page.getByTestId('sale-success-total')).toHaveText(vnd('4.000'));
    expect((await admin.invoice(invoiceId)).total).toBe(4000);
});

test('signing out and in as someone else on the same tab starts an empty cart', async ({ page, admin }) => {
    const product = await admin.createProduct({ price: 7000, stock: 10 });
    const sidebar = page.getByRole('navigation', { name: 'Main menu' });
    await openSaleAsStaff(page);

    // A first sale, then the next customer's cart.
    await addToCart(page, product);
    await saveInvoice(page);
    await addToCart(page, product);
    await page.getByTestId('sale-discount').fill('1000');
    await page.getByTestId('sale-note').fill('staff note');

    // Same user leaves /sale and comes back: the cart is kept (also after a saved invoice).
    await page.getByRole('link', { name: 'Home' }).click();
    await expect(page.getByTestId('user-greeting')).toBeVisible();
    await sidebar.getByRole('link', { name: 'Sale' }).click();
    await expect(cartRow(page, product)).toBeVisible();
    await expect(page.getByTestId('sale-discount')).toHaveValue('1000');
    await expect(page.getByTestId('sale-note')).toHaveValue('staff note');

    // Save it, start another cart, and leave without coming back to /sale.
    await saveInvoice(page);
    await addToCart(page, product);
    await page.getByTestId('sale-discount').fill('1000');

    // Sign out and sign in as admin without reloading the tab.
    await page.getByRole('link', { name: 'Home' }).click();
    await page.getByTestId('user-menu').hover();
    await page.getByRole('button', { name: 'Logout' }).click();
    await expect(page).toHaveURL(/\/login$/);
    await page.getByPlaceholder('Your Email').fill(ADMIN.email);
    await page.getByPlaceholder('Your Password').fill(ADMIN.password);
    await page.getByRole('button', { name: 'Sign In' }).click();
    await expect(page.getByTestId('user-greeting')).toHaveText(`Hi, ${ADMIN.name}`);
    await sidebar.getByRole('link', { name: 'Sale' }).click();

    await expect(page.getByTestId('sale-user')).toHaveValue(`User: ${ADMIN.name}`);
    await expect(page.getByTestId('cart-empty')).toBeVisible();
    await expect(page.getByTestId('cart-row')).toHaveCount(0);
    await expect(page.getByTestId('sale-discount')).toHaveValue('');
    await expect(page.getByTestId('sale-note')).toHaveValue('');
    await expect(page.getByTestId('sale-subtotal')).toHaveText(vnd('0'));
    await expect(page.getByTestId('sale-total')).toHaveText(vnd('0'));
    await expect(page.getByTestId('customer-name')).toHaveText('Walk-in customer');
    await expect(page.getByTestId('sale-save')).toBeDisabled();
});

test('session expired while selling: the same user signs in again and keeps the cart', async ({ page, admin }) => {
    const product = await admin.createProduct({ price: 7000, stock: 10 });
    await openSaleAsStaff(page);

    const row = await addToCart(page, product);
    await row.getByTestId('cart-inc').click();
    await page.getByTestId('sale-discount').fill('500');

    // The server answers 401 to Save, as when the session has expired.
    const unauthenticated = (route) =>
        route.request().method() === 'POST'
            ? route.fulfill({ status: 401, contentType: 'application/json', body: JSON.stringify({ message: 'Unauthenticated.' }) })
            : route.continue();
    await page.route('**/api/invoices', unauthenticated);
    await page.getByTestId('sale-save').click();
    await expect(page).toHaveURL((url) => url.pathname === '/login' && url.searchParams.get('redirect') === '/sale');
    await page.unroute('**/api/invoices', unauthenticated);

    await page.getByPlaceholder('Your Email').fill(STAFF.email);
    await page.getByPlaceholder('Your Password').fill(STAFF.password);
    await page.getByRole('button', { name: 'Sign In' }).click();

    await expect(page).toHaveURL(/\/sale$/);
    await expect(page.getByTestId('sale-user')).toHaveValue(`User: ${STAFF.name}`);
    await expect(cartRow(page, product).getByTestId('cart-qty')).toHaveValue('2');
    await expect(page.getByTestId('sale-discount')).toHaveValue('500');

    const invoiceId = await saveInvoice(page);
    expect(await admin.invoice(invoiceId)).toMatchObject({ total: 13500, user: { name: STAFF.name } });
});

test('staff adds a new customer from the sale screen and sells to them', async ({ page, admin }) => {
    const product = await admin.createProduct({ price: 4000, stock: 10 });
    const name = unique('Sale E2E Customer');
    await openSaleAsStaff(page);

    await page.getByTestId('customer-add').click();
    const dialog = page.getByRole('dialog', { name: 'Add New Customer' });

    // 422 under the fields.
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(dialog.locator('[data-error-for="name"]')).toContainText('The name field is required.');
    await expect(dialog.locator('[data-error-for="phone"]')).toContainText('The phone field is required.');

    await dialog.getByLabel('Name').fill(name);
    await dialog.getByLabel('Address').fill('9 Le Duan, HCMC');
    await dialog.getByLabel('Phone number').fill('0909000111');
    await dialog.getByLabel('Email').fill('sale-e2e@example.com');
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(dialog).toHaveCount(0);
    await expect(page.getByTestId('customer-name')).toHaveText(name);
    await expect(page.getByTestId('customer-selected')).toContainText('0909000111');

    // Edit the chosen customer.
    await page.getByTestId('customer-edit').click();
    const edit = page.getByRole('dialog', { name: 'Edit Customer' });
    await expect(edit.getByLabel('Name')).toHaveValue(name);
    await expect(edit.getByLabel('Email')).toHaveValue('sale-e2e@example.com');
    await edit.getByLabel('Phone number').fill('0909000222');
    await edit.getByRole('button', { name: 'Update' }).click();
    await expect(edit).toHaveCount(0);
    await expect(page.getByTestId('customer-selected')).toContainText('0909000222');

    await addToCart(page, product);
    const invoiceId = await saveInvoice(page);

    const invoice = await admin.invoice(invoiceId);
    expect(invoice.customer).toMatchObject({ name, phone: '0909000222' });
    expect(invoice.total).toBe(4000);
});
