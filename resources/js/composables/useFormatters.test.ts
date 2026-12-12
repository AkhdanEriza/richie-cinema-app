import { describe, expect, it } from 'vitest';
import {
    formatAgeRating,
    formatDateWib,
    formatDuration,
    formatRupiah,
    formatStudioType,
    formatTimeWib,
    toWibDateString,
} from './useFormatters';

describe('useFormatters', () => {
    it('formats Indonesian rupiah with dot thousand separator', () => {
        expect(formatRupiah(45000)).toBe('Rp 45.000');
        expect(formatRupiah(100000)).toBe('Rp 100.000');
        expect(formatRupiah(0)).toBe('Rp 0');
    });

    it('converts UTC timestamps to WIB (UTC+7) formatted with dot and WIB suffix', () => {
        expect(formatTimeWib('2026-12-05T12:00:00Z')).toBe('19.00 WIB');
        expect(formatTimeWib('2026-12-05T17:30:00Z')).toBe('00.30 WIB');
        expect(toWibDateString('2026-12-05T17:30:00Z')).toBe('2026-12-06');
    });

    it('formats WIB dates, duration, age rating, and studio type', () => {
        expect(formatDateWib('2026-12-05')).toContain('Des 2026');
        expect(formatDuration(118)).toBe('1 jam 58 menit');
        expect(formatDuration(120)).toBe('2 jam');
        expect(formatDuration(45)).toBe('45 menit');
        expect(formatAgeRating('SU')).toBe('Semua Umur');
        expect(formatAgeRating('13+')).toBe('13+');
        expect(formatStudioType('regular')).toBe('Reguler');
        expect(formatStudioType('premier')).toBe('Premier');
        expect(formatStudioType('large_screen')).toBe('Layar Lebar');
    });
});
