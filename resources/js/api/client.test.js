import { AxiosError } from 'axios';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { clearNotifications, useNotifications } from '@/composables/useNotifications';
import client, { configureClient } from './client';

/** Fake adapter: answers each request with the next queued [status, data]. */
function respondWith(...answers) {
    const calls = [];
    client.defaults.adapter = async (config) => {
        calls.push(`${config.method.toUpperCase()} ${config.url}`);
        const [status, data = {}] = answers.shift() ?? [200, {}];
        const response = { status, data, headers: {}, config, statusText: '' };
        if (status >= 400) {
            throw new AxiosError(`status ${status}`, 'ERR_BAD_RESPONSE', config, null, response);
        }
        return response;
    };
    return calls;
}

const { notifications } = useNotifications();
const messages = () => notifications.map((n) => n.message);

describe('api client interceptor', () => {
    let onUnauthorized;

    beforeEach(() => {
        clearNotifications();
        onUnauthorized = vi.fn();
        configureClient({ onUnauthorized });
    });

    afterEach(() => {
        delete client.defaults.adapter;
    });

    it('sends the SPA headers and cookies', () => {
        expect(client.defaults.withCredentials).toBe(true);
        expect(client.defaults.withXSRFToken).toBe(true);
        expect(client.defaults.headers.Accept).toBe('application/json');
        expect(client.defaults.headers['X-Requested-With']).toBe('XMLHttpRequest');
    });

    it('401 calls the unauthorized handler and still rejects', async () => {
        respondWith([401, { message: 'Unauthenticated.' }]);

        await expect(client.get('/api/products')).rejects.toMatchObject({ response: { status: 401 } });
        expect(onUnauthorized).toHaveBeenCalledTimes(1);
    });

    it('401 on the session check does not redirect', async () => {
        respondWith([401, { message: 'Unauthenticated.' }]);

        await expect(client.get('/api/user', { skipAuthRedirect: true })).rejects.toBeTruthy();
        expect(onUnauthorized).not.toHaveBeenCalled();
    });

    it('419 refreshes the CSRF cookie and retries once', async () => {
        const calls = respondWith([419, { message: 'CSRF token mismatch.' }], [204], [201, { data: { id: 9 } }]);

        const response = await client.post('/api/product-types', { name: 'X' });

        expect(response.status).toBe(201);
        expect(calls).toEqual(['POST /api/product-types', 'GET /sanctum/csrf-cookie', 'POST /api/product-types']);
    });

    it('419 twice gives up', async () => {
        const calls = respondWith([419], [204], [419]);

        await expect(client.post('/api/product-types', {})).rejects.toMatchObject({ response: { status: 419 } });
        expect(calls).toHaveLength(3);
    });

    it('409 and 403 show the server message as a notification', async () => {
        respondWith([409, { message: 'This product type still has products.' }], [403, { message: 'This action is unauthorized.' }]);

        await expect(client.delete('/api/product-types/1')).rejects.toBeTruthy();
        await expect(client.delete('/api/users/1')).rejects.toBeTruthy();

        expect(messages()).toEqual(['This product type still has products.', 'This action is unauthorized.']);
    });

    it('422 is left to the form', async () => {
        respondWith([422, { message: 'Invalid.', errors: { name: ['The name field is required.'] } }]);

        await expect(client.post('/api/product-types', {})).rejects.toMatchObject({ response: { status: 422 } });
        expect(messages()).toEqual([]);
    });

    it('silent requests show nothing', async () => {
        respondWith([409, { message: 'Conflict.' }]);

        await expect(client.post('/x', {}, { silent: true })).rejects.toBeTruthy();
        expect(messages()).toEqual([]);
    });
});
