import { describe, expect, it } from 'vitest';
import { formatDateTime, formatVnd } from './format';

// Intl uses non-breaking spaces; normalise them for readable assertions.
const plain = (s) => s.replace(/\s/g, ' ');

describe('formatVnd', () => {
    it('formats integer VND with dot grouping and no decimals', () => {
        expect(plain(formatVnd(1250000))).toBe('1.250.000 ₫');
        expect(plain(formatVnd(0))).toBe('0 ₫');
        expect(plain(formatVnd('5000'))).toBe('5.000 ₫');
    });

    it('returns an empty string for missing or invalid values', () => {
        expect(formatVnd(null)).toBe('');
        expect(formatVnd(undefined)).toBe('');
        expect(formatVnd('')).toBe('');
        expect(formatVnd('abc')).toBe('');
    });
});

describe('formatDateTime', () => {
    it('shows the time in the store time zone, day first', () => {
        expect(formatDateTime('2026-12-12T09:30:00+07:00')).toBe('12/12/2026 09:30');
        expect(formatDateTime('2026-12-12T02:30:00Z')).toBe('12/12/2026 09:30');
    });

    it('returns an empty string for missing or invalid values', () => {
        expect(formatDateTime(null)).toBe('');
        expect(formatDateTime('not a date')).toBe('');
    });
});
