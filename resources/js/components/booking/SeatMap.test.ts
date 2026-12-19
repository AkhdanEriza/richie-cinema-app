import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import type { SeatState } from '@/types/booking';
import SeatMap from './SeatMap.vue';

function buildAisleSeats(): SeatState[] {
    return [
        { label: 'A1', row: 1, col: 1, state: 'available' },
        { label: 'A2', row: 1, col: 2, state: 'available' },
        // col 3 is an aisle
        { label: 'A3', row: 1, col: 4, state: 'available' },
        { label: 'B1', row: 2, col: 1, state: 'available' },
        { label: 'B2', row: 2, col: 2, state: 'held' },
        // col 3 is an aisle
        { label: 'B3', row: 2, col: 4, state: 'sold' },
    ];
}

function buildLargeStudioSeats(): SeatState[] {
    const seats: SeatState[] = [];
    for (let row = 1; row <= 10; row += 1) {
        const rowLabel = String.fromCharCode(64 + row);
        for (let num = 1; num <= 14; num += 1) {
            const col = num > 7 ? num + 1 : num;
            seats.push({
                label: `${rowLabel}${num}`,
                row,
                col,
                state: 'available',
            });
        }
    }

    return seats;
}

describe('SeatMap', () => {
    it('renders grid coordinates, aisles, row labels, and 140-seat studio cleanly (T-FE-06)', () => {
        const wrapper = mount(SeatMap, {
            props: {
                seats: buildAisleSeats(),
                rows: 2,
                cols: 4,
                max: 6,
                modelValue: [],
                rowLabels: ['A', 'B'],
            },
        });

        expect(wrapper.find('[role="grid"]').exists()).toBe(true);
        expect(wrapper.findAll('[role="row"]')).toHaveLength(2);
        expect(wrapper.findAll('[data-aisle="true"]')).toHaveLength(2);
        expect(wrapper.findAll('button[data-seat-label]')).toHaveLength(6);
        expect(wrapper.text()).toContain('LAYAR');
        expect(
            wrapper.findAll('[role="rowheader"]').map((n) => n.text()),
        ).toEqual(['A', 'B']);

        const largeWrapper = mount(SeatMap, {
            props: {
                seats: buildLargeStudioSeats(),
                rows: 10,
                cols: 15,
                max: 6,
                modelValue: [],
            },
        });
        expect(largeWrapper.findAll('button[data-seat-label]')).toHaveLength(
            140,
        );
        expect(largeWrapper.findAll('[data-aisle="true"]')).toHaveLength(10);
    }, 10_000);

    it('supports keyboard roving tabindex navigation across aisles and toggles seats (T-FE-07)', async () => {
        const wrapper = mount(SeatMap, {
            props: {
                seats: buildAisleSeats(),
                rows: 2,
                cols: 4,
                max: 2,
                modelValue: [],
            },
            attachTo: document.body,
        });

        const a1 = wrapper.find('button[data-seat-label="A1"]');
        expect(a1.attributes('tabindex')).toBe('0');
        (a1.element as HTMLButtonElement).focus();

        // Move right A1 -> A2 -> A3 (skipping aisle at col 3)
        await a1.trigger('keydown', { key: 'ArrowRight' });
        expect(document.activeElement?.getAttribute('data-seat-label')).toBe(
            'A2',
        );

        const a2 = wrapper.find('button[data-seat-label="A2"]');
        await a2.trigger('keydown', { key: 'ArrowRight' });
        expect(document.activeElement?.getAttribute('data-seat-label')).toBe(
            'A3',
        );

        // Select A3 with Space
        const a3 = wrapper.find('button[data-seat-label="A3"]');
        await a3.trigger('keydown', { key: ' ' });
        expect(wrapper.emitted('update:modelValue')?.[0]).toEqual([['A3']]);

        // Home moves to A1, End moves to A3
        await a3.trigger('keydown', { key: 'Home' });
        expect(document.activeElement?.getAttribute('data-seat-label')).toBe(
            'A1',
        );
        await a1.trigger('keydown', { key: 'End' });
        expect(document.activeElement?.getAttribute('data-seat-label')).toBe(
            'A3',
        );

        // ArrowDown moves to B3 (closest col in row 2), ArrowLeft moves to B2, ArrowUp moves to A2
        await a3.trigger('keydown', { key: 'ArrowDown' });
        expect(document.activeElement?.getAttribute('data-seat-label')).toBe(
            'B3',
        );
        await wrapper.find('button[data-seat-label="B3"]').trigger('keydown', {
            key: 'ArrowLeft',
        });
        expect(document.activeElement?.getAttribute('data-seat-label')).toBe(
            'B2',
        );
        await wrapper.find('button[data-seat-label="B2"]').trigger('keydown', {
            key: 'ArrowUp',
        });
        expect(document.activeElement?.getAttribute('data-seat-label')).toBe(
            'A2',
        );

        // Enter selects A2
        await a2.trigger('keydown', { key: 'Enter' });
        expect(wrapper.emitted('update:modelValue')?.[1]).toEqual([['A2']]);

        wrapper.unmount();
    });

    it('exposes exact accessible labels, aria-pressed, and aria-disabled for all six states (T-FE-08)', () => {
        const seats: SeatState[] = [
            { label: 'A1', row: 1, col: 1, state: 'available' },
            { label: 'A2', row: 1, col: 2, state: 'available' },
            { label: 'A3', row: 1, col: 3, state: 'held' },
            { label: 'A4', row: 1, col: 4, state: 'sold' },
            { label: 'A5', row: 1, col: 5, state: 'unavailable' },
            { label: 'A6', row: 1, col: 6, state: 'mine' },
        ];

        const wrapper = mount(SeatMap, {
            props: {
                seats,
                rows: 1,
                cols: 6,
                max: 6,
                modelValue: ['A2'],
            },
        });

        const a1 = wrapper.find('button[data-seat-label="A1"]');
        expect(a1.attributes('aria-label')).toBe('Baris A, kursi 1, tersedia');
        expect(a1.attributes('aria-pressed')).toBe('false');
        expect(a1.attributes('aria-disabled')).toBeUndefined();

        const a2 = wrapper.find('button[data-seat-label="A2"]');
        expect(a2.attributes('aria-label')).toBe('Baris A, kursi 2, dipilih');
        expect(a2.attributes('aria-pressed')).toBe('true');
        expect(a2.attributes('aria-disabled')).toBeUndefined();

        const a3 = wrapper.find('button[data-seat-label="A3"]');
        expect(a3.attributes('aria-label')).toBe(
            'Baris A, kursi 3, sedang dikunci pengguna lain',
        );
        expect(a3.attributes('aria-pressed')).toBeUndefined();
        expect(a3.attributes('aria-disabled')).toBe('true');

        const a4 = wrapper.find('button[data-seat-label="A4"]');
        expect(a4.attributes('aria-label')).toBe(
            'Baris A, kursi 4, sudah terjual',
        );
        expect(a4.attributes('aria-pressed')).toBeUndefined();
        expect(a4.attributes('aria-disabled')).toBe('true');

        const a5 = wrapper.find('button[data-seat-label="A5"]');
        expect(a5.attributes('aria-label')).toBe(
            'Baris A, kursi 5, tidak tersedia',
        );
        expect(a5.attributes('aria-pressed')).toBeUndefined();
        expect(a5.attributes('aria-disabled')).toBe('true');

        const a6 = wrapper.find('button[data-seat-label="A6"]');
        expect(a6.attributes('aria-label')).toBe(
            'Baris A, kursi 6, milik pesanan kamu',
        );
        expect(a6.attributes('aria-pressed')).toBeUndefined();
        expect(a6.attributes('aria-disabled')).toBe('true');
    });

    it('renders only seat labels without exposing internal seat ids in the DOM (T-FE-09)', () => {
        const seatWithExtraId = {
            id: 987654,
            seat_id: 987654,
            label: 'C5',
            row: 1,
            col: 1,
            state: 'available',
        } as SeatState;

        const wrapper = mount(SeatMap, {
            props: {
                seats: [seatWithExtraId],
                rows: 1,
                cols: 1,
                max: 6,
                modelValue: [],
            },
        });

        const html = wrapper.html();
        expect(html).toContain('data-seat-label="C5"');
        expect(html).not.toContain('987654');
        expect(html).not.toContain('data-seat-id');
        expect(html).not.toContain('seat_id');
    });
});
