<script setup>
import { ref } from 'vue';
import productsApi from '@/api/products';
import { formatVnd } from '@/utils/format';
import { useLiveSearch } from './useLiveSearch';

/**
 * "Search product..." box with the old dropdown of results.
 * Emits `select` with an in-stock product ({ id, name, price, stock, ... }).
 */
const props = defineProps({
    disabled: { type: Boolean, default: false },
});

const emit = defineEmits(['select']);

const { query, results, open, loading, flush, close, clear } = useLiveSearch((search) =>
    productsApi.list({ search, per_page: 10 }),
);

const input = ref(null);

/** Puts the cursor back in the search box (after an invoice is saved). */
defineExpose({ focus: () => input.value?.focus() });

const inStock = (product) => product.stock > 0;

function choose(product) {
    if (props.disabled || !inStock(product)) {
        return;
    }
    emit('select', product);
    clear();
}

/** Enter: the first result that is in stock; nothing when there is none. */
async function chooseFirst() {
    await flush();
    const first = results.value.find(inStock);
    if (first) {
        choose(first);
    }
}

function reopen() {
    if (query.value.trim() !== '' && results.value.length > 0) {
        open.value = true;
    }
}
</script>

<template>
    <div class="wrapSearch" @focusout="close">
        <p class="control has-icons-left" :class="{ 'is-loading': loading }">
            <input
                ref="input"
                v-model="query"
                class="input"
                type="search"
                placeholder="Search product..."
                aria-label="Search product"
                autocomplete="off"
                autofocus
                :disabled="disabled"
                data-testid="product-search"
                @keydown.enter.prevent="chooseFirst"
                @keydown.esc="close"
                @focus="reopen"
            />
            <span class="icon is-small is-left" aria-hidden="true"><i class="fas fa-search"></i></span>
        </p>
        <!-- mousedown.prevent keeps the focus in the input, so focusout does not close the list before the click -->
        <div v-show="open" class="panel-footer" data-testid="product-results" @mousedown.prevent>
            <p v-if="results.length === 0" class="sale-empty">No products found.</p>
            <ul v-else role="listbox" aria-label="Products">
                <li
                    v-for="product in results"
                    :key="product.id"
                    class="media"
                    :class="{ 'is-disabled': !inStock(product) }"
                    role="option"
                    :aria-disabled="!inStock(product)"
                    :aria-selected="false"
                    data-testid="product-result"
                    @click="choose(product)"
                >
                    <div class="media-content">
                        <p>
                            <b>{{ product.name }}</b>
                            <span v-if="!inStock(product)" class="tag is-danger is-light ml-2" data-testid="out-of-stock">
                                Out of stock
                            </span>
                        </p>
                        <nav class="level-left">
                            <p class="level-item">Product ID: {{ product.id }}</p>
                            <p class="level-item">Price: {{ formatVnd(product.price) }}</p>
                            <p class="level-item">Stock: {{ product.stock }}</p>
                        </nav>
                    </div>
                </li>
            </ul>
        </div>
    </div>
</template>

<style scoped>
.wrapSearch {
    position: relative;
    padding: 6px;
}
.panel-footer {
    position: absolute;
    top: calc(100% - 2px);
    left: 6px;
    background: white;
    max-height: 300px;
    width: 400px;
    max-width: calc(100% - 12px);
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
.panel-footer li.is-disabled {
    cursor: not-allowed;
    color: #7a7a7a;
}
.panel-footer li.is-disabled:hover {
    background: white;
}
.media-content {
    padding-left: 5px;
}
.level-left {
    flex-wrap: wrap;
    font-size: 0.85rem;
}
.sale-empty {
    padding: 5px 10px;
    color: #7a7a7a;
}
</style>
