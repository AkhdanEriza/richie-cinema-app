import { describe, expect, it } from 'vitest';
import { nextTick, ref } from 'vue';
import type { SeatState } from '@/types/booking';
import { useSeatSelection } from './useSeatSelection';

function makeSeats(): SeatState[] {
    return [
        { label: 'A1', row: 1, col: 1, state: 'available' },
        { label: 'A2', row: 1, col: 2, state: 'available' },
        { label: 'A3', row: 1, col: 3, state: 'available' },
        { label: 'A4', row: 1, col: 4, state: 'held' },
        { label: 'A5', row: 1, col: 5, state: 'sold' },
        { label: 'A6', row: 1, col: 6, state: 'unavailable' },
        { label: 'A7', row: 1, col: 7, state: 'mine' },
    ];
}

describe('useSeatSelection (T-FE-04)', () => {
    it('allows selecting available seats up to max and rejects exceeding max', () => {
        const seats = ref(makeSeats());
        const selection = useSeatSelection(2, seats);

        expect(selection.toggle('A1')).toBe(true);
        expect(selection.toggle('A2')).toBe(true);
        expect(selection.selected.value).toEqual(['A1', 'A2']);
        expect(selection.announcement.value).toBe(
            'Kursi A2 dipilih, 2 dari 2.',
        );

        expect(selection.toggle('A3')).toBe(false);
        expect(selection.selected.value).toEqual(['A1', 'A2']);
        expect(selection.announcement.value).toBe(
            'Maksimal 2 kursi per pesanan.',
        );

        expect(selection.toggle('A1')).toBe(true);
        expect(selection.selected.value).toEqual(['A2']);
    });

    it('rejects toggling non-available seats', () => {
        const seats = ref(makeSeats());
        const selection = useSeatSelection(6, seats);

        for (const label of ['A4', 'A5', 'A6', 'A7', 'Z9']) {
            expect(selection.toggle(label)).toBe(false);
        }

        expect(selection.selected.value).toEqual([]);
    });

    it('drops selected seats that become unavailable on polling updates and announces them', async () => {
        const seats = ref(makeSeats());
        const selection = useSeatSelection(6, seats);

        selection.toggle('A1');
        selection.toggle('A2');

        seats.value = seats.value.map((seat) =>
            seat.label === 'A2' ? { ...seat, state: 'held' } : seat,
        );
        await nextTick();

        expect(selection.selected.value).toEqual(['A1']);
        expect(selection.conflictHighlights.value).toEqual(['A2']);
        expect(selection.announcement.value).toContain('A2');
    });

    it('removes and highlights server conflict labels', () => {
        const seats = ref(makeSeats());
        const selection = useSeatSelection(6, seats);

        selection.toggle('A1');
        selection.toggle('A2');

        const removed = selection.applyServerConflicts(['A2', 'A3']);

        expect(removed).toEqual(['A2']);
        expect(selection.selected.value).toEqual(['A1']);
        expect(selection.conflictHighlights.value).toEqual(['A2', 'A3']);
        expect(selection.announcement.value).toContain('A2');
    });
});
