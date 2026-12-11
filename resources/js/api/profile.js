import client from './client';

/** Current user's own profile. */
export default {
    /** PUT /api/profile { name, email } → { data: User } */
    update: (data) => client.put('/api/profile', data).then((r) => r.data),
    /** PUT /api/profile/password { current_password, password, password_confirmation } → '' (204) */
    updatePassword: (data) => client.put('/api/profile/password', data).then((r) => r.data),
};
