import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vite-plus/test';
import { ref } from 'vue';
import TwoFactorRecoveryCodes from './TwoFactorRecoveryCodes.vue';

const fetchRecoveryCodesMock = vi.fn(async () => {
    recoveryCodesListMock.value = ['CODE-1111', 'CODE-2222'];
});
const recoveryCodesListMock = ref<string[]>([]);

vi.mock('@/composables/useTwoFactorAuth', () => ({
    useTwoFactorAuth: () => ({
        recoveryCodesList: recoveryCodesListMock,
        fetchRecoveryCodes: fetchRecoveryCodesMock,
        errors: ref<string[]>([]),
    }),
}));

vi.mock('@inertiajs/vue3', () => ({
    Form: {
        name: 'Form',
        template: '<form><slot :processing="false" /></form>',
    },
    Link: {
        name: 'Link',
        template: '<a><slot /></a>',
    },
}));

vi.mock('@/routes/password', () => ({
    confirm: () => ({ url: '/user/confirm-password', method: 'get' }),
}));

vi.mock('@/routes/two-factor', () => ({
    regenerateRecoveryCodes: {
        form: () => ({}),
    },
}));

describe('TwoFactorRecoveryCodes', () => {
    it('does not fetch recovery codes on mount and fetches only when revealed', async () => {
        const wrapper = mount(TwoFactorRecoveryCodes);

        expect(fetchRecoveryCodesMock).not.toHaveBeenCalled();

        await wrapper.find('button').trigger('click');

        expect(fetchRecoveryCodesMock).toHaveBeenCalledTimes(1);
    });
});
