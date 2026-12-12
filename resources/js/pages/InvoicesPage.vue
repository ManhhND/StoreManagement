<script setup>
import invoicesApi from '@/api/invoices';
import DataTable from '@/components/DataTable.vue';
import Pagination from '@/components/Pagination.vue';
import SearchBox from '@/components/SearchBox.vue';
import { useResource } from '@/composables/useResource';
import { formatDateTime, formatVnd } from '@/utils/format';

// Invoices are created on the Sale screen and only viewed here (no edit, no delete).
// Admins see every invoice, staff only their own (filtered by the API).
const { rows, meta, loading, search, page } = useResource(invoicesApi);

const columns = [
    { key: 'id', label: 'Invoice ID' },
    { key: 'created_at', label: 'Date Created' },
    { key: 'customer', label: 'Customer' },
    { key: 'user', label: 'Staff' },
    { key: 'total', label: 'Total' },
];
</script>

<template>
    <div>
        <div class="level">
            <div class="level-left">
                <div class="level-item">
                    <h1 class="title is-4">Invoices</h1>
                </div>
            </div>
            <div class="level-right">
                <div class="level-item">
                    <router-link to="/sale" class="button is-success">
                        <span class="icon is-small" aria-hidden="true"><i class="fas fa-plus"></i></span>
                        <span>Add Invoice</span>
                    </router-link>
                </div>
            </div>
        </div>

        <SearchBox v-model="search" placeholder="Search Invoice.." />
        <p class="help invoices-search-help">Search by invoice ID, customer name or customer phone.</p>
        <hr />

        <DataTable :columns="columns" :rows="rows" :loading="loading" empty-text="No invoices.">
            <template #cell-created_at="{ value }">{{ formatDateTime(value) }}</template>
            <template #cell-customer="{ value }">
                <template v-if="value">{{ value.name }}</template>
                <span v-else class="has-text-grey">Walk-in customer</span>
            </template>
            <template #cell-user="{ value }">{{ value?.name ?? '' }}</template>
            <template #cell-total="{ value }">{{ formatVnd(value) }}</template>
            <template #actions="{ row }">
                <router-link
                    :to="{ name: 'invoice-detail', params: { id: row.id } }"
                    class="button is-info is-outlined is-small"
                    :aria-label="`Detail of invoice ${row.id}`"
                >
                    <span class="icon is-small" aria-hidden="true"><i class="fas fa-eye"></i></span>
                    <span>Detail</span>
                </router-link>
            </template>
        </DataTable>

        <Pagination :meta="meta" @change="page = $event" />
    </div>
</template>

<style scoped>
.invoices-search-help {
    margin-top: -0.5rem;
}
</style>
