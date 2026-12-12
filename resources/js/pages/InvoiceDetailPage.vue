<script setup>
import { ref, watch } from 'vue';
import invoicesApi from '@/api/invoices';
import { formatDateTime, formatVnd } from '@/utils/format';

const props = defineProps({ id: { type: Number, required: true } });

const invoice = ref(null);
const loading = ref(false);
/** null | 'not-found' | 'error' */
const failure = ref(null);

let lastRequest = 0;

async function load() {
    const request = ++lastRequest;
    loading.value = true;
    failure.value = null;
    invoice.value = null;

    try {
        const { data } = await invoicesApi.get(props.id);
        if (request === lastRequest) {
            invoice.value = data;
        }
    } catch (e) {
        if (request === lastRequest) {
            // 404: no such invoice, or (for staff) another user's invoice. Other errors are notified by the api client.
            failure.value = e?.response?.status === 404 ? 'not-found' : 'error';
        }
    } finally {
        if (request === lastRequest) {
            loading.value = false;
        }
    }
}

watch(() => props.id, load, { immediate: true });
</script>

<template>
    <div>
        <div class="level">
            <div class="level-left">
                <div class="level-item">
                    <h1 class="title is-4">Invoice #{{ id }}</h1>
                </div>
            </div>
            <div class="level-right">
                <div class="level-item">
                    <router-link to="/invoices" class="button">
                        <span class="icon is-small" aria-hidden="true"><i class="fas fa-arrow-left"></i></span>
                        <span>Back to invoices</span>
                    </router-link>
                </div>
            </div>
        </div>

        <p v-if="loading" class="has-text-grey">Loading…</p>

        <div v-else-if="failure === 'not-found'" class="notification is-warning" data-testid="invoice-not-found">
            Invoice not found.
        </div>

        <div v-else-if="failure === 'error'" class="notification is-danger is-light">
            Could not load this invoice.
            <button type="button" class="button is-small is-danger is-outlined ml-2" @click="load">Try again</button>
        </div>

        <template v-else-if="invoice">
            <div class="box">
                <div class="columns is-multiline">
                    <div class="column is-6">
                        <table class="table is-fullwidth invoice-info">
                            <tbody>
                                <tr>
                                    <th>Invoice ID</th>
                                    <td>{{ invoice.id }}</td>
                                </tr>
                                <tr>
                                    <th>Date Created</th>
                                    <td>{{ formatDateTime(invoice.created_at) }}</td>
                                </tr>
                                <tr>
                                    <th>Staff</th>
                                    <td>{{ invoice.user?.name ?? '' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="column is-6">
                        <table class="table is-fullwidth invoice-info">
                            <tbody>
                                <tr>
                                    <th>Customer</th>
                                    <td data-testid="invoice-customer">
                                        <template v-if="invoice.customer">{{ invoice.customer.name }}</template>
                                        <span v-else class="has-text-grey">Walk-in customer</span>
                                    </td>
                                </tr>
                                <tr v-if="invoice.customer">
                                    <th>Phone</th>
                                    <td>{{ invoice.customer.phone ?? '' }}</td>
                                </tr>
                                <tr>
                                    <th>Note</th>
                                    <td>{{ invoice.note ?? '' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="table-container">
                <table class="table is-bordered is-fullwidth is-striped" data-testid="invoice-items">
                    <thead>
                        <tr>
                            <th class="has-text-centered">STT</th>
                            <th>Product</th>
                            <th class="has-text-right">Quantity</th>
                            <th class="has-text-right">Unit Price</th>
                            <th class="has-text-right">Line Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(item, index) in invoice.items ?? []" :key="item.id">
                            <td class="has-text-centered">{{ index + 1 }}</td>
                            <td>{{ item.product?.name ?? '' }}</td>
                            <td class="has-text-right">{{ item.quantity }}</td>
                            <td class="has-text-right">{{ formatVnd(item.unit_price) }}</td>
                            <td class="has-text-right">{{ formatVnd(item.line_total) }}</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="4" class="has-text-right">Subtotal</th>
                            <td class="has-text-right" data-testid="invoice-subtotal">{{ formatVnd(invoice.subtotal) }}</td>
                        </tr>
                        <tr>
                            <th colspan="4" class="has-text-right">Discount</th>
                            <td class="has-text-right" data-testid="invoice-discount">{{ formatVnd(invoice.discount) }}</td>
                        </tr>
                        <tr>
                            <th colspan="4" class="has-text-right">Total</th>
                            <td class="has-text-right has-text-weight-bold" data-testid="invoice-total">{{ formatVnd(invoice.total) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </template>
    </div>
</template>

<style scoped>
.invoice-info th {
    width: 35%;
}
</style>
