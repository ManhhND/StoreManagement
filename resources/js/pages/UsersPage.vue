<script setup>
import { computed, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import usersApi from '@/api/users';
import ConfirmDelete from '@/components/ConfirmDelete.vue';
import DataTable from '@/components/DataTable.vue';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import Pagination from '@/components/Pagination.vue';
import SearchBox from '@/components/SearchBox.vue';
import { notifySuccess } from '@/composables/useNotifications';
import { useResource } from '@/composables/useResource';
import { useAuthStore } from '@/stores/auth';

// Admin only (route meta.role). 409 "last admin" and 403 "delete yourself" are shown by the api client.
const auth = useAuthStore();
const router = useRouter();
const { rows, meta, loading, search, page, errors, saving, save, remove, resetErrors } = useResource(usersApi);

const columns = [
    { key: 'id', label: 'ID' },
    { key: 'name', label: 'User Name' },
    { key: 'email', label: 'User Email' },
    { key: 'role', label: 'Role' },
];

const roles = [
    { value: 'admin', label: 'Admin' },
    { value: 'staff', label: 'Staff' },
];

const isSelf = (row) => row.id === auth.user?.id;

// Add / edit modal
const modalOpen = ref(false);
const editingId = ref(null);
const emptyForm = () => ({ name: '', email: '', password: '', role: 'staff' });
const form = reactive(emptyForm());

/**
 * Editing your own account: the password is changed on the Profile page
 * (changing it here would end the current session on the server).
 */
const editingSelf = computed(() => editingId.value !== null && editingId.value === auth.user?.id);

function openCreate() {
    editingId.value = null;
    Object.assign(form, emptyForm());
    resetErrors();
    modalOpen.value = true;
}

function openEdit(row) {
    editingId.value = row.id;
    Object.assign(form, { name: row.name, email: row.email, password: '', role: row.role });
    resetErrors();
    modalOpen.value = true;
}

async function submit() {
    const creating = editingId.value === null;
    const self = editingSelf.value;
    const payload = { name: form.name, email: form.email, role: form.role };
    if (creating) {
        payload.password = form.password;
    } else if (!self) {
        payload.password = form.password || null; // blank keeps the current password
    }

    if (self && form.role !== 'admin') {
        await demoteSelf(payload);
        return;
    }

    const ok = await save(payload, editingId.value);
    if (!ok) {
        return;
    }

    modalOpen.value = false;
    notifySuccess(creating ? 'User created.' : 'User updated.');

    if (self) {
        await auth.fetchUser(); // the header shows the new name
    }
}

/**
 * Demoting yourself: after the update this account may no longer list users
 * (GET /api/users → 403), so skip useResource's reload and leave the screen.
 */
async function demoteSelf(payload) {
    saving.value = true;
    resetErrors();
    try {
        await usersApi.update(editingId.value, payload);
    } catch (e) {
        // 409 "last admin" is notified by the api client; 422 goes under the fields.
        if (e?.response?.status === 422) {
            errors.value = e.response.data?.errors ?? {};
        }
        return;
    } finally {
        saving.value = false;
    }

    modalOpen.value = false;
    await auth.fetchUser();
    notifySuccess('User updated.');
    await router.push('/');
}

// Delete confirmation (never offered on your own row: the API answers 403)
const deleting = ref(null);
const deleteMessage = computed(() =>
    deleting.value ? `Are you sure you want to delete user "${deleting.value.name}"?` : '',
);

async function confirmDelete() {
    const ok = await remove(deleting.value.id);
    deleting.value = null;
    if (ok) {
        notifySuccess('User deleted.');
    }
}
</script>

<template>
    <div>
        <div class="level">
            <div class="level-left">
                <div class="level-item">
                    <h1 class="title is-4">Users</h1>
                </div>
            </div>
            <div class="level-right">
                <div class="level-item">
                    <button type="button" class="button is-success" @click="openCreate">
                        <span class="icon is-small" aria-hidden="true"><i class="fas fa-plus"></i></span>
                        <span>Add User</span>
                    </button>
                </div>
            </div>
        </div>

        <SearchBox v-model="search" placeholder="Search User.." />
        <hr />

        <DataTable :columns="columns" :rows="rows" :loading="loading">
            <template #cell-name="{ row, value }">
                {{ value }}
                <span v-if="isSelf(row)" class="tag is-light">You</span>
            </template>
            <template #cell-role="{ value }">
                <span class="tag" :class="value === 'admin' ? 'is-warning' : 'is-light'">{{ value }}</span>
            </template>
            <template #actions="{ row }">
                <div class="buttons are-small is-flex-wrap-nowrap">
                    <button
                        type="button"
                        class="button is-info is-outlined"
                        :aria-label="`Edit ${row.name}`"
                        title="Edit"
                        @click="openEdit(row)"
                    >
                        <span class="icon is-small" aria-hidden="true"><i class="fas fa-edit"></i></span>
                    </button>
                    <button
                        v-if="!isSelf(row)"
                        type="button"
                        class="button is-danger is-outlined"
                        :aria-label="`Delete ${row.name}`"
                        title="Delete"
                        @click="deleting = row"
                    >
                        <span class="icon is-small" aria-hidden="true"><i class="fas fa-times"></i></span>
                    </button>
                </div>
            </template>
        </DataTable>

        <Pagination :meta="meta" @change="page = $event" />

        <FormModal
            :open="modalOpen"
            :title="editingId === null ? 'Add New User' : 'Edit User'"
            :submit-label="editingId === null ? 'Save' : 'Update'"
            :saving="saving"
            @submit="submit"
            @close="modalOpen = false"
        >
            <FormField v-slot="{ id, invalid }" label="Name" name="name" :errors="errors">
                <input :id="id" v-model="form.name" class="input" :class="{ 'is-danger': invalid }" type="text" placeholder="Name" />
            </FormField>
            <FormField v-slot="{ id, invalid }" label="Email" name="email" :errors="errors">
                <input :id="id" v-model="form.email" class="input" :class="{ 'is-danger': invalid }" type="email" placeholder="Email" />
            </FormField>
            <FormField v-if="editingId === null" v-slot="{ id, invalid }" label="Password" name="password" :errors="errors">
                <input
                    :id="id"
                    v-model="form.password"
                    class="input"
                    :class="{ 'is-danger': invalid }"
                    type="password"
                    placeholder="Password"
                    autocomplete="new-password"
                />
            </FormField>
            <FormField v-slot="{ id, invalid }" label="Role" name="role" :errors="errors">
                <div class="select is-fullwidth" :class="{ 'is-danger': invalid }">
                    <select :id="id" v-model="form.role">
                        <option v-for="role in roles" :key="role.value" :value="role.value">{{ role.label }}</option>
                    </select>
                </div>
            </FormField>
            <template v-if="editingId !== null">
                <p v-if="editingSelf" class="help" data-testid="self-password-note">
                    Change your own password on the
                    <router-link to="/profile" @click="modalOpen = false">Profile page</router-link>.
                </p>
                <FormField
                    v-else
                    v-slot="{ id, invalid }"
                    label="New Password"
                    name="password"
                    :errors="errors"
                    help="Leave blank to keep the current password."
                >
                    <input
                        :id="id"
                        v-model="form.password"
                        class="input"
                        :class="{ 'is-danger': invalid }"
                        type="password"
                        placeholder="Enter new password"
                        autocomplete="new-password"
                    />
                </FormField>
            </template>
        </FormModal>

        <ConfirmDelete
            :open="deleting !== null"
            :busy="saving"
            title="Delete User"
            :message="deleteMessage"
            @confirm="confirmDelete"
            @cancel="deleting = null"
        />
    </div>
</template>
