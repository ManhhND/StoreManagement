import client, { ensureCsrfCookie } from './client';

export { ensureCsrfCookie };

/** Session endpoints (Sanctum SPA). Call ensureCsrfCookie() before login(). */
export default {
    /** POST /login → { data: User }. Errors are shown by the login form, not globally. */
    login: ({ email, password, remember = false }) =>
        client.post('/login', { email, password, remember }, { silent: true }).then((r) => r.data),

    /** POST /logout → '' (204). */
    logout: () => client.post('/logout', null, { skipAuthRedirect: true, silent: true }).then((r) => r.data),

    /** GET /api/user → { data: User }. A 401 here just means "not signed in". */
    me: () => client.get('/api/user', { skipAuthRedirect: true, silent: true }).then((r) => r.data),
};
