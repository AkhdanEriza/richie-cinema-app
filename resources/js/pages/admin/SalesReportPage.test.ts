import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import SalesReportPage from './reports/sales.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: {
        name: 'Head',
        props: ['title'],
        template: '<div data-testid="head" :data-title="title" />',
    },
    router: {
        get: vi.fn(),
    },
    usePage: () => ({
        props: {
            errors: {},
            server_now: '2026-12-03T05:00:00Z',
        },
    }),
}));

const baseAdmin = {
    role_label: 'Super Admin',
    cinema_name: null,
    can_manage_films: true,
    can_manage_cinemas: true,
};

const baseOptions = {
    cinemas: [
        { slug: 'aeon-cikarang', name: 'AEON Mall Deltamas XXI' },
        { slug: 'cgv-jababeka', name: 'CGV Living Plaza Jababeka' },
    ],
    films: [
        { slug: 'laskar-fajar', title: 'Laskar Fajar', is_deleted: false },
        { slug: 'film-lama', title: 'Film Lama', is_deleted: true },
    ],
    studio_types: [
        { value: 'regular' as const, label: 'Reguler' },
        { value: 'premier' as const, label: 'Premier' },
        { value: 'large_screen' as const, label: 'Layar Lebar' },
    ],
};

describe('SalesReportPage', () => {
    it('renders KPI cards, export link, cinema filter, and Per Bioskop tab for super admin', () => {
        const wrapper = mount(SalesReportPage, {
            props: {
                view: 'summary',
                filters: {
                    from: '2026-12-01',
                    to: '2026-12-03',
                    cinema: null,
                    film: null,
                    studio_type: null,
                    sort: 'day',
                    direction: 'asc',
                    per_page: 20,
                },
                options: baseOptions,
                summary: {
                    revenue: 250000,
                    tickets_sold: 5,
                    paid_orders: 2,
                    average_order_value: 125000,
                    total_sold_showtimes: 5,
                    total_capacity: 10,
                    occupancy_percent: 50,
                    payment_conversion_percent: 66.7,
                    conversion_paid_count: 2,
                    conversion_finalized_count: 3,
                    attendance_rate_percent: 60,
                    used_tickets: 3,
                    issued_tickets: 5,
                },
                daily_series: [
                    {
                        day: '2026-12-01',
                        revenue: 100000,
                        tickets: 2,
                        orders: 1,
                    },
                    {
                        day: '2026-12-02',
                        revenue: 150000,
                        tickets: 3,
                        orders: 1,
                    },
                    { day: '2026-12-03', revenue: 0, tickets: 0, orders: 0 },
                ],
                films_report: [],
                top_films: [],
                cinemas_report: [],
                showtimes_report: null,
                can_view_cinemas: true,
                max_days: 366,
                admin: baseAdmin,
            },
        });

        expect(wrapper.text()).toContain('Laporan Penjualan');
        expect(wrapper.text()).toContain('Rp 250.000');
        expect(wrapper.text()).toContain('50%');
        expect(wrapper.text()).toContain('Per Bioskop');
        expect(wrapper.find('#report-cinema').exists()).toBe(true);
        expect(wrapper.find('a[download]').attributes('href')).toContain(
            '/admin/reports/sales/export',
        );
        expect(wrapper.text()).toContain('Film Lama (Dihapus)');
    });

    it('hides cinema filter and Per Bioskop tab for cinema admin and shows empty state when no sales or schedule exist', () => {
        const wrapper = mount(SalesReportPage, {
            props: {
                view: 'summary',
                filters: {
                    from: '2026-12-01',
                    to: '2026-12-03',
                    cinema: null,
                    film: null,
                    studio_type: null,
                    sort: 'day',
                    direction: 'asc',
                    per_page: 20,
                },
                options: { ...baseOptions, cinemas: [] },
                summary: {
                    revenue: 0,
                    tickets_sold: 0,
                    paid_orders: 0,
                    average_order_value: 0,
                    total_sold_showtimes: 0,
                    total_capacity: 0,
                    occupancy_percent: 0,
                    payment_conversion_percent: null,
                    conversion_paid_count: 0,
                    conversion_finalized_count: 0,
                    attendance_rate_percent: null,
                    used_tickets: 0,
                    issued_tickets: 0,
                },
                daily_series: [],
                films_report: [],
                top_films: [],
                cinemas_report: [],
                showtimes_report: null,
                can_view_cinemas: false,
                max_days: 366,
                admin: {
                    role_label: 'Admin Bioskop',
                    cinema_name: 'AEON Mall Deltamas XXI',
                    can_manage_films: false,
                    can_manage_cinemas: false,
                },
            },
        });

        expect(wrapper.find('#report-cinema').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('Per Bioskop');
        expect(wrapper.text()).toContain(
            'Belum ada jadwal atau penjualan pada periode ini',
        );
    });
});
