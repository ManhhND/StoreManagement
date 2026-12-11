<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import invoicesApi from '@/api/invoices';
import productsApi from '@/api/products';
import { useAuthStore } from '@/stores/auth';
import { useCartStore } from '@/stores/cart';
import { formatVnd } from '@/utils/format';
import CartTable from './sale/CartTable.vue';
import CustomerPanel from './sale/CustomerPanel.vue';
import ProductSearch from './sale/ProductSearch.vue';

// Full-screen POS (no layout). The cart lives in the `cart` store and is sent
// once to POST /api/invoices; the server prices it and takes the stock.

const auth = useAuthStore();
const cart = useCartStore();

const productSearch = ref(null);
const saving = ref(false);
/** Raw 422 errors of the last save attempt (keys other than items.N.*). */
const errors = ref({});
/** Server messages for cart lines, keyed by product_id. */
const lineErrors = ref({});
/**
 * Last saved invoice, for the "Invoice #N saved." banner with its link. Shown
 * in the pay block instead of a global toast: the toasts sit bottom-right,
 * right over the Save button, and would block the next sale for 6 s.
 */
const lastInvoice = ref(null);

// The cart store outlives this page (and a sign-out on the same tab): a cart
// started by another account is emptied before anyone sees it, so a sale is
// never saved under the wrong user. The same user coming back (also after an
// expired session) keeps the cart. Signed out (null): nothing changes here.
watch(
    () => auth.user?.id ?? null,
    (userId) => {
        if (userId !== null && cart.owner_id !== null && cart.owner_id !== userId) {
            errors.value = {};
            lineErrors.value = {};
            lastInvoice.value = null;
        }
        cart.claim(userId);
    },
    { immediate: true },
);

const firstError = (key) => errors.value[key]?.[0] ?? '';

const canSave = computed(() => !saving.value && !cart.isEmpty && !cart.discountTooHigh);

/** Errors that belong to no field shown on screen (e.g. note, items). */
const otherErrors = computed(() =>
    Object.entries(errors.value)
        .filter(([key]) => !['discount', 'customer_id'].includes(key))
        .map(([, messages]) => messages[0]),
);

// Discount: free text in the input, the store keeps the whole number.
const discountText = ref(cart.discount ? String(cart.discount) : '');
watch(discountText, (text) => {
    cart.setDiscount(text);
    clearError('discount');
});
watch(
    () => cart.discount,
    (value) => {
        if (value !== Number(discountText.value || 0)) {
            discountText.value = value ? String(value) : '';
        }
    },
);

/** On change/blur, show what the store kept ('-5' → '', '1.5' → '1'). */
function normalizeDiscount(event) {
    const shown = cart.discount ? String(cart.discount) : '';
    discountText.value = shown;
    if (event?.target && event.target.value !== shown) {
        event.target.value = shown;
    }
}

const note = computed({
    get: () => cart.note,
    set: (value) => {
        cart.setNote(value);
        clearError('note');
    },
});

function clearError(key) {
    if (key in errors.value) {
        const { [key]: _removed, ...rest } = errors.value;
        errors.value = rest;
    }
}

function clearLineError(productId) {
    if (productId in lineErrors.value) {
        const { [productId]: _removed, ...rest } = lineErrors.value;
        lineErrors.value = rest;
    }
    clearError('items');
}

function addProduct(product) {
    if (cart.add(product)) {
        clearLineError(product.id);
        lastInvoice.value = null;
    }
}

/**
 * Splits a 422 `errors` object: items.N.* go to the cart line that was at
 * index N in the payload (`sentIds`), the rest stay keyed by field.
 */
function applyServerErrors(serverErrors, sentIds) {
    const lines = {};
    const fields = {};

    for (const [key, messages] of Object.entries(serverErrors ?? {})) {
        const match = /^items\.(\d+)\.(\w+)$/.exec(key);
        const productId = match ? sentIds[Number(match[1])] : undefined;
        if (productId !== undefined) {
            lines[productId] = lines[productId] ?? messages[0];
        } else {
            fields[key] = messages;
        }
    }

    lineErrors.value = lines;
    errors.value = fields;
}

/**
 * After a 422, reload price and stock of every cart line so the totals on
 * screen match what the server will charge. A product gone (404) gets a line
 * error unless the server already gave one.
 */
async function refreshCart() {
    const ids = cart.items.map((item) => item.product_id);
    await Promise.all(
        ids.map(async (id) => {
            try {
                const { data } = await productsApi.get(id);
                cart.updateProduct(data);
            } catch (e) {
                if (e?.response?.status === 404 && cart.find(id) && !(id in lineErrors.value)) {
                    lineErrors.value = { ...lineErrors.value, [id]: 'This product is no longer available.' };
                }
            }
        }),
    );
}

async function save() {
    if (!canSave.value) {
        return;
    }
    saving.value = true;
    lastInvoice.value = null;

    const payload = cart.toPayload();
    // Index N of items.N.* errors = position in this payload, whatever the cart does meanwhile.
    const sentIds = payload.items.map((item) => item.product_id);

    try {
        const { data } = await invoicesApi.create(payload);
        cart.reset();
        errors.value = {};
        lineErrors.value = {};
        lastInvoice.value = { id: data.id, total: data.total };
    } catch (e) {
        if (e?.response?.status === 422) {
            applyServerErrors(e.response.data?.errors, sentIds);
            await refreshCart();
        }
        // 401/403/419/5xx/network: reported by the api client; the cart stays as it is.
    } finally {
        saving.value = false;
    }

    if (cart.isEmpty) {
        await nextTick();
        productSearch.value?.focus();
    }
}

onMounted(() => productSearch.value?.focus());
</script>

<template>
    <div class="wrap" data-testid="sale-page">
        <div class="main-side">
            <ProductSearch ref="productSearch" :disabled="saving" @select="addProduct" />
            <CartTable :line-errors="lineErrors" :disabled="saving" @line-changed="clearLineError" />
        </div>

        <div class="sub-side">
            <div class="redirect">
                <input class="input" type="text" readonly :value="`User: ${auth.user?.name ?? ''}`" aria-label="Signed-in user" data-testid="sale-user" />
                <router-link to="/" class="button" aria-label="Home" title="Home">
                    <span class="icon" aria-hidden="true"><i class="fas fa-home"></i></span>
                </router-link>
            </div>

            <CustomerPanel :error="firstError('customer_id')" :disabled="saving" @changed="clearError('customer_id')" />

            <div class="payTitle">
                <p class="card-header-title">Pay</p>
            </div>
            <div class="wrapPay" data-testid="pay-block">
                <div class="pay-line">
                    <label class="label">Total:</label>
                    <h3 class="is-size-5" data-testid="sale-subtotal">{{ formatVnd(cart.subtotal) }}</h3>
                </div>

                <div class="field">
                    <label class="label" for="sale-discount">Discount:</label>
                    <div class="control">
                        <input
                            id="sale-discount"
                            v-model="discountText"
                            class="input"
                            :class="{ 'is-danger': cart.discountTooHigh || firstError('discount') }"
                            type="number"
                            min="0"
                            step="1"
                            inputmode="numeric"
                            placeholder="0"
                            :disabled="saving"
                            data-testid="sale-discount"
                            @change="normalizeDiscount"
                            @blur="normalizeDiscount"
                        />
                    </div>
                    <p v-if="cart.discountTooHigh" class="help is-danger" data-testid="discount-error">
                        Discount cannot exceed the total.
                    </p>
                    <p v-else-if="firstError('discount')" class="help is-danger" data-testid="discount-error">
                        {{ firstError('discount') }}
                    </p>
                </div>

                <div class="field">
                    <label class="label" for="sale-note">Note</label>
                    <div class="control">
                        <textarea
                            id="sale-note"
                            v-model="note"
                            class="textarea is-small"
                            rows="2"
                            maxlength="1000"
                            placeholder="Note"
                            :disabled="saving"
                            data-testid="sale-note"
                        ></textarea>
                    </div>
                </div>

                <hr />
                <div class="pay-line">
                    <label class="label">Customer Pay:</label>
                    <h3 class="is-size-4 has-text-weight-bold" data-testid="sale-total">{{ formatVnd(cart.total) }}</h3>
                </div>

                <div v-if="otherErrors.length" class="notification is-danger is-light" role="alert" data-testid="sale-errors">
                    <p v-for="message in otherErrors" :key="message">{{ message }}</p>
                </div>
                <div v-else-if="Object.keys(lineErrors).length" class="notification is-danger is-light" role="alert" data-testid="sale-errors">
                    Some items cannot be sold as they are. Check the highlighted rows.
                </div>

                <div v-if="lastInvoice" class="notification is-success is-light" role="status" data-testid="sale-success">
                    Invoice #{{ lastInvoice.id }} saved. Total: <b data-testid="sale-success-total">{{ formatVnd(lastInvoice.total) }}</b>.
                    <router-link :to="{ name: 'invoice-detail', params: { id: lastInvoice.id } }" data-testid="sale-success-link">
                        View invoice
                    </router-link>
                </div>

                <button
                    type="button"
                    class="button is-fullwidth is-large"
                    :class="{ 'is-loading': saving }"
                    :disabled="!canSave"
                    data-testid="sale-save"
                    @click="save"
                >
                    <b>Save</b>
                </button>
            </div>
        </div>
    </div>
</template>

<style scoped>
.wrap {
    background: black;
    min-height: 100vh;
    padding: 6px;
    display: flex;
    gap: 5px;
    align-items: stretch;
}
.main-side {
    flex: 0 0 70%;
    max-width: 70%;
    background: white;
    overflow-y: auto;
    min-height: calc(100vh - 12px);
}
.sub-side {
    flex: 1 1 25%;
    min-width: 0;
    background: white;
    padding: 6px;
}
.redirect {
    display: flex;
    align-items: center;
    gap: 6px;
}
.redirect input {
    background: white;
    border: none;
    box-shadow: none;
    cursor: text;
    font-weight: 600;
}
.payTitle {
    background: white;
    border: 1px solid black;
    border-radius: 10px;
    margin-top: 10px;
}
.payTitle .card-header-title {
    padding: 0.5rem 0.75rem;
}
.wrapPay {
    padding: 10px 5px 5px;
}
.wrapPay input {
    text-align: right;
}
.pay-line {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    margin-bottom: 0.75rem;
}
.pay-line .label {
    margin-bottom: 0;
}
.wrapPay .button.is-large {
    border-radius: 10px;
    background: black;
    color: white;
}
.wrapPay .button.is-large[disabled] {
    background: #4a4a4a;
    color: #dbdbdb;
}
@media screen and (max-width: 768px) {
    .wrap {
        flex-direction: column;
    }
    .main-side {
        max-width: none;
        min-height: 50vh;
    }
}
</style>
