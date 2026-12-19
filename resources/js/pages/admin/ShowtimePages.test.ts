import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vite-plus/test';
import { reactive } from 'vue';
import ShowtimeFormPage from './showtimes/form.vue';
import ShowtimeIndexPage from './showtimes/index.vue';

const submitMock = vi.fn();
const visitMock = vi.fn();
const getMock = vi.fn();
const reloadMock = vi.fn();
const deleteMock = vi.fn();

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
        reload: (...args: unknown[]) => reloadMock(...args),
        delete: (...args: unknown[]) => deleteMock(...args),
    },
    useForm: (initial: Record<string, unknown>) => {
        const form = reactive({
            ...initial,
            errors: {},
            processing: false,
            isDirty: false,
            transform: (cb: (data: Record<string, unknown>) => unknown) => {
                cb(form);

                return form;
            },
            submit: submitMock,
        });

        return form;
    },
}));

vi.mock('@/routes/admin/showtimes', () => ({
    index: () => ({ url: '/admin/showtimes', method: 'get' }),
    create: () => ({ url: '/admin/showtimes/create', method: 'get' }),
    store: () => ({ url: '/admin/showtimes', method: 'post' }),
    edit: (ulid: string) => ({
        url: `/admin/showtimes/${ulid}/edit`,
        method: 'get',
    }),
    update: (ulid: string) => ({
        url: `/admin/showtimes/${ulid}`,
        method: 'put',
    }),
    destroy: (ulid: string) => ({
        url: `/admin/showtimes/${ulid}`,
        method: 'delete',
    }),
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

const baseOptions = {
    films: [
        {
            slug: 'senja-di-cikarang',
            title: 'Senja di Cikarang',
            duration_minutes: 120,
            release_date: '2026-12-01',
            is_deleted: false,
        },
    ],
    studios: [
        {
            ulid: '01jteststudio0000000000001',
            name: 'Studio 1',
            type: 'regular' as const,
            cinema: {
                slug: 'aeon-deltamas',
                name: 'AEON Mall Deltamas XXI',
            },
        },
    ],
    pricing_rules: [
        {
            cinema_slug: 'aeon-deltamas',
            studio_type: 'regular' as const,
            day_type: 'weekday' as const,
            price: 45000,
        },
        {
            cinema_slug: 'aeon-deltamas',
            studio_type: 'regular' as const,
            day_type: 'weekend' as const,
            price: 60000,
        },
    ],
    studio_day_showtimes: [
        {
            ulid: '01jtestshowtime00000000009',
            film_title: 'Film Sebelumnya',
            starts_at: '2026-12-15T07:00:00+00:00', // 14:00 WIB
            ends_at: '2026-12-15T09:00:00+00:00', // 16:00 WIB
        },
    ],
    cleaning_gap_minutes: 15,
    max_days_ahead: 90,
    price_min: 1000,
    price_max: 1000000,
};

describe('Admin showtime pages', () => {
    it('computes live end time, weekday/weekend default price hint, and 15-minute overlap warning on ShowtimeFormPage', async () => {
        reloadMock.mockReset();
        reloadMock.mockImplementation(
            (opts: { onSuccess?: () => void; onFinish?: () => void }) => {
                opts.onSuccess?.();
                opts.onFinish?.();
            },
        );

        const wrapper = mount(ShowtimeFormPage, {
            props: {
                showtime: null,
                options: baseOptions,
                admin: superAdminContext,
            },
        });

        // Weekday overlapping within 15-min gap (Tuesday 2026-12-15 16:10 WIB)
        await wrapper.find('#showtime-starts-at').setValue('2026-12-15T16:10');
        expect(wrapper.text()).toContain('18.10 WIB');
        expect(wrapper.text()).toContain('18.25 WIB');
        expect(wrapper.text()).toContain('Rp 45.000');
        expect(wrapper.text()).toContain('hari kerja');
        expect(wrapper.text()).toContain('Bentrok dengan "Film Sebelumnya"');
        expect(reloadMock).toHaveBeenCalledTimes(1);

        // Weekend non-overlapping (Saturday 2026-12-19 19:00 WIB)
        await wrapper.find('#showtime-starts-at').setValue('2026-12-19T19:00');
        expect(wrapper.text()).toContain('Rp 60.000');
        expect(wrapper.text()).toContain('akhir pekan');
        expect(wrapper.text()).toContain(
            'Tidak bentrok dengan jadwal lain di studio ini.',
        );

        // Failed preview hides overlap verdict and allows retry
        reloadMock.mockImplementationOnce(
            (opts: { onError?: () => void; onFinish?: () => void }) => {
                opts.onError?.();
                opts.onFinish?.();
            },
        );
        await wrapper.find('#showtime-starts-at').setValue('2026-12-20T14:00');
        expect(wrapper.text()).toContain(
            'Gagal memeriksa jadwal lain di studio ini.',
        );
        expect(wrapper.text()).not.toContain(
            'Tidak bentrok dengan jadwal lain di studio ini.',
        );

        const retryBtn = wrapper
            .findAll('button')
            .find((btn) => btn.text().trim() === 'Coba Lagi');
        await retryBtn?.trigger('click');
        expect(wrapper.text()).toContain(
            'Tidak bentrok dengan jadwal lain di studio ini.',
        );
    });

    it('locks film, studio, and starts_at when active bookings exist while keeping price editable and handling 409', async () => {
        submitMock.mockReset();

        const wrapper = mount(ShowtimeFormPage, {
            props: {
                showtime: {
                    ulid: '01jtestshowtime00000000001',
                    starts_at: '2026-12-15T07:00:00+00:00',
                    ends_at: '2026-12-15T09:00:00+00:00',
                    starts_at_wib: '2026-12-15T14:00',
                    price_per_seat: 45000,
                    updated_at: '2026-12-14T00:00:00+00:00',
                    cinema: {
                        slug: 'aeon-deltamas',
                        name: 'AEON Mall Deltamas XXI',
                    },
                    studio: {
                        ulid: '01jteststudio0000000000001',
                        name: 'Studio 1',
                        type: 'regular',
                    },
                    film: {
                        slug: 'senja-di-cikarang',
                        title: 'Senja di Cikarang',
                        duration_minutes: 120,
                        age_rating: '13+',
                        is_deleted: false,
                    },
                    active_bookings_count: 2,
                },
                options: baseOptions,
                admin: superAdminContext,
            },
        });

        expect(
            wrapper.find('#showtime-film').attributes('disabled'),
        ).toBeDefined();
        expect(
            wrapper.find('#showtime-studio').attributes('disabled'),
        ).toBeDefined();
        expect(
            wrapper.find('#showtime-starts-at').attributes('disabled'),
        ).toBeDefined();
        expect(
            wrapper.find('#showtime-price').attributes('disabled'),
        ).toBeUndefined();

        await wrapper.find('#showtime-price').setValue('55000');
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

    it('renders showtime rows in WIB and Rupiah, hides cinema filter for cinema admin, and triggers delete', async () => {
        deleteMock.mockReset();

        const wrapper = mount(ShowtimeIndexPage, {
            props: {
                showtimes: {
                    data: [
                        {
                            ulid: '01jtestshowtime00000000002',
                            starts_at: '2026-12-15T07:00:00+00:00',
                            ends_at: '2026-12-15T09:00:00+00:00',
                            starts_at_wib: '2026-12-15T14:00',
                            price_per_seat: 45000,
                            updated_at: '2026-12-14T00:00:00+00:00',
                            cinema: {
                                slug: 'aeon-deltamas',
                                name: 'AEON Mall Deltamas XXI',
                            },
                            studio: {
                                ulid: '01jteststudio0000000000001',
                                name: 'Studio 1',
                                type: 'regular',
                            },
                            film: {
                                slug: 'senja-di-cikarang',
                                title: 'Senja di Cikarang',
                                duration_minutes: 120,
                                age_rating: '13+',
                                is_deleted: false,
                            },
                            active_bookings_count: 1,
                        },
                    ],
                    meta: {
                        page: 1,
                        per_page: 20,
                        total: 1,
                        last_page: 1,
                    },
                },
                filters: {
                    q: null,
                    cinema: null,
                    studio: null,
                    film: null,
                    date: null,
                    period: 'all',
                    sort: 'starts_at',
                    direction: 'asc',
                    per_page: 20,
                },
                cinemas: [],
                studios: [
                    {
                        ulid: '01jteststudio0000000000001',
                        name: 'Studio 1',
                        type: 'regular',
                        cinema_slug: 'aeon-deltamas',
                        cinema_name: 'AEON Mall Deltamas XXI',
                    },
                ],
                films: [
                    { slug: 'senja-di-cikarang', title: 'Senja di Cikarang' },
                ],
                admin: cinemaAdminContext,
            },
            global: {
                stubs: {
                    ConfirmDialog: {
                        props: ['open', 'title'],
                        emits: ['confirm', 'update:open'],
                        template:
                            '<div v-if="open" data-testid="confirm-dialog"><button type="button" data-testid="confirm-btn" @click="$emit(\'confirm\')">{{ title }}</button></div>',
                    },
                },
            },
        });

        expect(wrapper.find('#admin-showtime-cinema').exists()).toBe(false);
        expect(wrapper.text()).toContain('Senja di Cikarang');
        expect(wrapper.text()).toContain('14.00 WIB');
        expect(wrapper.text()).toContain('Rp 45.000');
        expect(wrapper.text()).toContain('1 aktif');

        const deleteBtn = wrapper
            .findAll('button')
            .find((btn) => btn.text().trim() === 'Hapus');
        expect(deleteBtn).toBeDefined();
        await deleteBtn?.trigger('click');

        await wrapper.find('[data-testid="confirm-btn"]').trigger('click');
        expect(deleteMock).toHaveBeenCalledTimes(1);
    });
});
