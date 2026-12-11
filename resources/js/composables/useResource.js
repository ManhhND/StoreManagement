import { ref, watch } from 'vue';

/**
 * List + create/update/delete state for a CRUD screen.
 *
 * @param {{ list: Function, create?: Function, update?: Function, remove?: Function }} api
 *        a module from api/ (list(params), create(data), update(id, data), remove(id))
 * @param {{ perPage?: number, immediate?: boolean, params?: () => object }} [options]
 *        perPage: per_page sent to the API (default 15)
 *        immediate: fetch right away (default true)
 *        params: extra query params, read on every fetch
 *
 * 403 / 409 / 5xx are shown by the api client interceptor; 422 errors land
 * in `errors` ({ field: [messages] }) for <FormField>.
 */
export function useResource(api, options = {}) {
    const { perPage = 15, immediate = true, params = () => ({}) } = options;

    const rows = ref([]);
    const meta = ref(null);
    const loading = ref(false);
    const search = ref('');
    const page = ref(1);
    const errors = ref({});
    const saving = ref(false);
    const error = ref(null);

    let lastRequest = 0;

    /** @returns {Promise<boolean>} false when the request failed */
    async function fetch() {
        const request = ++lastRequest;
        loading.value = true;
        error.value = null;

        try {
            const response = await api.list({
                ...params(),
                search: search.value || undefined,
                page: page.value,
                per_page: perPage,
            });

            if (request !== lastRequest) {
                return true; // a newer fetch superseded this one
            }

            rows.value = response.data ?? [];
            meta.value = response.meta ?? null;

            // The page no longer exists (e.g. after a delete): go to the last one.
            const lastPage = meta.value?.last_page ?? 1;
            if (page.value > lastPage) {
                page.value = lastPage;
            }

            return true;
        } catch (e) {
            if (request === lastRequest) {
                error.value = e;
            }
            return false;
        } finally {
            if (request === lastRequest) {
                loading.value = false;
            }
        }
    }

    watch(search, () => {
        if (page.value !== 1) {
            page.value = 1; // the page watcher fetches
        } else {
            fetch();
        }
    });

    watch(page, () => fetch());

    function resetErrors() {
        errors.value = {};
    }

    /**
     * POST (no id) or PUT (with id), then reload the list.
     * @returns {Promise<boolean>} true on success; false with `errors` filled on 422
     */
    async function save(payload, id = null) {
        saving.value = true;
        resetErrors();

        try {
            if (id === null || id === undefined) {
                await api.create(payload);
                if (page.value !== 1) {
                    page.value = 1; // newest first: show the created row
                } else {
                    await fetch();
                }
            } else {
                await api.update(id, payload);
                await fetch();
            }
            return true;
        } catch (e) {
            if (e?.response?.status === 422) {
                errors.value = e.response.data?.errors ?? {};
            }
            return false;
        } finally {
            saving.value = false;
        }
    }

    /**
     * DELETE then reload. 409/403 are reported by the interceptor.
     * @returns {Promise<boolean>}
     */
    async function remove(id) {
        saving.value = true;

        try {
            await api.remove(id);
            if (rows.value.length === 1 && page.value > 1) {
                page.value -= 1; // the page watcher fetches
            } else {
                await fetch();
            }
            return true;
        } catch {
            return false;
        } finally {
            saving.value = false;
        }
    }

    if (immediate) {
        fetch();
    }

    return { rows, meta, loading, search, page, errors, saving, error, fetch, save, remove, resetErrors };
}
