import { describe, expect, it } from 'vitest';
import { safeRedirect } from './redirect';

describe('safeRedirect', () => {
    it('accepts in-app paths', () => {
        expect(safeRedirect('/products')).toBe('/products');
        expect(safeRedirect('/invoices/12?x=1#top')).toBe('/invoices/12?x=1#top');
        expect(safeRedirect(['/vendors'])).toBe('/vendors');
    });

    it('rejects external, protocol-relative and missing targets', () => {
        expect(safeRedirect('//evil.example.com')).toBe('/');
        expect(safeRedirect('/\\evil.example.com')).toBe('/');
        expect(safeRedirect('https://evil.example.com')).toBe('/');
        expect(safeRedirect('products')).toBe('/');
        expect(safeRedirect(undefined)).toBe('/');
        expect(safeRedirect(null, '/home')).toBe('/home');
    });
});
