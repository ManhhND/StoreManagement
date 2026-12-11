const vndFormatter = new Intl.NumberFormat('vi-VN', {
    style: 'currency',
    currency: 'VND',
    maximumFractionDigits: 0,
});

const dateTimeFormatter = new Intl.DateTimeFormat('vi-VN', {
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
    timeZone: 'Asia/Ho_Chi_Minh',
});

/**
 * Money is an integer number of VND (docs/API.md). Every screen formats
 * money through this function.
 *
 * @param {number|string|null|undefined} n
 * @returns {string} e.g. "1.250.000 ₫"; '' for null/undefined/non-numeric
 */
export function formatVnd(n) {
    if (n === null || n === undefined || n === '') {
        return '';
    }
    const value = Number(n);
    return Number.isFinite(value) ? vndFormatter.format(value) : '';
}

/**
 * @param {string|null|undefined} iso ISO 8601 timestamp from the API
 * @returns {string} e.g. "12/12/2026 09:30" in the store's time zone; '' when empty/invalid
 */
export function formatDateTime(iso) {
    if (!iso) {
        return '';
    }
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) {
        return '';
    }
    const part = Object.fromEntries(dateTimeFormatter.formatToParts(date).map((p) => [p.type, p.value]));
    return `${part.day}/${part.month}/${part.year} ${part.hour}:${part.minute}`;
}
