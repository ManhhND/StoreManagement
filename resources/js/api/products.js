import { createResourceApi } from './resource';

/** /api/products: list(params), get(id), create(data), update(id, data), remove(id). */
export default createResourceApi('/api/products');
