<script setup>
import { reactive, ref, watch } from 'vue';
import customersApi from '@/api/customers';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import { notifySuccess } from '@/composables/useNotifications';
import { useCartStore } from '@/stores/cart';
import { useLiveSearch } from './useLiveSearch';

/**
 * Customer block of the sale screen: walk-in by default, search an existing
 * customer, add a new one or edit the chosen one (staff may do both).
 * `error` is the server message for customer_id.
 */
defineProps({
    error: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
});

const emit = defineEmits(['changed']);

const cart = useCartStore();

const { query, results, open, loading, flush, close, clear } = useLiveSearch((search) =>
    customersApi.list({ search, per_page: 10 }),
);

/** Full record (address, email) of the chosen customer, for the edit form and the card. */
const detail = ref(null);

// The cart can drop the customer on its own (reset after saving).
watch(
    () => cart.customer?.id,
    (id) => {
        if (id === undefined || detail.value?.id !== id) {
            detail.value = null;
        }
    },
);

function choose(customer) {
    cart.setCustomer(customer);
    detail.value = { ...customer };
    clear();
    emit('changed');
}

function walkIn() {
    cart.setCustomer(null);
    detail.value = null;
    emit('changed');
}

async function chooseFirst() {
    await flush();
    if (results.value[0]) {
        choose(results.value[0]);
    }
}

function reopen() {
    if (query.value.trim() !== '' && results.value.length > 0) {
        open.value = true;
    }
}

// Add / edit modal (one form, like the other screens).
const modalOpen = ref(false);
const editingId = ref(null);
const saving = ref(false);
const errors = ref({});
const form = reactive({ name: '', address: '', phone: '', email: '' });

function openCreate() {
    editingId.value = null;
    Object.assign(form, { name: '', address: '', phone: '', email: '' });
    errors.value = {};
    modalOpen.value = true;
}

async function openEdit() {
    const customer = cart.customer;
    if (!customer) {
        return;
    }
    editingId.value = customer.id;
    const known = detail.value ?? customer;
    Object.assign(form, {
        name: known.name ?? '',
        address: known.address ?? '',
        phone: known.phone ?? '',
        email: known.email ?? '',
    });
    errors.value = {};
    modalOpen.value = true;

    if (!detail.value) {
        try {
            const { data } = await customersApi.get(customer.id);
            detail.value = data;
            if (modalOpen.value && editingId.value === data.id) {
                Object.assign(form, { address: data.address ?? '', email: data.email ?? '' });
            }
        } catch {
            // Keep what we know; saving will report any problem.
        }
    }
}

async function submit() {
    if (saving.value) {
        return;
    }
    saving.value = true;
    errors.value = {};
    const payload = {
        name: form.name,
        address: form.address || null,
        phone: form.phone,
        email: form.email || null,
    };

    try {
        const creating = editingId.value === null;
        const { data } = creating
            ? await customersApi.create(payload)
            : await customersApi.update(editingId.value, payload);
        modalOpen.value = false;
        choose(data);
        notifySuccess(creating ? `Customer "${data.name}" added.` : `Customer "${data.name}" updated.`);
    } catch (e) {
        if (e?.response?.status === 422) {
            errors.value = e.response.data?.errors ?? {};
        }
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <div class="customer-block" data-testid="customer-block">
        <div class="customerTitle">
            <p class="card-header-title">Customer</p>
        </div>

        <div class="wrapCustomer">
            <div class="field has-addons">
                <div class="control is-expanded customer-search" @focusout="close">
                    <p class="control has-icons-left" :class="{ 'is-loading': loading }">
                        <input
                            v-model="query"
                            class="input"
                            type="search"
                            placeholder="Search customer..."
                            aria-label="Search customer"
                            autocomplete="off"
                            :disabled="disabled"
                            data-testid="customer-search"
                            @keydown.enter.prevent="chooseFirst"
                            @keydown.esc="close"
                            @focus="reopen"
                        />
                        <span class="icon is-small is-left" aria-hidden="true"><i class="fas fa-search"></i></span>
                    </p>
                    <div v-show="open" class="panel-footer" data-testid="customer-results" @mousedown.prevent>
                        <p v-if="results.length === 0" class="sale-empty">No customers found.</p>
                        <ul v-else role="listbox" aria-label="Customers">
                            <li
                                v-for="customer in results"
                                :key="customer.id"
                                class="media"
                                role="option"
                                :aria-selected="cart.customer?.id === customer.id"
                                data-testid="customer-result"
                                @click="choose(customer)"
                            >
                                <div class="media-content">
                                    <p>
                                        <b>{{ customer.name }}</b>
                                    </p>
                                    <p class="is-size-7">{{ customer.phone }}</p>
                                </div>
                            </li>
                        </ul>
                    </div>
                </div>
                <div class="control">
                    <button type="button" class="button is-black" :disabled="disabled" data-testid="customer-add" @click="openCreate">
                        <span class="icon is-small" aria-hidden="true"><i class="fas fa-plus"></i></span>
                        <span>Add</span>
                    </button>
                </div>
            </div>

            <div class="infoContent" data-testid="customer-selected">
                <template v-if="cart.customer">
                    <div class="is-flex is-align-items-center is-justify-content-space-between">
                        <div>
                            <p><b data-testid="customer-name">{{ cart.customer.name }}</b></p>
                            <p class="is-size-7">Phone: {{ cart.customer.phone }}</p>
                            <p v-if="detail?.address" class="is-size-7">Address: {{ detail.address }}</p>
                        </div>
                        <div class="buttons are-small is-flex-wrap-nowrap">
                            <button
                                type="button"
                                class="button is-info is-outlined"
                                :aria-label="`Edit ${cart.customer.name}`"
                                title="Edit customer"
                                :disabled="disabled"
                                data-testid="customer-edit"
                                @click="openEdit"
                            >
                                <span class="icon is-small" aria-hidden="true"><i class="fas fa-edit"></i></span>
                            </button>
                            <button
                                type="button"
                                class="button is-outlined"
                                title="Walk-in customer"
                                aria-label="Use walk-in customer"
                                :disabled="disabled"
                                data-testid="customer-walk-in"
                                @click="walkIn"
                            >
                                <span class="icon is-small" aria-hidden="true"><i class="fas fa-user-times"></i></span>
                            </button>
                        </div>
                    </div>
                </template>
                <p v-else class="has-text-grey">
                    <span class="icon" aria-hidden="true"><i class="fas fa-walking"></i></span>
                    <span data-testid="customer-name">Walk-in customer</span>
                </p>
                <p v-if="error" class="help is-danger" data-testid="customer-error">{{ error }}</p>
            </div>
        </div>

        <FormModal
            :open="modalOpen"
            :title="editingId === null ? 'Add New Customer' : 'Edit Customer'"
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
                    rows="2"
                ></textarea>
            </FormField>
            <FormField v-slot="{ id, invalid }" label="Phone number" name="phone" :errors="errors">
                <input :id="id" v-model="form.phone" class="input" :class="{ 'is-danger': invalid }" type="tel" placeholder="Phone" />
            </FormField>
            <FormField v-slot="{ id, invalid }" label="Email" name="email" :errors="errors">
                <input :id="id" v-model="form.email" class="input" :class="{ 'is-danger': invalid }" type="email" placeholder="Email" />
            </FormField>
        </FormModal>
    </div>
</template>

<style scoped>
.customerTitle {
    background: white;
    border: 1px solid black;
    border-radius: 10px;
    margin-top: 10px;
}
.customerTitle .card-header-title {
    padding: 0.5rem 0.75rem;
}
.wrapCustomer {
    padding: 10px 6px 0;
}
.customer-search {
    position: relative;
}
.panel-footer {
    position: absolute;
    top: 100%;
    left: 0;
    background: white;
    max-height: 300px;
    width: 250px;
    max-width: 100%;
    border: 1px solid #a1a1a1;
    z-index: 30;
    overflow-y: auto;
}
.panel-footer li {
    border-bottom: 1px solid #a1a1a1;
    padding: 5px;
    margin: 0;
    cursor: pointer;
}
.panel-footer li:hover {
    background: #e1e1e1;
}
.media-content {
    padding-left: 5px;
}
.infoContent {
    padding: 8px 2px;
    min-height: 3.5rem;
}
.sale-empty {
    padding: 5px 10px;
    color: #7a7a7a;
}
</style>
