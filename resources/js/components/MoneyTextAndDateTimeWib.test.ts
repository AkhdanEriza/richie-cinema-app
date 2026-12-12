import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import DateTimeWib from './DateTimeWib.vue';
import MoneyText from './MoneyText.vue';

describe('MoneyText and DateTimeWib', () => {
    it('renders rupiah money and WIB time with semantic time element', () => {
        const moneyWrapper = mount(MoneyText, {
            props: { value: 45000 },
        });
        expect(moneyWrapper.text()).toBe('Rp 45.000');

        const timeWrapper = mount(DateTimeWib, {
            props: {
                value: '2026-12-05T12:00:00Z',
                format: 'time',
            },
        });
        expect(timeWrapper.find('time').attributes('datetime')).toBe(
            '2026-12-05T12:00:00Z',
        );
        expect(timeWrapper.text()).toBe('19.00 WIB');
    });
});
