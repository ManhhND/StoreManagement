import { useAuthStore } from '@/stores/auth';

/**
 * Global navigation guard. The first navigation asks the server who is
 * signed in (GET /api/user); later navigations use the store.
 */
export async function authGuard(to) {
    const auth = useAuthStore();

    if (!auth.checked) {
        await auth.fetchUser();
    }

    if (to.meta.guest && auth.isAuthenticated) {
        return { name: 'dashboard' };
    }

    if (to.meta.requiresAuth && !auth.isAuthenticated) {
        return { name: 'login', query: { redirect: to.fullPath } };
    }

    if (to.meta.role && auth.user?.role !== to.meta.role) {
        return { name: 'dashboard' };
    }

    return true;
}
