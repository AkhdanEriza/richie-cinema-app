import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import BookingsIndexPage from './bookings/index.vue';
import BookingsShowPage from './bookings/show.vue';

const getMock = vi.fn();

vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<div />' },
    Link: {
        props: ['href'],
        template:
            '<a :href="typeof href === \'string\' ? href : href?.url"><slot /></a>',
    },
    router: {
        get: (...args: unknown[]) => getMock(...args),
    },
}));

vi.mock('@/routes/admin/bookings', () => ({
    index: (options?: { query?: Record<string, string | number> }) => {
        const qs = options?.query
            ? '?' +
              new URLSearchParams(
                  Object.entries(options.query).map(([k, v]) => [k, String(v)]),
              ).toString()
            : '';

        return { url: `/admin/bookings${qs}`, method: 'get' };
    },
    show: (ulid: string) => ({
        url: `/admin/bookings/${ulid}`,
        method: 'get',
    }),
}));

vi.mock('@/routes/admin/customers', () => ({
    show: (ulid: string) => ({
        url: `/admin/customers/${ulid}`,
        method: 'get',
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

const baseListItem = {
    ulid: '01jbooking0000000000000001',
    code: 'ABCD2345',
    status: 'paid' as const,
    seat_count: 2,
    unit_price: 50000,
    total_amount: 100000,
    created_at: '2026-12-20T05:00:00+00:00',
    expires_at: '2026-12-20T05:10:00+00:00',
    paid_at: '2026-12-20T05:05:00+00:00',
    cancelled_at: null,
    expired_at: null,
    seats: ['A1', 'A2'],
    cinema: {
        slug: 'aeon-deltamas-xxi',
        name: 'AEON Mall Deltamas XXI',
        city: 'Cikarang',
    },
    showtime: {
        ulid: '01jshowtime000000000000001',
        starts_at: '2026-12-20T12:00:00+00:00',
        ends_at: '2026-12-20T14:00:00+00:00',
        is_deleted: false,
        film: {
            slug: 'senja-cikarang',
            title: 'Senja Cikarang',
            age_rating: '13+',
            duration_minutes: 120,
            is_deleted: false,
        },
        studio: {
            ulid: '01jstudio00000000000000001',
            name: 'Studio 1',
            type: 'regular' as const,
        },
    },
};

describe('Admin bookings pages', () => {
    beforeEach(() => {
        getMock.mockReset();
    });

    it('renders masked customer names and hides cinema filter for cinema admin', () => {
        const wrapper = mount(BookingsIndexPage, {
            props: {
                bookings: {
                    data: [
                        {
                            ...baseListItem,
                            customer: {
                                ulid: null,
                                name: 'A*** S***',
                                email: null,
                            },
                        },
                    ],
                    meta: { page: 1, per_page: 20, total: 1, last_page: 1 },
                },
                filters: {
                    q: null,
                    status: null,
                    showtime: null,
                    cinema: null,
                    from: null,
                    to: null,
                    sort: 'created_at',
                    direction: 'desc',
                    per_page: 20,
                },
                statuses: ['pending_payment', 'paid', 'expired', 'cancelled'],
                cinemas: [],
                showtimes: [],
                admin: cinemaAdminContext,
            },
        });

        expect(wrapper.text()).toContain('ABCD 2345');
        expect(wrapper.text()).toContain('A*** S***');
        expect(wrapper.text()).toContain('Rp 100.000');
        expect(wrapper.text()).not.toContain('ahmad@example.com');
        expect(wrapper.text()).not.toContain('—');
        expect(wrapper.find('#booking-cinema').exists()).toBe(false);
    });

    it('dispatches search, filter, and allowed sort queries for super admin', async () => {
        const wrapper = mount(BookingsIndexPage, {
            props: {
                bookings: {
                    data: [
                        {
                            ...baseListItem,
                            customer: {
                                ulid: '01jcustomer000000000000001',
                                name: 'Ahmad Santoso',
                                email: 'ahmad@example.com',
                            },
                        },
                    ],
                    meta: { page: 1, per_page: 20, total: 1, last_page: 1 },
                },
                filters: {
                    q: null,
                    status: null,
                    showtime: null,
                    cinema: null,
                    from: null,
                    to: null,
                    sort: 'created_at',
                    direction: 'desc',
                    per_page: 20,
                },
                statuses: ['pending_payment', 'paid', 'expired', 'cancelled'],
                cinemas: [
                    {
                        slug: 'aeon-deltamas-xxi',
                        name: 'AEON Mall Deltamas XXI',
                    },
                ],
                showtimes: [],
                admin: superAdminContext,
            },
        });

        expect(wrapper.text()).toContain('Ahmad Santoso');
        expect(wrapper.text()).toContain('ahmad@example.com');
        expect(wrapper.find('#booking-cinema').exists()).toBe(true);

        await wrapper.find('#booking-search').setValue('ABCD 2345');
        await wrapper.find('form[role="search"]').trigger('submit');

        expect(getMock).toHaveBeenCalledWith(
            {
                url: '/admin/bookings?q=ABCD+2345',
                method: 'get',
            },
            undefined,
            expect.objectContaining({
                preserveState: true,
                preserveScroll: true,
            }),
        );

        const sortButtons = wrapper.findAll('thead button');
        const totalSortButton = sortButtons.find((btn) =>
            btn.text().includes('Total'),
        );
        expect(totalSortButton).toBeDefined();
        await totalSortButton!.trigger('click');

        expect(getMock).toHaveBeenLastCalledWith(
            {
                url: '/admin/bookings?q=ABCD+2345&sort=total_amount&direction=asc',
                method: 'get',
            },
            undefined,
            expect.anything(),
        );
    });

    it('renders booking detail with timeline, payment attempts, and ticket summary without QR', () => {
        const detail = {
            ...baseListItem,
            customer: {
                ulid: '01jcustomer000000000000001',
                name: 'Dewi Lestari',
                email: 'dewi@example.com',
            },
            timeline: [
                {
                    key: 'created',
                    label: 'Pesanan dibuat dan kursi dikunci',
                    occurred_at: '2026-12-20T05:00:00+00:00',
                    tone: 'info' as const,
                },
                {
                    key: 'paid',
                    label: 'Pembayaran lunas',
                    occurred_at: '2026-12-20T05:05:00+00:00',
                    tone: 'success' as const,
                },
            ],
            payment_attempts: [
                {
                    ulid: '01jpayment0000000000000001',
                    status: 'succeeded' as const,
                    method: 'qris' as const,
                    amount: 100000,
                    created_at: '2026-12-20T05:01:00+00:00',
                    completed_at: '2026-12-20T05:05:00+00:00',
                    expires_at: '2026-12-20T05:09:00+00:00',
                },
            ],
            tickets_summary: {
                total: 2,
                valid: 1,
                used: 1,
            },
            tickets: [
                {
                    ulid: '01jticket00000000000000001',
                    seat_label: 'A1',
                    status: 'used' as const,
                    used_at: '2026-12-20T11:40:00+00:00',
                },
                {
                    ulid: '01jticket00000000000000002',
                    seat_label: 'A2',
                    status: 'valid' as const,
                    used_at: null,
                },
            ],
        };

        const superWrapper = mount(BookingsShowPage, {
            props: {
                booking: detail,
                can_view_customer: true,
                admin: superAdminContext,
            },
        });

        expect(superWrapper.text()).toContain('data.customer_viewed');
        expect(superWrapper.text()).toContain('Dewi Lestari');
        expect(superWrapper.text()).toContain('dewi@example.com');
        expect(
            superWrapper
                .find('a[href="/admin/customers/01jcustomer000000000000001"]')
                .exists(),
        ).toBe(true);
        expect(superWrapper.text()).toContain(
            'Pesanan dibuat dan kursi dikunci',
        );
        expect(superWrapper.text()).toContain('Pembayaran lunas');
        expect(superWrapper.text()).toContain('QRIS');
        expect(superWrapper.text()).toContain('Berhasil');
        expect(superWrapper.text()).toContain(
            'Total 2, berlaku 1, sudah dipakai 1',
        );
        expect(superWrapper.find('img').exists()).toBe(false);
        expect(superWrapper.html()).not.toContain('qr.svg');
        expect(superWrapper.text()).not.toContain('—');

        const cinemaWrapper = mount(BookingsShowPage, {
            props: {
                booking: {
                    ...detail,
                    customer: {
                        ulid: null,
                        name: 'D*** L***',
                        email: null,
                    },
                },
                can_view_customer: false,
                admin: cinemaAdminContext,
            },
        });

        expect(cinemaWrapper.text()).toContain('D*** L***');
        expect(cinemaWrapper.text()).not.toContain('dewi@example.com');
        expect(cinemaWrapper.text()).not.toContain('data.customer_viewed');
        expect(
            cinemaWrapper.find('a[href^="/admin/customers/"]').exists(),
        ).toBe(false);
    });
});
