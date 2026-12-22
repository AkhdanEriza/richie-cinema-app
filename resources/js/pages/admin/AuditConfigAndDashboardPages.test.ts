import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vite-plus/test';
import AuditLogIndexPage from './audit-logs/index.vue';
import ConfigShowPage from './config/show.vue';
import DashboardPage from './dashboard.vue';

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

vi.mock('@/routes/admin/audit-logs', () => ({
    index: (options?: { query?: Record<string, string> }) => {
        const qs = options?.query
            ? '?' + new URLSearchParams(options.query).toString()
            : '';

        return { url: `/admin/audit-logs${qs}`, method: 'get' };
    },
}));

vi.mock('@/routes/admin/showtimes', () => ({
    index: () => ({ url: '/admin/showtimes', method: 'get' }),
    create: () => ({ url: '/admin/showtimes/create', method: 'get' }),
    edit: (ulid: string) => ({
        url: `/admin/showtimes/${ulid}/edit`,
        method: 'get',
    }),
}));

vi.mock('@/routes/admin/bookings', () => ({
    index: (options?: { query?: Record<string, string> }) => {
        const qs = options?.query
            ? '?' + new URLSearchParams(options.query).toString()
            : '';

        return { url: `/admin/bookings${qs}`, method: 'get' };
    },
}));

vi.mock('@/routes/admin/reports', () => ({
    sales: (options?: { query?: Record<string, string> }) => {
        const qs = options?.query
            ? '?' + new URLSearchParams(options.query).toString()
            : '';

        return { url: `/admin/reports/sales${qs}`, method: 'get' };
    },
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

describe('Admin dashboard, audit log, and config pages', () => {
    it('renders 24h showtime occupancy, today sales, and shows alert links only for super admin', () => {
        const baseProps = {
            upcoming_showtimes: [
                {
                    ulid: '01jshowtime000000000000001',
                    starts_at: '2026-12-20T10:00:00+00:00',
                    ends_at: '2026-12-20T12:00:00+00:00',
                    price_per_seat: 50000,
                    film_title: 'Fajar Cikarang',
                    studio_name: 'Studio 1',
                    studio_type: 'regular' as const,
                    cinema_name: 'AEON Mall Deltamas XXI',
                    occupied_seats: 30,
                    total_seats: 40,
                    occupancy_percent: 75,
                    occupancy_status: 'almost_full' as const,
                },
            ],
            pending_bookings_count: 4,
            today_sales: {
                date_wib: '2026-12-20',
                revenue: 1500000,
                tickets_sold: 30,
                paid_bookings: 12,
            },
        };

        const superWrapper = mount(DashboardPage, {
            props: {
                ...baseProps,
                alerts: {
                    late_success_anomalies_7d: 2,
                    failed_logins_24h: 15,
                },
                admin: superAdminContext,
            },
        });

        expect(superWrapper.text()).toContain('Fajar Cikarang');
        expect(superWrapper.text()).toContain('75%');
        expect(superWrapper.text()).toContain('Hampir penuh');
        expect(superWrapper.text()).toContain('Rp 1.500.000');
        expect(superWrapper.text()).toContain(
            'Peringatan Keamanan & Pembayaran',
        );
        expect(superWrapper.text()).toContain('Anomali bayar telat (7 hari)');
        expect(superWrapper.text()).toContain('15');
        expect(
            superWrapper
                .find('a[href="/admin/bookings?status=pending_payment"]')
                .exists(),
        ).toBe(true);
        expect(
            superWrapper
                .find(
                    'a[href="/admin/bookings?showtime=01jshowtime000000000000001"]',
                )
                .exists(),
        ).toBe(true);
        expect(
            superWrapper
                .find(
                    'a[href="/admin/reports/sales?from=2026-12-20&to=2026-12-20"]',
                )
                .exists(),
        ).toBe(true);

        const cinemaWrapper = mount(DashboardPage, {
            props: {
                ...baseProps,
                alerts: null,
                admin: cinemaAdminContext,
            },
        });

        expect(cinemaWrapper.text()).not.toContain(
            'Peringatan Keamanan & Pembayaran',
        );
    });

    it('hides category/cinema filters for cinema admin and renders metadata safely as text', () => {
        const wrapper = mount(AuditLogIndexPage, {
            props: {
                audit_logs: {
                    data: [
                        {
                            occurred_at: '2026-12-20T07:00:00+00:00',
                            category: 'data',
                            event: 'data.showtime_created',
                            actor: {
                                ulid: '01jactor000000000000000001',
                                name: 'Admin A',
                                role: 'cinema_admin',
                            },
                            actor_role: 'cinema_admin',
                            cinema: {
                                slug: 'aeon-deltamas',
                                name: 'AEON Mall Deltamas XXI',
                            },
                            subject_type: 'Showtime',
                            ip_address: null,
                            request_id: 'req-123',
                            metadata_text:
                                '{"note":"<img src=x onerror=alert(1)>"}',
                        },
                    ],
                    meta: { page: 1, per_page: 20, total: 1, last_page: 1 },
                },
                filters: {
                    category: 'data',
                    event: null,
                    actor: null,
                    cinema: null,
                    from: null,
                    to: null,
                    sort: 'occurred_at',
                    direction: 'desc',
                    per_page: 20,
                },
                categories: ['data'],
                cinemas: [],
                admin: cinemaAdminContext,
            },
        });

        expect(wrapper.find('#audit-category').exists()).toBe(false);
        expect(wrapper.find('#audit-cinema').exists()).toBe(false);
        expect(wrapper.find('img').exists()).toBe(false);
        expect(wrapper.text()).toContain('<img src=x onerror=alert(1)>');
    });

    it('renders read-only configuration groups and flags without form controls', () => {
        const wrapper = mount(ConfigShowPage, {
            props: {
                groups: [
                    {
                        id: 'payment_and_webhook',
                        title: 'Pembayaran & Callback',
                        description: 'Pengaturan simulasi.',
                        items: [
                            {
                                key: 'PAYMENT_SIMULATION',
                                label: 'Mode simulasi pembayaran',
                                value: true,
                                unit: null,
                                type: 'boolean',
                            },
                            {
                                key: 'richie_cinema.price_min',
                                label: 'Batas minimum harga tiket',
                                value: 1000,
                                unit: 'rupiah',
                                type: 'currency',
                            },
                        ],
                    },
                ],
                admin: superAdminContext,
            },
        });

        expect(wrapper.text()).toContain('PAYMENT_SIMULATION');
        expect(wrapper.text()).toContain('Aktif');
        expect(wrapper.text()).toContain('Rp 1.000');
        expect(wrapper.find('form').exists()).toBe(false);
        expect(wrapper.find('input').exists()).toBe(false);
    });
});
