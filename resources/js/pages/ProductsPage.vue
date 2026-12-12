<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import productTypesApi from '@/api/productTypes';
import productsApi from '@/api/products';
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
import { formatVnd } from '@/utils/format';

/** Stock at or below this is highlighted (same default as the dashboard threshold). */
const LOW_STOCK = 5;

const auth = useAuthStore();
const route = useRoute();
const { rows, meta, loading, search, page, errors, saving, fetch, save, remove, resetErrors } = useResource(productsApi, {
    immediate: false,
});

// The dashboard links here with ?search=<product name>.
const querySearch = () => (typeof route.query.search === 'string' ? route.query.search.trim() : '');
const initialSearch = querySearch();
if (initialSearch) {
    search.value = initialSearch; // the search watcher fetches
} else {
    fetch();
}
// Same page, new ?search= (e.g. sidebar link back to /products): follow it.
watch(
    () => route.query.search,
    () => {
        search.value = querySearch();
    },
);

const columns = [
    { key: 'id', label: 'ID' },
    { key: 'name', label: 'Product Name' },
    { key: 'price', label: 'Price' },
    { key: 'stock', label: 'Quantity' },
    { key: 'product_type', label: 'Type' },
    { key: 'vendor', label: 'Vendor' },
];

// Options for the selects (full lists, docs/API.md: per_page=100).
const productTypes = ref([]);
const vendors = ref([]);
const optionsLoading = ref(false);

async function loadOptions() {
    optionsLoading.value = true;
    try {
        const [types, vendorList] = await Promise.all([
            productTypesApi.list({ per_page: 100 }),
            vendorsApi.list({ per_page: 100 }),
        ]);
        productTypes.value = types.data ?? [];
        vendors.value = vendorList.data ?? [];
    } catch {
        // Errors are reported by the api client interceptor.
    } finally {
        optionsLoading.value = false;
    }
}

// Add / edit modal
const modalOpen = ref(false);
const editingId = ref(null);
const emptyForm = () => ({ name: '', price: '', stock: '', product_type_id: '', vendor_id: '' });
const form = reactive(emptyForm());

function openCreate() {
    editingId.value = null;
    Object.assign(form, emptyForm());
    resetErrors();
    modalOpen.value = true;
    loadOptions();
}

function openEdit(row) {
    editingId.value = row.id;
    Object.assign(form, {
        name: row.name,
        price: row.price,
        stock: row.stock,
        product_type_id: row.product_type_id,
        vendor_id: row.vendor_id,
    });
    resetErrors();
    modalOpen.value = true;
    loadOptions();
}

/** '' (empty input / no choice) → null so the API answers "required". */
const orNull = (value) => (value === '' || value === undefined ? null : value);

async function submit() {
    const creating = editingId.value === null;
    const ok = await save(
        {
            name: form.name,
            price: orNull(form.price),
            stock: orNull(form.stock),
            product_type_id: orNull(form.product_type_id),
            vendor_id: orNull(form.vendor_id),
        },
        editingId.value,
    );
    if (ok) {
        modalOpen.value = false;
        notifySuccess(creating ? 'Product created.' : 'Product updated.');
    }
}

// Delete confirmation
const deleting = ref(null);
const deleteMessage = computed(() =>
    deleting.value ? `Are you sure you want to delete product "${deleting.value.name}"?` : '',
);

async function confirmDelete() {
    const ok = await remove(deleting.value.id);
    deleting.value = null;
    if (ok) {
        notifySuccess('Product deleted.');
    }
}
</script>

<template>
    <div>
        <div class="level">
            <div class="level-left">
                <div class="level-item">
                    <h1 class="title is-4">Products</h1>
                </div>
            </div>
            <div class="level-right">
                <div v-if="auth.isAdmin" class="level-item">
                    <button type="button" class="button is-success" @click="openCreate">
                        <span class="icon is-small" aria-hidden="true"><i class="fas fa-plus"></i></span>
                        <span>Add Product</span>
                    </button>
                </div>
            </div>
        </div>

        <SearchBox v-model="search" placeholder="Search Product.." />
        <hr />

        <DataTable :columns="columns" :rows="rows" :loading="loading">
            <template #cell-price="{ value }">{{ formatVnd(value) }}</template>
            <template #cell-stock="{ value }">
                <span :class="{ 'has-text-danger has-text-weight-semibold': value <= LOW_STOCK }">{{ value }}</span>
            </template>
            <template #cell-product_type="{ value }">{{ value?.name ?? '' }}</template>
            <template #cell-vendor="{ value }">{{ value?.name ?? '' }}</template>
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
            :title="editingId === null ? 'Add New Product' : 'Edit Product'"
            :submit-label="editingId === null ? 'Save' : 'Update'"
            :saving="saving"
            @submit="submit"
            @close="modalOpen = false"
        >
            <FormField v-slot="{ id, invalid }" label="Name" name="name" :errors="errors">
                <input :id="id" v-model="form.name" class="input" :class="{ 'is-danger': invalid }" type="text" placeholder="Name" />
            </FormField>
            <FormField v-slot="{ id, invalid }" label="Product Type" name="product_type_id" :errors="errors">
                <div class="select is-fullwidth" :class="{ 'is-danger': invalid, 'is-loading': optionsLoading }">
                    <select :id="id" v-model="form.product_type_id">
                        <option value="" disabled>Select a product type</option>
                        <option v-for="type in productTypes" :key="type.id" :value="type.id">{{ type.name }}</option>
                    </select>
                </div>
            </FormField>
            <FormField v-slot="{ id, invalid }" label="Price" name="price" :errors="errors">
                <input
                    :id="id"
                    v-model.number="form.price"
                    class="input"
                    :class="{ 'is-danger': invalid }"
                    type="number"
                    min="0"
                    step="1"
                    placeholder="Price"
                />
            </FormField>
            <FormField v-slot="{ id, invalid }" label="Quantity" name="stock" :errors="errors">
                <input
                    :id="id"
                    v-model.number="form.stock"
                    class="input"
                    :class="{ 'is-danger': invalid }"
                    type="number"
                    min="0"
                    step="1"
                    placeholder="Quantity"
                />
            </FormField>
            <FormField v-slot="{ id, invalid }" label="Vendor" name="vendor_id" :errors="errors">
                <div class="select is-fullwidth" :class="{ 'is-danger': invalid, 'is-loading': optionsLoading }">
                    <select :id="id" v-model="form.vendor_id">
                        <option value="" disabled>Select a vendor</option>
                        <option v-for="vendor in vendors" :key="vendor.id" :value="vendor.id">{{ vendor.name }}</option>
                    </select>
                </div>
            </FormField>
        </FormModal>

        <ConfirmDelete
            :open="deleting !== null"
            :busy="saving"
            title="Delete Product"
            :message="deleteMessage"
            @confirm="confirmDelete"
            @cancel="deleting = null"
        />
    </div>
</template>
