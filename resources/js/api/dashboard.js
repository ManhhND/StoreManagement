import client from './client';

/** GET /api/dashboard: { data: { today_revenue, today_invoice_count, low_stock_threshold, low_stock_products } }. */
export default {
    get: () => client.get('/api/dashboard').then((r) => r.data),
};
