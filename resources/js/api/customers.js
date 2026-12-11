import { createResourceApi } from './resource';

/** /api/customers: list(params), get(id), create(data), update(id, data), remove(id). */
export default createResourceApi('/api/customers');
