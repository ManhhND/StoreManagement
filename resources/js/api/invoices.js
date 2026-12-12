import client from './client';

/**
 * /api/invoices: create and view only (no update, no delete).
 * create() payload: { customer_id, discount, note, items: [{ product_id, quantity }] }.
 */
export default {
    list: (params = {}) => client.get('/api/invoices', { params }).then((r) => r.data),
    get: (id) => client.get(`/api/invoices/${id}`).then((r) => r.data),
    create: (data) => client.post('/api/invoices', data).then((r) => r.data),
};
