import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import PaymentMethodPicker from './PaymentMethodPicker.vue';

describe('PaymentMethodPicker', () => {
    it('renders all three payment methods and emits selected value', async () => {
        const wrapper = mount(PaymentMethodPicker, {
            props: {
                modelValue: 'qris',
            },
        });

        expect(wrapper.text()).toContain('QRIS');
        expect(wrapper.text()).toContain('E-Wallet');
        expect(wrapper.text()).toContain('Virtual Account');

        const ewalletRadio = wrapper.find('input[value="ewallet"]');
        await ewalletRadio.trigger('change');

        expect(wrapper.emitted('update:modelValue')).toEqual([['ewallet']]);
        wrapper.unmount();
    });

    it('disables inputs and renders validation error when provided', async () => {
        const wrapper = mount(PaymentMethodPicker, {
            props: {
                modelValue: 'qris',
                disabled: true,
                error: 'Pilih metode pembayaran yang valid.',
            },
        });

        const radios = wrapper.findAll('input[type="radio"]');
        expect(radios).toHaveLength(3);
        for (const radio of radios) {
            expect(radio.attributes('disabled')).toBeDefined();
        }

        expect(wrapper.find('[role="alert"]').text()).toBe(
            'Pilih metode pembayaran yang valid.',
        );

        await radios[1].trigger('change');
        expect(wrapper.emitted('update:modelValue')).toBeUndefined();

        wrapper.unmount();
    });
});
