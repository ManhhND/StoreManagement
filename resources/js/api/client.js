import axios from 'axios';
import { notifyError } from '@/composables/useNotifications';

/**
 * The single axios instance for the SPA (Sanctum cookie session, same origin).
 * Components never import axios; they go through the modules in api/.
 *
 * Extra per-request config understood by the interceptor:
 *   - skipAuthRedirect: a 401 does not trigger the "session expired" handler
 *     (used by the session check GET /api/user).
 *   - silent: no global notification for this request (the caller shows it).
 */
const client = axios.create({
    baseURL: '/',
    withCredentials: true,
    withXSRFToken: true,
    headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    },
});

export function ensureCsrfCookie() {
    return client.get('/sanctum/csrf-cookie', { silent: true });
}

let onUnauthorized = () => {};

/**
 * Called once from app.js so the client does not import the router or the
 * auth store (which would create an import cycle).
 *
 * @param {{ onUnauthorized?: () => void }} handlers
 */
export function configureClient(handlers = {}) {
    onUnauthorized = handlers.onUnauthorized ?? (() => {});
}

function messageOf(error, fallback) {
    return error.response?.data?.message || fallback;
}

export async function handleResponseError(error) {
    const config = error.config ?? {};
    const status = error.response?.status;

    if (status === 401) {
        if (!config.skipAuthRedirect) {
            onUnauthorized();
        }
    } else if (status === 419 && !config._retriedCsrf) {
        // Session cookie rotated or XSRF token stale: refresh it and retry once.
        config._retriedCsrf = true;
        await ensureCsrfCookie();
        return client.request(config);
    } else if (!config.silent) {
        if (status === 403) {
            notifyError(messageOf(error, 'You are not allowed to do this.'));
        } else if (status === 409) {
            notifyError(messageOf(error, 'This action conflicts with existing data.'));
        } else if (status === 419) {
            notifyError('Your session has expired. Please reload the page.');
        } else if (status === 429) {
            notifyError(messageOf(error, 'Too many attempts. Please wait and try again.'));
        } else if (status >= 500) {
            notifyError(messageOf(error, 'Server error. Please try again.'));
        } else if (!error.response && !axios.isCancel(error)) {
            notifyError('Network error. Check your connection and try again.');
        }
        // 404 is left to the page; 422 is shown under each form field.
    }

    return Promise.reject(error);
}

client.interceptors.response.use((response) => response, handleResponseError);

export default client;
