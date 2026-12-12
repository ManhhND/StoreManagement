import client from './client';

/**
 * Standard CRUD module for a REST resource (docs/API.md). Every function
 * resolves with response.data: lists give { data, links, meta }, single
 * records give { data }, delete gives '' (204).
 *
 * @param {string} basePath e.g. '/api/product-types'
 */
export function createResourceApi(basePath) {
    return {
        list: (params = {}) => client.get(basePath, { params }).then((r) => r.data),
        get: (id) => client.get(`${basePath}/${id}`).then((r) => r.data),
        create: (data) => client.post(basePath, data).then((r) => r.data),
        update: (id, data) => client.put(`${basePath}/${id}`, data).then((r) => r.data),
        remove: (id) => client.delete(`${basePath}/${id}`).then((r) => r.data),
    };
}
