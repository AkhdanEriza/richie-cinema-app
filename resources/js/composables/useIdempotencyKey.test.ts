import { afterEach, describe, expect, it, vi } from 'vitest';
import { useIdempotencyKey } from './useIdempotencyKey';

describe('useIdempotencyKey', () => {
    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('creates a stable key matching the server pattern and refreshes cleanly', () => {
        const pattern = /^[A-Za-z0-9-]{20,64}$/;
        const { key, refresh } = useIdempotencyKey();

        const first = key.value;
        expect(first).toMatch(pattern);
        expect(key.value).toBe(first);

        const second = refresh();
        expect(second).toMatch(pattern);
        expect(second).not.toBe(first);
        expect(key.value).toBe(second);
    });

    it('throws explicitly when no secure randomness source is available', () => {
        vi.stubGlobal('crypto', undefined);

        expect(() => useIdempotencyKey()).toThrow(
            'Sumber acak kriptografis tidak tersedia di browser ini.',
        );
    });
});
