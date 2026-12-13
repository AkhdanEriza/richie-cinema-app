import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vite-plus/test';
import { vi } from 'vite-plus/test';
import ConfirmDialog from './ConfirmDialog.vue';
import FlashMessages from './FlashMessages.vue';
import FormField from './FormField.vue';
import StatusBadge from './StatusBadge.vue';

const flashState = {
    success: 'Data tersimpan.',
    error: 'Terjadi kesalahan.',
    info: null as string | null,
};

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({
        props: {
            flash: flashState,
        },
    }),
}));

describe('Admin shared components', () => {
    it('renders StatusBadge with icon and text label', () => {
        const active = mount(StatusBadge, {
            props: { variant: 'active', label: 'Aktif' },
        });
        expect(active.text()).toContain('Aktif');
        expect(active.find('svg').exists()).toBe(true);

        const deleted = mount(StatusBadge, {
            props: { variant: 'deleted', label: 'Dihapus' },
        });
        expect(deleted.text()).toContain('Dihapus');
        expect(deleted.find('svg').exists()).toBe(true);
    });

    it('wires FormField label, hint, and error via aria-describedby', () => {
        const wrapper = mount(FormField, {
            props: {
                id: 'film-title',
                label: 'Judul Film',
                hint: 'Maksimal 200 karakter.',
                error: 'Kolom judul wajib diisi.',
                required: true,
            },
            slots: {
                default:
                    '<template #default="{ describedBy, invalid }"><input id="film-title" :aria-describedby="describedBy" :aria-invalid="invalid" /></template>',
            },
        });

        const label = wrapper.find('label');
        const input = wrapper.find('#film-title');

        expect(label.attributes('for')).toBe('film-title');
        expect(label.text()).toContain('Judul Film');
        expect(input.attributes('aria-describedby')).toBe(
            'film-title-hint film-title-error',
        );
        expect(input.attributes('aria-invalid')).toBe('true');
        expect(wrapper.find('[role="alert"]').text()).toContain(
            'Kolom judul wajib diisi.',
        );
    });

    it('renders FlashMessages with polite and assertive live regions', () => {
        const wrapper = mount(FlashMessages);

        const statusRegion = wrapper.find('[role="status"]');
        const alertRegion = wrapper.find('[role="alert"]');

        expect(statusRegion.attributes('aria-live')).toBe('polite');
        expect(statusRegion.text()).toContain('Data tersimpan.');
        expect(alertRegion.attributes('aria-live')).toBe('assertive');
        expect(alertRegion.text()).toContain('Terjadi kesalahan.');
    });

    it('emits confirm and cancel events from ConfirmDialog', async () => {
        const wrapper = mount(ConfirmDialog, {
            props: {
                open: true,
                title: 'Hapus Film',
                description: 'Yakin ingin menghapus film ini?',
                confirmLabel: 'Hapus Film',
                danger: true,
            },
            global: {
                stubs: {
                    Dialog: { template: '<div><slot /></div>' },
                    DialogContent: { template: '<div><slot /></div>' },
                    DialogHeader: { template: '<div><slot /></div>' },
                    DialogTitle: { template: '<h2><slot /></h2>' },
                    DialogDescription: { template: '<p><slot /></p>' },
                    DialogFooter: { template: '<div><slot /></div>' },
                },
            },
        });

        const buttons = wrapper.findAll('button');
        expect(buttons).toHaveLength(2);

        await buttons[0].trigger('click');
        expect(wrapper.emitted('update:open')?.[0]).toEqual([false]);

        await buttons[1].trigger('click');
        expect(wrapper.emitted('confirm')).toHaveLength(1);
    });
});
