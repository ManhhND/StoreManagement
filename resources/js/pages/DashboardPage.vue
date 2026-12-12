<script setup>
import { computed, onMounted, ref } from 'vue';
import dashboardApi from '@/api/dashboard';
import { formatVnd } from '@/utils/format';

// Store-wide figures for today (GET /api/dashboard), same tiles and card as the old screen.
const stats = ref(null);
const loading = ref(false);
const failed = ref(false);

async function load() {
    loading.value = true;
    failed.value = false;
    try {
        const { data } = await dashboardApi.get();
        stats.value = data;
    } catch {
        failed.value = true; // the api client notifies server errors
    } finally {
        loading.value = false;
    }
}

onMounted(load);

/** The API lists at most this many low stock products. */
const LOW_STOCK_LIMIT = 10;
const lowStockCount = computed(() => {
    const count = stats.value?.low_stock_products?.length ?? 0;
    return count >= LOW_STOCK_LIMIT ? `${LOW_STOCK_LIMIT}+` : String(count);
});

/** Placeholder while loading / after an error. */
const show = (value) => (stats.value ? value : '–');
</script>

<template>
    <div>
        <section class="info-tiles">
            <div class="tile is-ancestor has-text-centered">
                <div class="tile is-parent">
                    <article class="tile is-child box" data-testid="tile-revenue">
                        <p class="title">{{ show(formatVnd(stats?.today_revenue)) }}</p>
                        <p class="subtitle">Today's revenue</p>
                    </article>
                </div>
                <div class="tile is-parent">
                    <article class="tile is-child box" data-testid="tile-invoices">
                        <p class="title">{{ show(stats?.today_invoice_count) }}</p>
                        <p class="subtitle">Today's invoices</p>
                    </article>
                </div>
                <div class="tile is-parent">
                    <article class="tile is-child box" data-testid="tile-low-stock">
                        <p class="title" :class="{ 'has-text-danger': stats?.low_stock_products?.length > 0 }">
                            {{ show(lowStockCount) }}
                        </p>
                        <p class="subtitle">Low stock products</p>
                    </article>
                </div>
                <div class="tile is-parent">
                    <router-link to="/sale" class="tile is-child box new-sale-tile" data-testid="tile-new-sale">
                        <p class="title">
                            <span class="icon is-medium" aria-hidden="true"><i class="fas fa-shopping-cart"></i></span>
                        </p>
                        <p class="subtitle">New sale</p>
                    </router-link>
                </div>
            </div>
        </section>

        <div v-if="failed" class="notification is-danger is-light">
            Could not load the dashboard.
            <button type="button" class="button is-small is-danger is-outlined ml-2" @click="load">Try again</button>
        </div>

        <div class="columns">
            <div class="column is-6">
                <div class="card events-card" data-testid="low-stock-card">
                    <header class="card-header">
                        <p class="card-header-title">
                            Low stock (≤ {{ stats?.low_stock_threshold ?? '…' }})
                        </p>
                        <span class="card-header-icon" aria-hidden="true">
                            <span class="icon"><i class="fas fa-exclamation-triangle has-text-warning"></i></span>
                        </span>
                    </header>
                    <div class="card-table">
                        <div class="content">
                            <table class="table is-fullwidth is-striped">
                                <tbody>
                                    <tr v-if="loading && !stats">
                                        <td class="has-text-grey has-text-centered">Loading…</td>
                                    </tr>
                                    <tr v-else-if="stats && stats.low_stock_products.length === 0">
                                        <td class="has-text-grey has-text-centered">All products are well stocked.</td>
                                    </tr>
                                    <template v-else-if="stats">
                                        <tr v-for="product in stats.low_stock_products" :key="product.id">
                                            <td width="5%"><i class="fas fa-bell" aria-hidden="true"></i></td>
                                            <td>{{ product.name }}</td>
                                            <td class="has-text-right" :class="{ 'has-text-danger': product.stock === 0 }">
                                                Stock: {{ product.stock }}
                                            </td>
                                            <td class="has-text-right">
                                                <router-link
                                                    :to="{ name: 'products', query: { search: product.name } }"
                                                    class="button is-small is-primary"
                                                    :aria-label="`View ${product.name}`"
                                                >
                                                    View
                                                </router-link>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <footer class="card-footer">
                        <router-link to="/products" class="card-footer-item">View All</router-link>
                    </footer>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.info-tiles {
    margin-bottom: 1.5rem;
}
.new-sale-tile {
    display: block;
    color: inherit;
}
.new-sale-tile:hover {
    background-color: #f5f5f5;
}
.events-card .card-table {
    max-height: 400px;
    overflow-y: auto;
}
</style>
