<script setup>
import { computed, reactive, ref } from 'vue';
import vendorsApi from '@/api/vendors';
import ConfirmDelete from '@/components/ConfirmDelete.vue';
import DataTable from '@/components/DataTable.vue';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import Pagination from '@/components/Pagination.vue';
import SearchBox from '@/components/SearchBox.vue';
import { notifySuccess } from '@/composables/useNotifications';
import { useResource } from '@/composables/useResource';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
const { rows, meta, loading, search, page, errors, saving, save, remove, resetErrors } = useResource(vendorsApi);

const columns = [
    { key: 'id', label: 'ID' },
    { key: 'name', label: 'Vendor Name' },
    { key: 'address', label: 'Vendor Address' },
    { key: 'phone', label: 'Vendor Phone' },
];

// Add / edit modal
const modalOpen = ref(false);
const editingId = ref(null);
const form = reactive({ name: '', address: '', phone: '' });

function openCreate() {
    editingId.value = null;
    Object.assign(form, { name: '', address: '', phone: '' });
    resetErrors();
    modalOpen.value = true;
}

function openEdit(row) {
    editingId.value = row.id;
    Object.assign(form, { name: row.name, address: row.address ?? '', phone: row.phone ?? '' });
    resetErrors();
    modalOpen.value = true;
}

async function submit() {
    const creating = editingId.value === null;
    const ok = await save(
        { name: form.name, address: form.address || null, phone: form.phone || null },
        editingId.value,
    );
    if (ok) {
        modalOpen.value = false;
        notifySuccess(creating ? 'Vendor created.' : 'Vendor updated.');
    }
}

// Delete confirmation (409 when the vendor still has products: shown by the api client)
const deleting = ref(null);
const deleteMessage = computed(() =>
    deleting.value ? `Are you sure you want to delete vendor "${deleting.value.name}"?` : '',
);

async function confirmDelete() {
    const ok = await remove(deleting.value.id);
    deleting.value = null;
    if (ok) {
        notifySuccess('Vendor deleted.');
    }
}
</script>

<template>
    <div>
        <div class="level">
            <div class="level-left">
                <div class="level-item">
                    <h1 class="title is-4">Vendors</h1>
                </div>
            </div>
            <div class="level-right">
                <div v-if="auth.isAdmin" class="level-item">
                    <button type="button" class="button is-success" @click="openCreate">
                        <span class="icon is-small" aria-hidden="true"><i class="fas fa-plus"></i></span>
                        <span>Add Vendor</span>
                    </button>
                </div>
            </div>
        </div>

        <SearchBox v-model="search" placeholder="Search Vendor.." />
        <hr />

        <DataTable :columns="columns" :rows="rows" :loading="loading">
            <template #cell-address="{ value }">{{ value ?? '' }}</template>
            <template #cell-phone="{ value }">{{ value ?? '' }}</template>
            <template v-if="auth.isAdmin" #actions="{ row }">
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
            :title="editingId === null ? 'Add New Vendor' : 'Edit Vendor'"
            :submit-label="editingId === null ? 'Save' : 'Update'"
            :saving="saving"
            @submit="submit"
            @close="modalOpen = false"
        >
            <FormField v-slot="{ id, invalid }" label="Name" name="name" :errors="errors">
                <input :id="id" v-model="form.name" class="input" :class="{ 'is-danger': invalid }" type="text" placeholder="Name" />
            </FormField>
            <FormField v-slot="{ id, invalid }" label="Address" name="address" :errors="errors">
                <textarea
                    :id="id"
                    v-model="form.address"
                    class="textarea"
                    :class="{ 'is-danger': invalid }"
                    placeholder="Address"
                    rows="3"
                ></textarea>
            </FormField>
            <FormField v-slot="{ id, invalid }" label="Phone" name="phone" :errors="errors">
                <input :id="id" v-model="form.phone" class="input" :class="{ 'is-danger': invalid }" type="tel" placeholder="Phone" />
            </FormField>
        </FormModal>

        <ConfirmDelete
            :open="deleting !== null"
            :busy="saving"
            title="Delete Vendor"
            :message="deleteMessage"
            @confirm="confirmDelete"
            @cancel="deleting = null"
        />
    </div>
</template>
