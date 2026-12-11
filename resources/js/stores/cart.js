import { defineStore } from 'pinia';

/** Same bound as POST /api/invoices (items.*.quantity ≤ 100 000). */
export const MAX_QUANTITY = 100000;

/** Whole number ≥ 0 from user input; '' / negative / not a number → 0. */
function toWholeNumber(value) {
    const n = typeof value === 'number' ? value : Number(String(value ?? '').trim());
    if (!Number.isFinite(n) || n <= 0) {
        return 0;
    }
    return Math.floor(n);
}

function clampQuantity(value) {
    return Math.min(MAX_QUANTITY, Math.max(1, toWholeNumber(value)));
}

/**
 * POS cart (sale screen). Lives only in the browser, never in localStorage;
 * the invoice is sent once with toPayload(). Prices here are for display:
 * the server takes prices from the database and computes the totals.
 */
export const useCartStore = defineStore('cart', {
    state: () => ({
        /** @type {{product_id:number, name:string, unit_price:number, stock:number|null, quantity:number}[]} */
        items: [],
        /** @type {null|{id:number, name:string, phone:string|null}} null = walk-in customer */
        customer: null,
        /** whole VND ≥ 0 */
        discount: 0,
        note: '',
        /** id of the signed-in user this cart belongs to (null = nobody yet) */
        owner_id: null,
    }),

    getters: {
        subtotal: (state) => state.items.reduce((sum, item) => sum + item.unit_price * item.quantity, 0),
        /** Display only: max(0, subtotal − discount). */
        total() {
            return Math.max(0, this.subtotal - this.discount);
        },
        itemCount: (state) => state.items.reduce((sum, item) => sum + item.quantity, 0),
        isEmpty: (state) => state.items.length === 0,
        discountTooHigh() {
            return this.discount > this.subtotal;
        },
        /** (product_id) → true when the quantity is above the last known stock. */
        overStock: (state) => (productId) => {
            const item = state.items.find((i) => i.product_id === productId);
            return Boolean(item) && typeof item.stock === 'number' && item.quantity > item.stock;
        },
    },

    actions: {
        find(productId) {
            return this.items.find((i) => i.product_id === productId);
        },

        /**
         * Adds one unit of a product ({ id, name, price, stock } from the API),
         * or one more if it is already in the cart (refreshing its known price
         * and stock). A product known to be out of stock is not added.
         *
         * @returns {boolean} false when nothing was added
         */
        add(product) {
            if (!product || product.id === undefined || product.id === null) {
                return false;
            }
            const stock = typeof product.stock === 'number' ? product.stock : null;
            if (stock !== null && stock <= 0) {
                return false;
            }

            const existing = this.find(product.id);
            if (existing) {
                this.updateProduct(product);
                existing.quantity = clampQuantity(existing.quantity + 1);
                return true;
            }

            this.items.push({
                product_id: product.id,
                name: product.name,
                unit_price: toWholeNumber(product.price),
                stock,
                quantity: 1,
            });
            return true;
        },

        increment(productId) {
            const item = this.find(productId);
            if (item) {
                item.quantity = clampQuantity(item.quantity + 1);
            }
        },

        /** One less; at 0 the line leaves the cart. */
        decrement(productId) {
            const item = this.find(productId);
            if (!item) {
                return;
            }
            if (item.quantity <= 1) {
                this.remove(productId);
            } else {
                item.quantity -= 1;
            }
        },

        /** Whole number, at least 1 (and at most MAX_QUANTITY). */
        setQuantity(productId, n) {
            const item = this.find(productId);
            if (item) {
                item.quantity = clampQuantity(n);
            }
        },

        remove(productId) {
            const index = this.items.findIndex((i) => i.product_id === productId);
            if (index !== -1) {
                this.items.splice(index, 1);
            }
        },

        /** Refreshes name / price / stock of a cart line from a fresh API product. */
        updateProduct(product) {
            const item = product ? this.find(product.id) : undefined;
            if (!item) {
                return;
            }
            if (typeof product.name === 'string') {
                item.name = product.name;
            }
            if (typeof product.price === 'number') {
                item.unit_price = toWholeNumber(product.price);
            }
            if (typeof product.stock === 'number') {
                item.stock = product.stock;
            }
        },

        /** null = walk-in customer. */
        setCustomer(customer) {
            this.customer = customer ? { id: customer.id, name: customer.name, phone: customer.phone ?? null } : null;
        },

        /** '' / negative / not a number → 0; decimals are rounded down. */
        setDiscount(n) {
            this.discount = toWholeNumber(n);
        },

        setNote(note) {
            this.note = note ?? '';
        },

        /** Body for POST /api/invoices. Never sends prices or totals. */
        toPayload() {
            return {
                customer_id: this.customer?.id ?? null,
                discount: this.discount,
                note: this.note || null,
                items: this.items.map((i) => ({ product_id: i.product_id, quantity: i.quantity })),
            };
        },

        /**
         * Makes the cart belong to `userId`. A cart started by someone else
         * (another account signed in on the same tab) is emptied first, so a
         * sale is never saved under the wrong user. Same user: kept as is.
         * null (signed out / session expired): nothing changes; whoever signs
         * in next claims it, and the cart is emptied if that is someone else.
         */
        claim(userId) {
            const user = userId ?? null;
            if (user === null) {
                return;
            }
            if (this.owner_id !== null && this.owner_id !== user) {
                this.reset();
            }
            this.owner_id = user;
        },

        /** Empties the cart for the next sale. The owner stays (only claim() changes it). */
        reset() {
            this.items = [];
            this.customer = null;
            this.discount = 0;
            this.note = '';
        },
    },
});
