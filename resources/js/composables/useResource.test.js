import { describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import { useResource } from './useResource';

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

function page(rows, current = 1, last = 1) {
    return { data: rows, meta: { current_page: current, last_page: last, total: rows.length } };
}

function fakeApi(overrides = {}) {
    return {
        list: vi.fn().mockResolvedValue(page([{ id: 1, name: 'Drinks' }])),
        create: vi.fn().mockResolvedValue({ data: { id: 2 } }),
        update: vi.fn().mockResolvedValue({ data: { id: 1 } }),
        remove: vi.fn().mockResolvedValue(''),
        ...overrides,
    };
}

const validationError = { response: { status: 422, data: { errors: { name: ['The name field is required.'] } } } };

describe('useResource', () => {
    it('loads the first page with search, page and per_page', async () => {
        const api = fakeApi();
        const { rows, meta, loading } = useResource(api, { perPage: 20 });
        expect(loading.value).toBe(true);
        await flush();

        expect(api.list).toHaveBeenCalledWith({ search: undefined, page: 1, per_page: 20 });
        expect(rows.value).toEqual([{ id: 1, name: 'Drinks' }]);
        expect(meta.value.total).toBe(1);
        expect(loading.value).toBe(false);
    });

    it('refetches from page 1 when the search changes', async () => {
        const api = fakeApi();
        const resource = useResource(api);
        await flush();
        resource.page.value = 3;
        await nextTick();
        await flush();

        resource.search.value = 'tea';
        await nextTick();
        await flush();

        expect(resource.page.value).toBe(1);
        expect(api.list).toHaveBeenLastCalledWith({ search: 'tea', page: 1, per_page: 15 });
    });

    it('save() creates or updates and reports success', async () => {
        const api = fakeApi();
        const resource = useResource(api);
        await flush();

        expect(await resource.save({ name: 'Snacks' })).toBe(true);
        expect(api.create).toHaveBeenCalledWith({ name: 'Snacks' });

        expect(await resource.save({ name: 'Drinks 2' }, 1)).toBe(true);
        expect(api.update).toHaveBeenCalledWith(1, { name: 'Drinks 2' });
        expect(resource.saving.value).toBe(false);
    });

    it('save() fills errors on 422 and returns false', async () => {
        const api = fakeApi({ create: vi.fn().mockRejectedValue(validationError) });
        const resource = useResource(api);
        await flush();

        expect(await resource.save({ name: '' })).toBe(false);
        expect(resource.errors.value).toEqual({ name: ['The name field is required.'] });

        resource.resetErrors();
        expect(resource.errors.value).toEqual({});
    });

    it('remove() returns false on 409 and keeps the rows', async () => {
        const api = fakeApi({ remove: vi.fn().mockRejectedValue({ response: { status: 409 } }) });
        const resource = useResource(api);
        await flush();

        expect(await resource.remove(1)).toBe(false);
        expect(resource.rows.value).toHaveLength(1);
    });

    it('remove() of the last row on a page goes back one page', async () => {
        const api = fakeApi({ list: vi.fn().mockResolvedValue(page([{ id: 16 }], 2, 2)) });
        const resource = useResource(api, { immediate: false });
        resource.page.value = 2;
        await nextTick();
        await flush();

        expect(await resource.remove(16)).toBe(true);
        expect(resource.page.value).toBe(1);
    });
});
