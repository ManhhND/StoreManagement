<script setup>
import { useCartStore } from '@/stores/cart';
import { formatVnd } from '@/utils/format';

/**
 * Cart lines: STT, Product ID, Product Name, Quantity (+ / input / −), Price, Total, delete.
 * `lineErrors` holds the server 422 message of each line, keyed by product_id.
 * Emits `line-changed` (product_id) whenever the seller edits or removes a line.
 */
defineProps({
    lineErrors: { type: Object, default: () => ({}) },
    disabled: { type: Boolean, default: false },
});

const emit = defineEmits(['line-changed']);

const cart = useCartStore();

function changed(productId) {
    emit('line-changed', productId);
}

function inc(item) {
    cart.increment(item.product_id);
    changed(item.product_id);
}

function dec(item) {
    cart.decrement(item.product_id);
    changed(item.product_id);
}

function remove(item) {
    cart.remove(item.product_id);
    changed(item.product_id);
}

function typed(item, event) {
    cart.setQuantity(item.product_id, event.target.value);
    // The store may have corrected the value (e.g. '' → 1): show what it kept.
    event.target.value = String(cart.find(item.product_id)?.quantity ?? '');
    changed(item.product_id);
}

function stockMessage(item) {
    return item.stock === 0 ? 'Out of stock.' : `Only ${item.stock} in stock.`;
}
</script>

<template>
    <div class="infoBar">
        <table class="table is-fullwidth is-hoverable cart-table" data-testid="cart-table">
            <thead>
                <tr>
                    <th>STT</th>
                    <th>Product ID</th>
                    <th>Product Name</th>
                    <th>Quantity</th>
                    <th>Price</th>
                    <th>Total</th>
                    <th><span class="is-sr-only">Remove</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-if="cart.isEmpty">
                    <td colspan="7" class="has-text-grey" data-testid="cart-empty">Cart is empty. Search for a product to start.</td>
                </tr>
                <template v-for="(item, index) in cart.items" :key="item.product_id">
                    <tr
                        class="dataRow"
                        :class="{ 'is-invalid': lineErrors[item.product_id] || cart.overStock(item.product_id) }"
                        data-testid="cart-row"
                        :data-product-id="item.product_id"
                    >
                        <td>{{ index + 1 }}</td>
                        <td>{{ item.product_id }}</td>
                        <td class="has-text-left" data-testid="cart-row-name">{{ item.name }}</td>
                        <td class="quantity-cell">
                            <div class="is-flex is-align-items-center is-justify-content-center">
                                <button
                                    type="button"
                                    class="button is-small"
                                    :aria-label="`Increase ${item.name}`"
                                    :disabled="disabled"
                                    data-testid="cart-inc"
                                    @click="inc(item)"
                                >
                                    +
                                </button>
                                <input
                                    class="input is-small"
                                    type="number"
                                    min="1"
                                    step="1"
                                    inputmode="numeric"
                                    :value="item.quantity"
                                    :aria-label="`Quantity of ${item.name}`"
                                    :disabled="disabled"
                                    data-testid="cart-qty"
                                    @change="typed(item, $event)"
                                />
                                <button
                                    type="button"
                                    class="button is-small"
                                    :aria-label="`Decrease ${item.name}`"
                                    :disabled="disabled"
                                    data-testid="cart-dec"
                                    @click="dec(item)"
                                >
                                    −
                                </button>
                            </div>
                        </td>
                        <td>{{ formatVnd(item.unit_price) }}</td>
                        <td data-testid="cart-row-total">{{ formatVnd(item.unit_price * item.quantity) }}</td>
                        <td>
                            <button
                                type="button"
                                class="button is-white is-small"
                                :aria-label="`Remove ${item.name}`"
                                title="Remove"
                                :disabled="disabled"
                                data-testid="cart-remove"
                                @click="remove(item)"
                            >
                                <span class="icon is-small" aria-hidden="true"><i class="fas fa-trash"></i></span>
                            </button>
                        </td>
                    </tr>
                    <tr
                        v-if="lineErrors[item.product_id] || cart.overStock(item.product_id)"
                        class="errorRow"
                        data-testid="cart-row-error"
                        :data-product-id="item.product_id"
                    >
                        <td colspan="7" class="has-text-danger" role="alert">
                            <span class="icon is-small" aria-hidden="true"><i class="fas fa-exclamation-triangle"></i></span>
                            {{ lineErrors[item.product_id] || stockMessage(item) }}
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</template>

<style scoped>
.infoBar {
    font-size: small;
    padding: 0 6px;
}
.cart-table th,
.cart-table td {
    text-align: center;
    vertical-align: middle;
}
.dataRow td {
    font-size: 16px;
}
.dataRow.is-invalid td {
    background: #feecf0;
    color: #cc0f35;
}
.errorRow td {
    background: #feecf0;
    border-top: none;
    text-align: left;
    padding-top: 0;
}
.quantity-cell input {
    width: 64px;
    text-align: center;
    margin: 0 4px;
}
</style>
