import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vite-plus/test';
import { reactive } from 'vue';
import PricingRulesIndexPage from './pricing-rules/index.vue';
import StudioFormPage from './studios/form.vue';
import StudioLayoutPage from './studios/layout.vue';

const submitMock = vi.fn();
const visitMock = vi.fn();
const getMock = vi.fn();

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
    },
    useForm: (initial: Record<string, unknown>) => {
        const form = reactive({
            ...initial,
            errors: {},
            processing: false,
            isDirty: false,
            defaults: vi.fn(),
            transform: () => form,
            submit: submitMock,
        });

        return form;
    },
}));

vi.mock('@/routes/admin/studios', () => ({
    index: () => ({ url: '/admin/studios', method: 'get' }),
    create: () => ({ url: '/admin/studios/create', method: 'get' }),
    store: () => ({ url: '/admin/studios', method: 'post' }),
    edit: (ulid: string) => ({
        url: `/admin/studios/${ulid}/edit`,
        method: 'get',
    }),
    update: (ulid: string) => ({
        url: `/admin/studios/${ulid}`,
        method: 'put',
    }),
    destroy: (ulid: string) => ({
        url: `/admin/studios/${ulid}`,
        method: 'delete',
    }),
}));

vi.mock('@/routes/admin/studios/layout', () => ({
    edit: (ulid: string) => ({
        url: `/admin/studios/${ulid}/layout`,
        method: 'get',
    }),
    update: (ulid: string) => ({
        url: `/admin/studios/${ulid}/layout`,
        method: 'put',
    }),
}));

vi.mock('@/routes/admin/pricing-rules', () => ({
    index: () => ({ url: '/admin/pricing-rules', method: 'get' }),
    update: () => ({ url: '/admin/pricing-rules', method: 'put' }),
}));

const superAdminContext = {
    role_label: 'Super Admin',
    cinema_name: null,
    can_manage_films: true,
    can_manage_cinemas: true,
};

const cinemaAdminContext = {
    role_label: 'Admin Bioskop',
    cinema_name: 'AEON Mall Deltamas XXI',
    can_manage_films: false,
    can_manage_cinemas: false,
};

describe('Admin studio, layout, and pricing pages', () => {
    it('hides cinema selector for cinema admin and locks studio type when showtimes exist', async () => {
        submitMock.mockReset();

        const createAsCinemaAdmin = mount(StudioFormPage, {
            props: {
                studio: null,
                cinemas: [
                    { slug: 'aeon-deltamas', name: 'AEON Mall Deltamas XXI' },
                ],
                studio_types: ['regular', 'premier', 'large_screen'],
                admin: cinemaAdminContext,
            },
        });
        expect(createAsCinemaAdmin.find('#studio-cinema').exists()).toBe(false);

        const editWithShowtimes = mount(StudioFormPage, {
            props: {
                studio: {
                    ulid: '01jteststudio0000000000001',
                    name: 'Studio 1',
                    type: 'regular',
                    grid_rows: 8,
                    grid_cols: 12,
                    updated_at: '2026-12-20T00:00:00+00:00',
                    cinema: {
                        slug: 'aeon-deltamas',
                        name: 'AEON Mall Deltamas XXI',
                    },
                    showtimes_count: 3,
                },
                cinemas: [],
                studio_types: ['regular', 'premier', 'large_screen'],
                admin: superAdminContext,
            },
        });

        expect(
            editWithShowtimes.find('#studio-type').attributes('disabled'),
        ).toBeDefined();

        await editWithShowtimes.find('form').trigger('submit');
        const options = submitMock.mock.calls[0][1] as {
            onHttpException: (res: { status: number }) => boolean;
        };
        expect(options.onHttpException({ status: 409 })).toBe(false);
        await editWithShowtimes.vm.$nextTick();
        expect(editWithShowtimes.text()).toContain(
            'Data telah diubah pengguna lain, muat ulang halaman.',
        );
    });

    it('shows upcoming showtime lock banner and handles 409 on StudioLayoutPage', async () => {
        submitMock.mockReset();

        const wrapper = mount(StudioLayoutPage, {
            props: {
                studio: {
                    ulid: '01jteststudio0000000000002',
                    name: 'Studio 2',
                    type: 'regular',
                    grid_rows: 2,
                    grid_cols: 2,
                    updated_at: '2026-12-20T00:00:00+00:00',
                    cinema: {
                        slug: 'aeon-deltamas',
                        name: 'AEON Mall Deltamas XXI',
                    },
                    upcoming_showtimes_count: 2,
                    has_upcoming_showtimes: true,
                },
                seats: [
                    {
                        row_label: 'A',
                        number: 1,
                        grid_row: 1,
                        grid_col: 1,
                        is_enabled: true,
                        has_active_claim: false,
                        has_booking_history: false,
                    },
                ],
                admin: superAdminContext,
            },
        });

        expect(wrapper.text()).toContain(
            'Penambahan, penghapusan, atau pemindahan kursi dinonaktifkan',
        );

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

    it('shows cinema selector only for super admin and asks confirmation when applying to upcoming showtimes', async () => {
        submitMock.mockReset();

        const rules = [
            {
                studio_type: 'regular' as const,
                day_type: 'weekday' as const,
                price: 45000,
            },
            {
                studio_type: 'regular' as const,
                day_type: 'weekend' as const,
                price: 60000,
            },
            {
                studio_type: 'premier' as const,
                day_type: 'weekday' as const,
                price: 90000,
            },
            {
                studio_type: 'premier' as const,
                day_type: 'weekend' as const,
                price: 110000,
            },
            {
                studio_type: 'large_screen' as const,
                day_type: 'weekday' as const,
                price: 65000,
            },
            {
                studio_type: 'large_screen' as const,
                day_type: 'weekend' as const,
                price: 80000,
            },
        ];

        const cinemaAdminView = mount(PricingRulesIndexPage, {
            props: {
                cinemas: [],
                selected_cinema: {
                    slug: 'aeon-deltamas',
                    name: 'AEON Mall Deltamas XXI',
                },
                rules,
                updated_at: '2026-12-20T00:00:00+00:00',
                upcoming_unbooked_showtimes_count: 4,
                price_min: 1000,
                price_max: 1000000,
                admin: cinemaAdminContext,
            },
        });
        expect(cinemaAdminView.find('#pricing-cinema-select').exists()).toBe(
            false,
        );

        const superAdminView = mount(PricingRulesIndexPage, {
            props: {
                cinemas: [
                    { slug: 'aeon-deltamas', name: 'AEON Mall Deltamas XXI' },
                    { slug: 'cgv-jababeka', name: 'CGV Living Plaza Jababeka' },
                ],
                selected_cinema: {
                    slug: 'aeon-deltamas',
                    name: 'AEON Mall Deltamas XXI',
                },
                rules,
                updated_at: '2026-12-20T00:00:00+00:00',
                upcoming_unbooked_showtimes_count: 4,
                price_min: 1000,
                price_max: 1000000,
                admin: superAdminContext,
            },
        });
        expect(superAdminView.find('#pricing-cinema-select').exists()).toBe(
            true,
        );

        await superAdminView.find('#apply-upcoming-showtimes').setValue(true);
        await superAdminView.find('form').trigger('submit');
        await superAdminView.vm.$nextTick();

        // Confirmation dialog blocks immediate submit
        expect(submitMock).not.toHaveBeenCalled();
        expect(document.body.textContent).toContain(
            'Terapkan Harga ke Jadwal Mendatang?',
        );
    });
});
