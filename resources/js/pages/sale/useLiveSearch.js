import { onBeforeUnmount, ref, watch } from 'vue';

/**
 * Debounced search-as-you-type for the sale screen dropdowns.
 *
 * @param {(term: string) => Promise<{data: any[]}>} fetcher e.g. (search) => products.list({ search, per_page: 10 })
 * @param {{ delay?: number }} [options]
 *
 * `query` is bound to the input; `results` / `open` drive the dropdown.
 * Answers to older requests are dropped so a slow response never replaces a newer one.
 */
export function useLiveSearch(fetcher, { delay = 300 } = {}) {
    const query = ref('');
    const results = ref([]);
    const open = ref(false);
    const loading = ref(false);

    let timer = null;
    let lastRequest = 0;
    let inflight = null;

    function run() {
        inflight = search();
        return inflight;
    }

    async function search() {
        clearTimeout(timer);
        timer = null;
        const term = query.value.trim();
        const request = ++lastRequest;

        if (term === '') {
            results.value = [];
            open.value = false;
            loading.value = false;
            return;
        }

        loading.value = true;
        try {
            const response = await fetcher(term);
            if (request === lastRequest) {
                results.value = response?.data ?? [];
                open.value = true;
            }
        } catch {
            // 401/403/5xx are reported by the api client; keep the old list.
        } finally {
            if (request === lastRequest) {
                loading.value = false;
            }
        }
    }

    watch(query, () => {
        clearTimeout(timer);
        timer = setTimeout(run, delay);
    }, { flush: 'sync' });

    /** Runs a pending debounced search now (e.g. Enter pressed while typing). */
    async function flush() {
        if (timer !== null) {
            await run();
        } else if (inflight) {
            await inflight;
        }
    }

    function close() {
        open.value = false;
    }

    /** Empties the input and the dropdown. */
    function clear() {
        clearTimeout(timer);
        timer = null;
        lastRequest++;
        query.value = '';
        results.value = [];
        open.value = false;
        loading.value = false;
    }

    onBeforeUnmount(() => clearTimeout(timer));

    return { query, results, open, loading, flush, close, clear };
}
