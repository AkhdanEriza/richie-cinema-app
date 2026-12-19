import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vite-plus/test';
import type { AdminStudioSeatItem } from '@/types/admin';
import PricingMatrix from './PricingMatrix.vue';
import SeatLayoutEditor from './SeatLayoutEditor.vue';

describe('SeatLayoutEditor component', () => {
    it('generates auto rows, inserts an aisle with renumbering, and exposes no internal ids', async () => {
        const wrapper = mount(SeatLayoutEditor, {
            props: {
                gridRows: 2,
                gridCols: 3,
                modelValue: [],
                structureLocked: false,
            },
        });

        const autoBtn = wrapper
            .findAll('button')
            .find((button) => button.text().includes('Buat Baris Otomatis'));
        await autoBtn?.trigger('click');

        const generated = wrapper.emitted('update:modelValue')?.[0]?.[0] as
            | AdminStudioSeatItem[]
            | undefined;
        expect(generated).toHaveLength(6);
        expect(
            generated?.map((seat) => `${seat.row_label}${seat.number}`),
        ).toEqual(['A1', 'A2', 'A3', 'B1', 'B2', 'B3']);

        await wrapper.setProps({ modelValue: generated });

        await wrapper.find('#layout-aisle-col').setValue('2');
        const aisleBtn = wrapper
            .findAll('button')
            .find((button) => button.text().includes('Jadikan Lorong'));
        await aisleBtn?.trigger('click');

        const afterAisle = wrapper.emitted('update:modelValue')?.[1]?.[0] as
            | AdminStudioSeatItem[]
            | undefined;
        expect(afterAisle).toHaveLength(4);
        expect(
            afterAisle?.map((seat) => `${seat.row_label}${seat.number}`),
        ).toEqual(['A1', 'A2', 'B1', 'B2']);
        expect(wrapper.html()).not.toContain('data-seat-id');
        expect(wrapper.html()).not.toContain('"id":');
    });

    it('locks structure controls when structureLocked is true and blocks disabling active-claim seats', async () => {
        const seats: AdminStudioSeatItem[] = [
            {
                row_label: 'A',
                number: 1,
                grid_row: 1,
                grid_col: 1,
                is_enabled: true,
                has_active_claim: true,
                has_booking_history: true,
            },
            {
                row_label: 'A',
                number: 2,
                grid_row: 1,
                grid_col: 2,
                is_enabled: true,
                has_active_claim: false,
                has_booking_history: false,
            },
        ];

        const wrapper = mount(SeatLayoutEditor, {
            props: {
                gridRows: 1,
                gridCols: 2,
                modelValue: seats,
                structureLocked: true,
            },
        });

        const autoBtn = wrapper
            .findAll('button')
            .find((button) => button.text().includes('Buat Baris Otomatis'));
        expect(autoBtn?.attributes('disabled')).toBeDefined();

        const lockedSeat = wrapper.find(
            'button[aria-label*="kursi A1, memiliki klaim aktif"]',
        );
        await lockedSeat.trigger('click');
        expect(wrapper.emitted('update:modelValue')).toBeUndefined();
        expect(wrapper.find('[role="status"]').text()).toContain('klaim aktif');

        const unlockedSeat = wrapper.find(
            'button[aria-label*="kursi A2, aktif"]',
        );
        await unlockedSeat.trigger('click');
        const toggled = wrapper.emitted('update:modelValue')?.[0]?.[0] as
            | AdminStudioSeatItem[]
            | undefined;
        expect(toggled?.[1]?.is_enabled).toBe(false);
    });
});

describe('PricingMatrix component', () => {
    it('renders all six pricing cells with formatted rupiah preview, emits updates, and binds errors', async () => {
        const rules = [
            {
                studio_type: 'regular' as const,
                day_type: 'weekday' as const,
                price: 45000 as number | '',
            },
            {
                studio_type: 'regular' as const,
                day_type: 'weekend' as const,
                price: 60000 as number | '',
            },
            {
                studio_type: 'premier' as const,
                day_type: 'weekday' as const,
                price: 90000 as number | '',
            },
            {
                studio_type: 'premier' as const,
                day_type: 'weekend' as const,
                price: 110000 as number | '',
            },
            {
                studio_type: 'large_screen' as const,
                day_type: 'weekday' as const,
                price: 65000 as number | '',
            },
            {
                studio_type: 'large_screen' as const,
                day_type: 'weekend' as const,
                price: 80000 as number | '',
            },
        ];

        const wrapper = mount(PricingMatrix, {
            props: {
                rules,
                errors: {
                    'rules.0.price':
                        'Kolom harga harus antara Rp 1.000 sampai Rp 1.000.000.',
                },
                priceMin: 1000,
                priceMax: 1000000,
            },
        });

        expect(wrapper.findAll('input[type="number"]')).toHaveLength(6);
        expect(wrapper.text()).toContain('Rp 60.000');

        const firstInput = wrapper.find('#pricing-regular-weekday');
        expect(firstInput.attributes('aria-invalid')).toBe('true');
        expect(firstInput.attributes('aria-describedby')).toBe(
            'pricing-regular-weekday-error',
        );
        expect(wrapper.find('#pricing-regular-weekday-error').text()).toContain(
            'Rp 1.000',
        );

        await firstInput.setValue('50000');
        expect(wrapper.emitted('update:price')?.[0]).toEqual([0, 50000]);

        await firstInput.setValue('1000e2');
        expect(wrapper.emitted('update:price')?.[1]).toEqual([0, 100000]);

        await firstInput.setValue('1000.5');
        expect(wrapper.emitted('update:price')?.[2]).toEqual([0, '']);
    });
});
