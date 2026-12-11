<script setup>
import { computed } from 'vue';

/**
 * Bulma pagination driven by the `meta` of a Laravel paginated response.
 * Emits `change` with the page number. Hidden when there is only one page.
 */
const props = defineProps({
    /** { current_page, last_page, from, to, total } */
    meta: { type: Object, default: null },
});

const emit = defineEmits(['change']);

const current = computed(() => props.meta?.current_page ?? 1);
const last = computed(() => props.meta?.last_page ?? 1);

/** Page numbers with null for "…": 1 … 4 5 6 … 10 */
const pages = computed(() => {
    const result = [];
    for (let page = 1; page <= last.value; page++) {
        if (page === 1 || page === last.value || Math.abs(page - current.value) <= 1) {
            result.push(page);
        } else if (result[result.length - 1] !== null) {
            result.push(null);
        }
    }
    return result;
});

function go(page) {
    if (page >= 1 && page <= last.value && page !== current.value) {
        emit('change', page);
    }
}
</script>

<template>
    <div v-if="meta && meta.total > 0" class="app-pagination">
        <nav v-if="last > 1" class="pagination is-centered is-small" role="navigation" aria-label="pagination">
            <a class="pagination-previous" role="button" :disabled="current <= 1 || undefined" @click="go(current - 1)">Previous</a>
            <a class="pagination-next" role="button" :disabled="current >= last || undefined" @click="go(current + 1)">Next page</a>
            <ul class="pagination-list">
                <li v-for="(page, index) in pages" :key="page ?? `gap-${index}`">
                    <span v-if="page === null" class="pagination-ellipsis">&hellip;</span>
                    <a
                        v-else
                        class="pagination-link"
                        role="button"
                        :class="{ 'is-current': page === current }"
                        :aria-label="`Go to page ${page}`"
                        :aria-current="page === current ? 'page' : undefined"
                        @click="go(page)"
                    >{{ page }}</a>
                </li>
            </ul>
        </nav>
        <p class="help has-text-centered">Showing {{ meta.from }}–{{ meta.to }} of {{ meta.total }}</p>
    </div>
</template>

<style scoped>
.app-pagination {
    margin-top: 0.75rem;
}
</style>
