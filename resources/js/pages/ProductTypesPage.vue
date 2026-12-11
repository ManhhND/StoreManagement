<script setup>
// Reference CRUD screen for the shared components (template for ticket W3-A).
import { computed, reactive, ref } from 'vue';
import productTypesApi from '@/api/productTypes';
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
const { rows, meta, loading, search, page, errors, saving, save, remove, resetErrors } = useResource(productTypesApi);

const columns = [
    { key: 'id', label: 'ID' },
    { key: 'name', label: 'Type Name' },
    { key: 'description', label: 'Description' },
];

// Add / edit modal
const modalOpen = ref(false);
const editingId = ref(null);
const form = reactive({ name: '', description: '' });

function openCreate() {
    editingId.value = null;
    Object.assign(form, { name: '', description: '' });
    resetErrors();
    modalOpen.value = true;
}

function openEdit(row) {
    editingId.value = row.id;
    Object.assign(form, { name: row.name, description: row.description ?? '' });
    resetErrors();
    modalOpen.value = true;
}

async function submit() {
    const creating = editingId.value === null;
    const ok = await save({ name: form.name, description: form.description || null }, editingId.value);
    if (ok) {
        modalOpen.value = false;
        notifySuccess(creating ? 'Product type created.' : 'Product type updated.');
    }
}

// Delete confirmation
const deleting = ref(null);
const deleteMessage = computed(() =>
    deleting.value ? `Are you sure you want to delete product type "${deleting.value.name}"?` : '',
);

async function confirmDelete() {
    const ok = await remove(deleting.value.id);
    deleting.value = null;
    if (ok) {
        notifySuccess('Product type deleted.');
    }
}
</script>

<template>
    <div>
        <div class="level">
            <div class="level-left">
                <div class="level-item">
                    <h1 class="title is-4">Product Types</h1>
                </div>
            </div>
            <div class="level-right">
                <div v-if="auth.isAdmin" class="level-item">
                    <button type="button" class="button is-success" @click="openCreate">
                        <span class="icon is-small" aria-hidden="true"><i class="fas fa-plus"></i></span>
                        <span>Add Product Type</span>
                    </button>
                </div>
            </div>
        </div>

        <SearchBox v-model="search" placeholder="Search Type.." />
        <hr />

        <DataTable :columns="columns" :rows="rows" :loading="loading">
            <template #cell-description="{ value }">{{ value ?? '' }}</template>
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
            :title="editingId === null ? 'Add New Product Type' : 'Edit Product Type'"
            :submit-label="editingId === null ? 'Save' : 'Update'"
            :saving="saving"
            @submit="submit"
            @close="modalOpen = false"
        >
            <FormField v-slot="{ id, invalid }" label="Name" name="name" :errors="errors">
                <input :id="id" v-model="form.name" class="input" :class="{ 'is-danger': invalid }" type="text" placeholder="Name" />
            </FormField>
            <FormField v-slot="{ id, invalid }" label="Description" name="description" :errors="errors">
                <textarea
                    :id="id"
                    v-model="form.description"
                    class="textarea"
                    :class="{ 'is-danger': invalid }"
                    placeholder="Description"
                    rows="6"
                ></textarea>
            </FormField>
        </FormModal>

        <ConfirmDelete
            :open="deleting !== null"
            :busy="saving"
            title="Delete Product Type"
            :message="deleteMessage"
            @confirm="confirmDelete"
            @cancel="deleting = null"
        />
    </div>
</template>
