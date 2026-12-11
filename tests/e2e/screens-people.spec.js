import { test, expect } from '@playwright/test';

// Customers, users and profile screens (ticket W3-A).
// Shared seeded database: never edit or delete seed rows (auth.spec.js expects
// "Hi, Administrator"); create uniquely named data instead.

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
/** A phone number no other spec uses. */
const uniquePhone = () => `09${stamp().slice(-9)}`;

test('admin: customers add, edit and delete', async ({ page }) => {
    const name = `E2E Customer ${stamp()}`;
    const phone = uniquePhone();
    const newPhone = uniquePhone();
    await login(page, ADMIN);
    // Newest first: a customer created now is on page 1 whatever other specs left behind.
    const { data: other } = await api(page, 'POST', '/api/customers', {
        name: `E2E Other Customer ${stamp()}`,
        phone: uniquePhone(),
    });
    await sidebar(page).getByRole('link', { name: 'Customer', exact: true }).click();
    await expect(page).toHaveURL(/\/customers$/);
    await expect(page.getByRole('columnheader', { name: 'Customer Email' })).toBeVisible();
    await expect(page.getByRole('cell', { name: other.name, exact: true })).toBeVisible();

    // 422: name and phone are required.
    await page.getByRole('button', { name: 'Add Customer' }).click();
    const dialog = page.getByRole('dialog', { name: 'Add New Customer' });
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(dialog.locator('[data-error-for="name"]')).toBeVisible();
    await expect(dialog.locator('[data-error-for="phone"]')).toBeVisible();

    await dialog.getByLabel('Name').fill(name);
    await dialog.getByLabel('Address').fill('9 Test Road');
    await dialog.getByLabel('Phone').fill(phone);
    await dialog.getByLabel('Email').fill('e2e-customer@example.com');
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(dialog).toHaveCount(0);

    const row = page.getByRole('row').filter({ has: page.getByRole('cell', { name, exact: true }) });
    await expect(row).toContainText('9 Test Road');
    await expect(row).toContainText(phone);
    await expect(row).toContainText('e2e-customer@example.com');

    await page.getByRole('button', { name: `Edit ${name}` }).click();
    const editDialog = page.getByRole('dialog', { name: 'Edit Customer' });
    await editDialog.getByLabel('Phone').fill(newPhone);
    await editDialog.getByRole('button', { name: 'Update' }).click();
    await expect(editDialog).toHaveCount(0);
    await expect(row).toContainText(newPhone);

    await page.getByPlaceholder('Search Customer..').fill(newPhone);
    await expect(page.getByRole('cell', { name: other.name, exact: true })).toHaveCount(0);
    await expect(row).toHaveCount(1);

    await page.getByRole('button', { name: `Delete ${name}` }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Delete' }).click();
    await expect(page.getByRole('cell', { name, exact: true })).toHaveCount(0);

    await api(page, 'DELETE', `/api/customers/${other.id}`);
});

test('staff: customers can be added and edited but not deleted', async ({ page, browser }) => {
    await login(page, STAFF);
    await sidebar(page).getByRole('link', { name: 'Customer', exact: true }).click();
    await expect(page).toHaveURL(/\/customers$/);

    // Staff creates a customer (newest first, so it is on page 1).
    const name = `E2E Staff Customer ${stamp()}`;
    await page.getByRole('button', { name: 'Add Customer' }).click();
    const dialog = page.getByRole('dialog', { name: 'Add New Customer' });
    await dialog.getByLabel('Name').fill(name);
    await dialog.getByLabel('Phone').fill(uniquePhone());
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(dialog).toHaveCount(0);
    await expect(page.getByRole('cell', { name, exact: true })).toBeVisible();

    await expect(page.getByRole('button', { name: 'Add Customer' })).toBeVisible();
    await expect(page.getByRole('button', { name: `Edit ${name}` })).toBeVisible();
    await expect(page.getByRole('button', { name: /^Delete / })).toHaveCount(0);

    // Clean up as admin (staff cannot delete).
    const context = await browser.newContext();
    const admin = await context.newPage();
    await login(admin, ADMIN);
    const found = await api(admin, 'GET', `/api/customers?search=${encodeURIComponent(name)}`);
    await api(admin, 'DELETE', `/api/customers/${found.data[0].id}`);
    await context.close();
});

test('admin: users add a staff member who can sign in, then delete', async ({ page, browser }) => {
    const id = stamp();
    const user = { name: `E2E Staff ${id}`, email: `e2e-staff-${id}@example.com`, password: 'secret-pass-1' };
    await login(page, ADMIN);
    await sidebar(page).getByRole('link', { name: 'User', exact: true }).click();
    await expect(page).toHaveURL(/\/users$/);
    await expect(page.getByRole('columnheader', { name: 'Role' })).toBeVisible();

    await page.getByRole('button', { name: 'Add User' }).click();
    const dialog = page.getByRole('dialog', { name: 'Add New User' });
    await dialog.getByLabel('Name').fill(user.name);
    await dialog.getByLabel('Email').fill(user.email);
    await dialog.getByLabel('Password').fill(user.password);
    await dialog.getByLabel('Role').selectOption('staff');
    await dialog.getByRole('button', { name: 'Save' }).click();
    await expect(dialog).toHaveCount(0);

    const row = page.getByRole('row').filter({ has: page.getByRole('cell', { name: user.email, exact: true }) });
    await expect(row).toContainText(user.name);
    await expect(row).toContainText('staff');

    // The new account signs in (separate browser context = separate session).
    const other = await browser.newContext();
    const otherPage = await other.newPage();
    await login(otherPage, user);
    await expect(sidebar(otherPage).getByRole('link', { name: 'User', exact: true })).toHaveCount(0);
    await other.close();

    // Editing another user shows the optional New Password field.
    await page.getByRole('button', { name: `Edit ${user.name}` }).click();
    const editDialog = page.getByRole('dialog', { name: 'Edit User' });
    await expect(editDialog.getByLabel('New Password')).toBeVisible();
    await expect(editDialog.getByLabel('Role')).toHaveValue('staff');
    await editDialog.getByRole('button', { name: 'Cancel' }).click();

    await page.getByRole('button', { name: `Delete ${user.name}` }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Delete' }).click();
    await expect(page.getByRole('cell', { name: user.email, exact: true })).toHaveCount(0);
});

test('admin: own row has no delete button and no password field', async ({ page }) => {
    await login(page, ADMIN);
    await page.goto('/users');
    await page.getByPlaceholder('Search User..').fill(ADMIN.email);

    const row = page.getByRole('row').filter({ has: page.getByRole('cell', { name: ADMIN.email, exact: true }) });
    await expect(row).toHaveCount(1);
    await expect(row.getByRole('button', { name: `Edit ${ADMIN.name}` })).toBeVisible();
    await expect(row.getByRole('button', { name: /^Delete / })).toHaveCount(0);

    await row.getByRole('button', { name: `Edit ${ADMIN.name}` }).click();
    const dialog = page.getByRole('dialog', { name: 'Edit User' });
    await expect(dialog.getByLabel('Name')).toHaveValue(ADMIN.name);
    await expect(dialog.getByLabel('New Password')).toHaveCount(0);
    await expect(dialog.getByTestId('self-password-note')).toHaveText('Change your own password on the Profile page.');

    // Saving without changes keeps the session and the header name.
    await dialog.getByRole('button', { name: 'Update' }).click();
    await expect(dialog).toHaveCount(0);
    await expect(page.getByTestId('user-greeting')).toHaveText(`Hi, ${ADMIN.name}`);

    // The note links to the Profile page.
    await row.getByRole('button', { name: `Edit ${ADMIN.name}` }).click();
    await dialog.getByRole('link', { name: 'Profile page' }).click();
    await expect(page).toHaveURL(/\/profile$/);
});

test('profile: rename updates the header; wrong current password shows the error', async ({ page, browser }) => {
    const id = stamp();
    const user = { name: `E2E Profile ${id}`, email: `e2e-profile-${id}@example.com`, password: 'secret-pass-1' };

    // An own account for this test (the seed accounts keep their names).
    await login(page, ADMIN);
    const { data: created } = await api(page, 'POST', '/api/users', { ...user, role: 'staff' });

    const context = await browser.newContext();
    const me = await context.newPage();
    await login(me, user);
    await me.getByTestId('user-menu').hover();
    await me.getByRole('link', { name: 'Profile' }).click();
    await expect(me).toHaveURL(/\/profile$/);

    const profileForm = me.getByRole('form', { name: 'Profile' });
    await expect(profileForm.getByLabel('Name')).toHaveValue(user.name);
    await expect(profileForm.getByLabel('Email')).toHaveValue(user.email);

    // 422 under the field.
    await profileForm.getByLabel('Email').fill('not-an-email');
    await profileForm.getByRole('button', { name: 'Save Changes' }).click();
    await expect(profileForm.locator('[data-error-for="email"]')).toBeVisible();

    const newName = `E2E Renamed ${id}`;
    await profileForm.getByLabel('Name').fill(newName);
    await profileForm.getByLabel('Email').fill(user.email);
    await profileForm.getByRole('button', { name: 'Save Changes' }).click();
    await expect(me.getByTestId('user-greeting')).toHaveText(`Hi, ${newName}`);
    await expect(me.getByTestId('app-notification').filter({ hasText: 'Profile updated.' })).toBeVisible();
    await expect(profileForm.locator('[data-error-for="email"]')).toHaveCount(0);

    // Wrong current password.
    const passwordForm = me.getByRole('form', { name: 'Change password' });
    await passwordForm.getByLabel('Current Password').fill('wrong-password');
    await passwordForm.getByLabel('New Password', { exact: true }).fill('another-pass-2');
    await passwordForm.getByLabel('Confirm New Password').fill('another-pass-2');
    await passwordForm.getByRole('button', { name: 'Change Password' }).click();
    await expect(passwordForm.locator('[data-error-for="current_password"]')).toBeVisible();

    // Right current password: fields cleared, still signed in.
    await passwordForm.getByLabel('Current Password').fill(user.password);
    await passwordForm.getByRole('button', { name: 'Change Password' }).click();
    await expect(me.getByTestId('app-notification').filter({ hasText: 'Password changed.' })).toBeVisible();
    await expect(passwordForm.getByLabel('Current Password')).toHaveValue('');
    await expect(passwordForm.getByLabel('New Password', { exact: true })).toHaveValue('');
    await expect(passwordForm.locator('[data-error-for="current_password"]')).toHaveCount(0);

    await me.reload();
    await expect(me.getByTestId('user-greeting')).toHaveText(`Hi, ${newName}`);
    await context.close();

    await api(page, 'DELETE', `/api/users/${created.id}`);
});

test('admin: demoting yourself goes to the dashboard without an error', async ({ page, browser }) => {
    const id = stamp();
    const second = { name: `E2E Admin ${id}`, email: `e2e-admin-${id}@example.com`, password: 'secret-pass-1' };

    // A second admin (the seed admin keeps its role).
    await login(page, ADMIN);
    const { data: created } = await api(page, 'POST', '/api/users', { ...second, role: 'admin' });

    const context = await browser.newContext();
    const me = await context.newPage();
    await login(me, second);
    await sidebar(me).getByRole('link', { name: 'User', exact: true }).click();
    await me.getByPlaceholder('Search User..').fill(second.email);
    const row = me.getByRole('row').filter({ has: me.getByRole('cell', { name: second.email, exact: true }) });
    await row.getByRole('button', { name: `Edit ${second.name}` }).click();

    const dialog = me.getByRole('dialog', { name: 'Edit User' });
    await dialog.getByLabel('Role').selectOption('staff');
    await dialog.getByRole('button', { name: 'Update' }).click();

    await expect(me).toHaveURL(/\/$/);
    await expect(me.getByTestId('app-notification').filter({ hasText: 'User updated.' })).toBeVisible();
    await expect(sidebar(me).getByRole('link', { name: 'User', exact: true })).toHaveCount(0);
    await expect(me.locator('[data-testid="app-notification"].is-danger')).toHaveCount(0);
    await context.close();

    await api(page, 'DELETE', `/api/users/${created.id}`);
});
