import { createRouter, createWebHistory } from 'vue-router';
import { authGuard } from './guard';
import { routes } from './routes';

/** @param {import('vue-router').RouterHistory} history */
export function createAppRouter(history = createWebHistory()) {
    const router = createRouter({
        history,
        routes,
        linkActiveClass: 'is-active',
        scrollBehavior: () => ({ top: 0 }),
    });

    router.beforeEach(authGuard);
    router.afterEach((to) => {
        if (typeof document !== 'undefined') {
            document.title = to.meta.title ? `${to.meta.title} | QLBH` : 'QLBH';
        }
    });

    return router;
}

export default createAppRouter();
