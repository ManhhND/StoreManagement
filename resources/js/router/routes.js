import AppLayout from '@/layouts/AppLayout.vue';

/**
 * meta.requiresAuth: signed-in users only (set on the layout and inherited
 * by its children; Vue Router merges parent meta into to.meta).
 * meta.role: 'admin' for admin-only screens. meta.guest: signed-out only.
 * meta.title: browser tab title.
 */
export const routes = [
    {
        path: '/login',
        name: 'login',
        component: () => import('@/pages/LoginPage.vue'),
        meta: { guest: true, title: 'Sign In' },
    },
    {
        // Full-screen POS, no layout (as in the old app).
        path: '/sale',
        name: 'sale',
        component: () => import('@/pages/SalePage.vue'),
        meta: { requiresAuth: true, title: 'Sale' },
    },
    {
        path: '/',
        component: AppLayout,
        meta: { requiresAuth: true },
        children: [
            { path: '', name: 'dashboard', component: () => import('@/pages/DashboardPage.vue'), meta: { title: 'Dashboard' } },
            { path: 'products', name: 'products', component: () => import('@/pages/ProductsPage.vue'), meta: { title: 'Products' } },
            { path: 'product-types', name: 'product-types', component: () => import('@/pages/ProductTypesPage.vue'), meta: { title: 'Product Types' } },
            { path: 'vendors', name: 'vendors', component: () => import('@/pages/VendorsPage.vue'), meta: { title: 'Vendors' } },
            { path: 'customers', name: 'customers', component: () => import('@/pages/CustomersPage.vue'), meta: { title: 'Customers' } },
            { path: 'users', name: 'users', component: () => import('@/pages/UsersPage.vue'), meta: { role: 'admin', title: 'Users' } },
            { path: 'invoices', name: 'invoices', component: () => import('@/pages/InvoicesPage.vue'), meta: { title: 'Invoices' } },
            {
                path: 'invoices/:id(\\d+)',
                name: 'invoice-detail',
                component: () => import('@/pages/InvoiceDetailPage.vue'),
                props: (route) => ({ id: Number(route.params.id) }),
                meta: { title: 'Invoice' },
            },
            { path: 'profile', name: 'profile', component: () => import('@/pages/ProfilePage.vue'), meta: { title: 'Profile' } },
        ],
    },
    {
        path: '/:pathMatch(.*)*',
        name: 'not-found',
        component: () => import('@/pages/NotFoundPage.vue'),
        meta: { title: 'Not Found' },
    },
];
