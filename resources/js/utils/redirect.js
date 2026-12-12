/**
 * Returns the redirect target only if it is an in-app path ("/..."), never
 * a protocol-relative or absolute URL ("//evil.com", "/\\evil.com", "https://...").
 *
 * @param {unknown} value usually route.query.redirect
 * @param {string} [fallback]
 */
export function safeRedirect(value, fallback = '/') {
    const target = Array.isArray(value) ? value[0] : value;
    if (typeof target !== 'string' || !target.startsWith('/') || target.startsWith('//') || target.startsWith('/\\')) {
        return fallback;
    }
    return target;
}
