import { defineStore } from 'pinia';
import authApi, { ensureCsrfCookie } from '@/api/auth';

/**
 * Current signed-in user (Sanctum cookie session).
 * `this.router` is injected by a Pinia plugin in app.js.
 */
export const useAuthStore = defineStore('auth', {
    state: () => ({
        /** @type {null|{id:number,name:string,email:string,role:'admin'|'staff'}} */
        user: null,
        /** true once GET /api/user has been asked (whatever the answer) */
        checked: false,
    }),

    getters: {
        isAuthenticated: (state) => state.user !== null,
        isAdmin: (state) => state.user?.role === 'admin',
    },

    actions: {
        /** Asks the server who is signed in. Never redirects; 401 (or any error) means "no user". */
        async fetchUser() {
            try {
                const { data } = await authApi.me();
                this.user = data;
            } catch {
                this.user = null;
            } finally {
                this.checked = true;
            }
            return this.user;
        },

        /** Throws the axios error on failure (422 credentials, 429 throttled) for the form to show. */
        async login(email, password, remember = false) {
            await ensureCsrfCookie();
            const { data } = await authApi.login({ email, password, remember });
            this.user = data;
            this.checked = true;
            return data;
        },

        async logout() {
            try {
                await authApi.logout();
            } catch {
                // Session already gone (401) or server error: the client still signs out.
            } finally {
                this.clear();
                await this.router?.push({ name: 'login' });
            }
        },

        /** Forget the user locally (session expired). */
        clear() {
            this.user = null;
            this.checked = true;
        },
    },
});
