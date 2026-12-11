import { createResourceApi } from './resource';

/** /api/users: list(params), get(id), create(data), update(id, data), remove(id). */
export default createResourceApi('/api/users');
