import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { authGuard } from './guard';
import { routes } from './routes';

vi.mock('@/api/auth', () => ({
    default: { me: vi.fn(), login: vi.fn(), logout: vi.fn() },
    ensureCsrfCookie: vi.fn(),
}));

const { default: authApi } = await import('@/api/auth');

const ADMIN = { id: 1, name: 'Administrator', role: 'admin' };
const STAFF = { id: 2, name: 'Staff Member', role: 'staff' };

function makeRouter() {
    const router = createRouter({ history: createMemoryHistory(), routes });
    router.beforeEach(authGuard);
    return router;
}

function signedInAs(user) {
    if (user) {
        authApi.me.mockResolvedValue({ data: user });
    } else {
        authApi.me.mockRejectedValue({ response: { status: 401 } });
    }
}

describe('route table', () => {
    it('requires auth everywhere except /login and the 404 page', () => {
        const router = makeRouter();
        const paths = ['/', '/sale', '/products', '/product-types', '/vendors', '/customers', '/users', '/invoices', '/invoices/5', '/profile'];
        for (const path of paths) {
            expect(router.resolve(path).meta.requiresAuth, path).toBe(true);
        }
        expect(router.resolve('/login').meta.requiresAuth).toBeUndefined();
        expect(router.resolve('/nope').name).toBe('not-found');
        expect(router.resolve('/nope').meta.requiresAuth).toBeUndefined();
        expect(router.resolve('/users').meta.role).toBe('admin');
    });
});

describe('authGuard', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        vi.clearAllMocks();
    });

    it('sends guests to /login with the requested path', async () => {
        signedInAs(null);
        const router = makeRouter();

        await router.push('/products?search=tea');

        expect(router.currentRoute.value.name).toBe('login');
        expect(router.currentRoute.value.query.redirect).toBe('/products?search=tea');
    });

    it('asks the server only once', async () => {
        signedInAs(ADMIN);
        const router = makeRouter();

        await router.push('/products');
        await router.push('/vendors');

        expect(authApi.me).toHaveBeenCalledTimes(1);
        expect(router.currentRoute.value.name).toBe('vendors');
    });

    it('sends signed-in users away from /login', async () => {
        signedInAs(STAFF);
        const router = makeRouter();

        await router.push('/login');

        expect(router.currentRoute.value.name).toBe('dashboard');
    });

    it('sends staff away from admin-only routes', async () => {
        signedInAs(STAFF);
        const router = makeRouter();

        await router.push('/users');

        expect(router.currentRoute.value.name).toBe('dashboard');
    });

    it('lets admin open admin-only routes', async () => {
        signedInAs(ADMIN);
        const router = makeRouter();

        await router.push('/users');

        expect(router.currentRoute.value.name).toBe('users');
    });

    it('lets guests see /login and the 404 page', async () => {
        signedInAs(null);
        const router = makeRouter();

        await router.push('/login');
        expect(router.currentRoute.value.name).toBe('login');

        await router.push('/does/not/exist');
        expect(router.currentRoute.value.name).toBe('not-found');
    });
});
