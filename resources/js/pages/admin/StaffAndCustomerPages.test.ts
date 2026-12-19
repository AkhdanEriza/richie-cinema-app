import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vite-plus/test';
import { reactive } from 'vue';
import CustomerIndexPage from './customers/index.vue';
import CustomerShowPage from './customers/show.vue';
import StaffFormPage from './staff/form.vue';
import StaffIndexPage from './staff/index.vue';
import StaffShowPage from './staff/show.vue';

const submitMock = vi.fn();
const visitMock = vi.fn();
const getMock = vi.fn();
const postMock = vi.fn();

vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<div />' },
    Link: {
        props: ['href'],
        template:
            '<a :href="typeof href === \'string\' ? href : href?.url"><slot /></a>',
    },
    router: {
        on: () => () => {},
        visit: (...args: unknown[]) => visitMock(...args),
        get: (...args: unknown[]) => getMock(...args),
        post: (...args: unknown[]) => postMock(...args),
    },
    useForm: (initial: Record<string, unknown>) => {
        const form = reactive({
            ...initial,
            errors: {},
            processing: false,
            isDirty: false,
            reset: () => {},
            clearErrors: () => {},
            transform: (cb: (data: Record<string, unknown>) => unknown) => {
                cb(form);

                return form;
            },
            submit: submitMock,
        });

        return form;
    },
}));

vi.mock('@/routes/admin/staff', () => ({
    index: () => ({ url: '/admin/staff', method: 'get' }),
    create: () => ({ url: '/admin/staff/create', method: 'get' }),
    store: () => ({ url: '/admin/staff', method: 'post' }),
    show: (ulid: string) => ({ url: `/admin/staff/${ulid}`, method: 'get' }),
    edit: (ulid: string) => ({
        url: `/admin/staff/${ulid}/edit`,
        method: 'get',
    }),
    update: (ulid: string) => ({ url: `/admin/staff/${ulid}`, method: 'put' }),
    lock: (ulid: string) => ({
        url: `/admin/staff/${ulid}/lock`,
        method: 'post',
    }),
    unlock: (ulid: string) => ({
        url: `/admin/staff/${ulid}/unlock`,
        method: 'post',
    }),
    invitation: (ulid: string) => ({
        url: `/admin/staff/${ulid}/resend-invitation`,
        method: 'post',
    }),
    reset2fa: (ulid: string) => ({
        url: `/admin/staff/${ulid}/reset-two-factor`,
        method: 'post',
    }),
}));

vi.mock('@/routes/admin/customers', () => ({
    index: () => ({ url: '/admin/customers', method: 'get' }),
    show: (ulid: string) => ({
        url: `/admin/customers/${ulid}`,
        method: 'get',
    }),
    lock: (ulid: string) => ({
        url: `/admin/customers/${ulid}/lock`,
        method: 'post',
    }),
    unlock: (ulid: string) => ({
        url: `/admin/customers/${ulid}/unlock`,
        method: 'post',
    }),
}));

const superAdminContext = {
    role_label: 'Super Admin',
    cinema_name: null,
    can_manage_films: true,
    can_manage_cinemas: true,
};

const sampleStaff = {
    ulid: '01jteststaff00000000000001',
    name: 'Sari Wulandari',
    email: 'sari@example.com',
    role: 'cinema_admin' as const,
    role_label: 'Admin Bioskop',
    cinema: { slug: 'aeon-deltamas', name: 'AEON Mall Deltamas XXI' },
    has_password: false,
    two_factor_enabled: false,
    is_locked: false,
    locked_at: null,
    created_at: '2026-12-14T00:00:00+00:00',
    updated_at: '2026-12-14T00:00:00+00:00',
};

describe('Admin staff and customer pages', () => {
    it('renders staff index badges for role, cinema, pending invitation, and 2FA', () => {
        const wrapper = mount(StaffIndexPage, {
            props: {
                staff: {
                    data: [sampleStaff],
                    meta: { page: 1, per_page: 20, total: 1, last_page: 1 },
                },
                filters: {
                    q: null,
                    role: null,
                    cinema: null,
                    status: 'all',
                    sort: 'created_at',
                    direction: 'desc',
                    per_page: 20,
                },
                cinemas: [
                    { slug: 'aeon-deltamas', name: 'AEON Mall Deltamas XXI' },
                ],
                admin: superAdminContext,
            },
        });

        expect(wrapper.text()).toContain('Sari Wulandari');
        expect(wrapper.text()).toContain('Admin Bioskop');
        expect(wrapper.text()).toContain('Menunggu Aktivasi');
        expect(wrapper.text()).toContain('AEON Mall Deltamas XXI');
    });

    it('hides cinema select when role is super_admin and surfaces 409 conflict banner on StaffFormPage', async () => {
        submitMock.mockReset();

        const wrapper = mount(StaffFormPage, {
            props: {
                staff: sampleStaff,
                cinemas: [
                    { slug: 'aeon-deltamas', name: 'AEON Mall Deltamas XXI' },
                ],
                can_change_role: true,
                admin: superAdminContext,
            },
        });

        expect(wrapper.find('#staff-cinema').exists()).toBe(true);
        await wrapper.find('#staff-role').setValue('super_admin');
        expect(wrapper.find('#staff-cinema').exists()).toBe(false);

        await wrapper.find('form').trigger('submit');
        expect(submitMock).toHaveBeenCalledTimes(1);

        const options = submitMock.mock.calls[0][1] as {
            onHttpException: (res: { status: number }) => boolean;
        };
        expect(options.onHttpException({ status: 409 })).toBe(false);
        await wrapper.vm.$nextTick();
        expect(wrapper.text()).toContain(
            'Data telah diubah pengguna lain, muat ulang halaman.',
        );
    });

    it('shows permitted security actions on StaffShowPage and triggers resend confirmation', async () => {
        postMock.mockReset();

        const wrapper = mount(StaffShowPage, {
            props: {
                staff: sampleStaff,
                permissions: {
                    can_edit: true,
                    can_lock: true,
                    can_unlock: false,
                    can_resend_invitation: true,
                    can_reset_two_factor: false,
                },
                admin: superAdminContext,
            },
            global: {
                stubs: {
                    AccountLockDialog: true,
                    ConfirmDialog: {
                        props: ['open', 'title'],
                        emits: ['confirm', 'update:open'],
                        template:
                            '<div v-if="open"><button type="button" data-testid="confirm-btn" @click="$emit(\'confirm\')">{{ title }}</button></div>',
                    },
                },
            },
        });

        expect(wrapper.text()).toContain('Kirim Ulang Undangan');
        expect(wrapper.text()).toContain('Kunci Akun');
        expect(wrapper.text()).not.toContain('Reset 2FA');

        const resendBtn = wrapper
            .findAll('button')
            .find((b) => b.text().includes('Kirim Ulang Undangan'));
        await resendBtn?.trigger('click');
        await wrapper.find('[data-testid="confirm-btn"]').trigger('click');
        expect(postMock).toHaveBeenCalledTimes(1);
    });

    it('renders customer index and detail booking summary with audit notice', () => {
        const customer = {
            ulid: '01jtestcust000000000000001',
            name: 'Ani Kusuma',
            email: 'ani@example.com',
            is_verified: true,
            email_verified_at: '2026-12-10T00:00:00+00:00',
            is_locked: false,
            locked_at: null,
            bookings_count: 3,
            created_at: '2026-12-09T00:00:00+00:00',
        };

        const indexWrapper = mount(CustomerIndexPage, {
            props: {
                customers: {
                    data: [customer],
                    meta: { page: 1, per_page: 20, total: 1, last_page: 1 },
                },
                filters: {
                    q: null,
                    status: 'all',
                    verified: 'all',
                    sort: 'created_at',
                    direction: 'desc',
                    per_page: 20,
                },
                admin: superAdminContext,
            },
        });
        expect(indexWrapper.text()).toContain('Ani Kusuma');
        expect(indexWrapper.text()).toContain('Terverifikasi');

        const showWrapper = mount(CustomerShowPage, {
            props: {
                customer,
                booking_summary: {
                    total: 3,
                    paid: 2,
                    pending_payment: 1,
                    expired: 0,
                    cancelled: 0,
                },
                permissions: { can_lock: true, can_unlock: false },
                admin: superAdminContext,
            },
            global: {
                stubs: { AccountLockDialog: true },
            },
        });
        expect(showWrapper.text()).toContain('data.customer_viewed');
        expect(showWrapper.text()).toContain('Ringkasan Pesanan');
        expect(showWrapper.text()).toContain('Kunci Akun');
    });
});
