import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vite-plus/test';
import { ref } from 'vue';
import TwoFactorSetupModal from './TwoFactorSetupModal.vue';

const sampleSvg =
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><circle data-testid="qr-marker" cx="5" cy="5" r="4" /></svg>';

vi.mock('@/composables/useTwoFactorAuth', () => ({
    useTwoFactorAuth: () => ({
        qrCodeSvg: ref(sampleSvg),
        manualSetupKey: ref('ABCDEF123456'),
        recoveryCodesList: ref([]),
        errors: ref([]),
        hasSetupData: ref(true),
        clearSetupData: vi.fn(),
        clearErrors: vi.fn(),
        clearTwoFactorAuthData: vi.fn(),
        fetchQrCode: vi.fn(),
        fetchSetupKey: vi.fn(),
        fetchSetupData: vi.fn(),
        fetchRecoveryCodes: vi.fn(),
    }),
}));

vi.mock('@inertiajs/vue3', () => ({
    Form: {
        name: 'Form',
        template: '<form><slot :errors="{}" :processing="false" /></form>',
    },
}));

vi.mock('@/routes/two-factor', () => ({
    confirm: {
        form: () => ({}),
    },
}));

describe('TwoFactorSetupModal', () => {
    it('renders QR code safely via img data URI instead of inline SVG HTML', () => {
        const wrapper = mount(TwoFactorSetupModal, {
            props: {
                isOpen: true,
                requiresConfirmation: true,
                twoFactorEnabled: false,
            },
            global: {
                stubs: {
                    Dialog: { template: '<div><slot /></div>' },
                    DialogContent: { template: '<div><slot /></div>' },
                    DialogHeader: { template: '<div><slot /></div>' },
                    DialogTitle: { template: '<h2><slot /></h2>' },
                    DialogDescription: { template: '<p><slot /></p>' },
                },
            },
        });

        const qrImage = wrapper.find(
            'img[alt="Two-factor authentication QR code"]',
        );

        expect(qrImage.exists()).toBe(true);
        expect(qrImage.attributes('src')).toBe(
            `data:image/svg+xml;charset=utf-8,${encodeURIComponent(sampleSvg)}`,
        );
        expect(wrapper.find('[data-testid="qr-marker"]').exists()).toBe(false);
    });
});
