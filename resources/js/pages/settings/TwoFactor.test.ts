import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vite-plus/test';
import TwoFactor from './TwoFactor.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: {
        name: 'Head',
        template: '<div />',
    },
}));

vi.mock('@/components/ManageTwoFactor.vue', () => ({
    default: {
        name: 'ManageTwoFactor',
        template: '<div />',
    },
}));

vi.mock('@/routes/settings/two-factor', () => ({
    show: () => ({ url: '/settings/two-factor', method: 'get' }),
}));

describe('TwoFactor settings page', () => {
    it('maps Fortify confirmation status token to localized success banner', () => {
        const wrapper = mount(TwoFactor, {
            props: {
                status: 'two-factor-authentication-confirmed',
            },
        });

        const banner = wrapper.find('[role="status"]');

        expect(banner.exists()).toBe(true);
        expect(banner.text()).toContain(
            'Autentikasi dua faktor berhasil diaktifkan.',
        );
        expect(banner.classes()).toContain('bg-[var(--success-bg)]');
    });

    it('renders warning banner for middleware status messages', () => {
        const wrapper = mount(TwoFactor, {
            props: {
                status: 'Aktifkan autentikasi dua faktor terlebih dahulu sebelum mengakses fitur ini.',
            },
        });

        const banner = wrapper.find('[role="status"]');

        expect(banner.exists()).toBe(true);
        expect(banner.text()).toContain(
            'Aktifkan autentikasi dua faktor terlebih dahulu sebelum mengakses fitur ini.',
        );
        expect(banner.classes()).toContain('bg-[var(--warning-bg)]');
    });
});
