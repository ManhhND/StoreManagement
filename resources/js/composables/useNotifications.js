import { reactive, readonly } from 'vue';

// Global notification queue. Module-level state so the axios interceptor
// (outside any component) can push messages; <AppNotifications> renders them.
const state = reactive({ items: [] });
let nextId = 1;

const DEFAULT_TIMEOUT = 6000;

/**
 * @param {string} message
 * @param {'info'|'success'|'warning'|'danger'} [type]
 * @param {{ timeout?: number }} [options] timeout in ms, 0 = stay until closed
 * @returns {number} notification id
 */
export function notify(message, type = 'info', { timeout = DEFAULT_TIMEOUT } = {}) {
    const id = nextId++;
    state.items.push({ id, message, type });

    if (timeout > 0) {
        setTimeout(() => dismiss(id), timeout);
    }

    return id;
}

export const notifySuccess = (message, options) => notify(message, 'success', options);
export const notifyError = (message, options) => notify(message, 'danger', options);

export function dismiss(id) {
    const index = state.items.findIndex((item) => item.id === id);
    if (index !== -1) {
        state.items.splice(index, 1);
    }
}

export function clearNotifications() {
    state.items.splice(0);
}

export function useNotifications() {
    return {
        notifications: readonly(state).items,
        notify,
        notifySuccess,
        notifyError,
        dismiss,
        clear: clearNotifications,
    };
}
