import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { CustomerBooking } from '@/types/booking';
import BookingIndexPage from './index.vue';

const { routerGetMock } = vi.hoisted(() => ({
    routerGetMock: vi.fn(),
}));

vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<div />' },
    Link: {
        props: ['href'],
        template:
            '<a :href="typeof href === \'string\' ? href : href?.url"><slot /></a>',
    },
    router: {
        get: routerGetMock,
    },
    usePage: () => ({
        props: {
            flash: {
                success: null,
                error: null,
                info: null,
                conflicts: [],
            },
        },
    }),
}));

vi.mock('@/routes/bookings', () => ({
    index: (options?: { query?: Record<string, string | number> }) => {
        const params = new URLSearchParams();
        if (options?.query) {
            for (const [key, value] of Object.entries(options.query)) {
                params.set(key, String(value));
            }
        }
        const qs = params.toString();

        return { url: qs ? `/bookings?${qs}` : '/bookings', method: 'get' };
    },
    show: (ulid: string) => ({ url: `/bookings/${ulid}`, method: 'get' }),
}));

vi.mock('@/routes/films', () => ({
    index: () => ({ url: '/films', method: 'get' }),
}));

function makeBooking(
    overrides: Partial<CustomerBooking> = {},
): CustomerBooking {
    return {
        ulid: '01JFBOOKING00000000000001',
        code: 'ABCD2345',
        status: 'paid',
        seat_count: 2,
        unit_price: 45000,
        total_amount: 90000,
        expires_at: '2026-12-22T06:10:00Z',
        paid_at: '2026-12-22T06:05:00Z',
        cancelled_at: null,
        expired_at: null,
        seats: ['A1', 'A2'],
        showtime: {
            ulid: '01JFSHOWTIME0000000000001',
            starts_at: '2026-12-22T12:00:00Z',
            ends_at: '2026-12-22T14:00:00Z',
            is_bookable: true,
            film: {
                slug: 'senja-di-cikarang',
                title: 'Senja di Cikarang',
                age_rating: '13+',
                duration_minutes: 120,
                poster_url: null,
            },
            cinema: {
                slug: 'aeon-deltamas-xxi',
                name: 'AEON Mall Deltamas XXI',
                city: 'Cikarang',
            },
            studio: {
                name: 'Studio 1',
                type: 'regular',
            },
        },
        ...overrides,
    };
}

describe('customer/bookings/index', () => {
    beforeEach(() => {
        routerGetMock.mockReset();
    });

    it('renders booking cards for all four statuses with formatted code, seats, total, and action links', () => {
        const bookings: CustomerBooking[] = [
            makeBooking({
                ulid: '01JFPENDING00000000000001',
                code: 'PEND2345',
                status: 'pending_payment',
                expires_at: '2026-12-22T06:10:00Z',
            }),
            makeBooking({
                ulid: '01JFPAID00000000000000002',
                code: 'PAID2345',
                status: 'paid',
            }),
            makeBooking({
                ulid: '01JFEXPIRED00000000000003',
                code: 'EXPR2345',
                status: 'expired',
            }),
            makeBooking({
                ulid: '01JFCANCEL000000000000004',
                code: 'CNCL2345',
                status: 'cancelled',
            }),
        ];

        const wrapper = mount(BookingIndexPage, {
            props: {
                bookings: {
                    data: bookings,
                    meta: { page: 1, per_page: 10, total: 4, last_page: 1 },
                },
                filters: { status: null },
                server_now: '2026-12-22T06:00:00Z',
            },
        });

        const text = wrapper.text();
        expect(text).toContain('PEND 2345');
        expect(text).toContain('PAID 2345');
        expect(text).toContain('EXPR 2345');
        expect(text).toContain('CNCL 2345');
        expect(text).toContain('Menunggu pembayaran');
        expect(text).toContain('Lunas');
        expect(text).toContain('Kedaluwarsa');
        expect(text).toContain('Dibatalkan');
        expect(text).toContain('A1, A2');
        expect(text).toContain('Rp 90.000');

        const links = wrapper.findAll('a');
        expect(
            links
                .find((a) => a.text().includes('Lanjutkan Pembayaran'))
                ?.attributes('href'),
        ).toBe('/bookings/01JFPENDING00000000000001');
        expect(
            links
                .find((a) => a.text().includes('Lihat E-Tiket'))
                ?.attributes('href'),
        ).toBe('/bookings/01JFPAID00000000000000002');
        const detailLinks = links.filter((a) =>
            a.text().includes('Lihat Detail'),
        );
        expect(detailLinks).toHaveLength(2);

        wrapper.unmount();
    });

    it('requests filtered status and clears query when selecting Semua', async () => {
        const wrapper = mount(BookingIndexPage, {
            props: {
                bookings: {
                    data: [makeBooking()],
                    meta: { page: 1, per_page: 10, total: 1, last_page: 1 },
                },
                filters: { status: null },
                server_now: '2026-12-22T06:00:00Z',
            },
        });

        const paidBtn = wrapper
            .findAll('button')
            .find((b) => b.text().trim() === 'Lunas');
        expect(paidBtn).toBeDefined();
        await paidBtn!.trigger('click');

        expect(routerGetMock).toHaveBeenCalledWith(
            { url: '/bookings?status=paid', method: 'get' },
            undefined,
            expect.objectContaining({
                preserveState: true,
                preserveScroll: true,
                replace: true,
            }),
        );

        const allBtn = wrapper
            .findAll('button')
            .find((b) => b.text().trim() === 'Semua');
        await allBtn!.trigger('click');

        expect(routerGetMock).toHaveBeenLastCalledWith(
            { url: '/bookings', method: 'get' },
            undefined,
            expect.objectContaining({ replace: true }),
        );

        wrapper.unmount();
    });

    it('preserves active status filter when paginating', async () => {
        const wrapper = mount(BookingIndexPage, {
            props: {
                bookings: {
                    data: [makeBooking()],
                    meta: { page: 1, per_page: 10, total: 15, last_page: 2 },
                },
                filters: { status: 'paid' },
                server_now: '2026-12-22T06:00:00Z',
            },
        });

        expect(wrapper.text()).toContain('15 pesanan');

        const page2Btn = wrapper
            .findAll('button')
            .find((b) => b.attributes('aria-label') === 'Halaman 2');
        expect(page2Btn).toBeDefined();
        await page2Btn!.trigger('click');

        expect(routerGetMock).toHaveBeenCalledWith(
            { url: '/bookings?status=paid&page=2', method: 'get' },
            undefined,
            expect.objectContaining({ replace: true }),
        );

        wrapper.unmount();
    });

    it('renders unfiltered and filtered empty states with appropriate recovery actions', async () => {
        const unfiltered = mount(BookingIndexPage, {
            props: {
                bookings: {
                    data: [],
                    meta: { page: 1, per_page: 10, total: 0, last_page: 1 },
                },
                filters: { status: null },
                server_now: '2026-12-22T06:00:00Z',
            },
        });

        expect(unfiltered.text()).toContain('Kamu belum punya pesanan tiket');
        expect(
            unfiltered
                .findAll('a')
                .find((a) => a.text().includes('Jelajahi Film'))
                ?.attributes('href'),
        ).toBe('/films');
        unfiltered.unmount();

        const filtered = mount(BookingIndexPage, {
            props: {
                bookings: {
                    data: [],
                    meta: { page: 1, per_page: 10, total: 0, last_page: 1 },
                },
                filters: { status: 'cancelled' },
                server_now: '2026-12-22T06:00:00Z',
            },
        });

        expect(filtered.text()).toContain(
            'Belum ada pesanan dengan status ini',
        );
        const resetBtn = filtered
            .findAll('button')
            .find((b) => b.text().includes('Lihat Semua Pesanan'));
        expect(resetBtn).toBeDefined();
        await resetBtn!.trigger('click');

        expect(routerGetMock).toHaveBeenCalledWith(
            { url: '/bookings', method: 'get' },
            undefined,
            expect.objectContaining({ replace: true }),
        );

        filtered.unmount();
    });

    it('shows error state when request fails and retries last params', async () => {
        const wrapper = mount(BookingIndexPage, {
            props: {
                bookings: {
                    data: [makeBooking()],
                    meta: { page: 1, per_page: 10, total: 1, last_page: 1 },
                },
                filters: { status: null },
                server_now: '2026-12-22T06:00:00Z',
            },
        });

        const expiredBtn = wrapper
            .findAll('button')
            .find((b) => b.text().trim() === 'Kedaluwarsa');
        await expiredBtn!.trigger('click');

        const visitOptions = routerGetMock.mock.calls[0][2] as {
            onHttpException: () => boolean;
            onFinish: () => void;
        };
        visitOptions.onHttpException();
        visitOptions.onFinish();
        await wrapper.vm.$nextTick();

        expect(wrapper.text()).toContain('Gagal memuat riwayat pesanan');

        const retryBtn = wrapper
            .findAll('button')
            .find((b) => b.text().includes('Coba Lagi'));
        expect(retryBtn).toBeDefined();
        await retryBtn!.trigger('click');

        expect(routerGetMock).toHaveBeenCalledTimes(2);
        expect(routerGetMock).toHaveBeenLastCalledWith(
            { url: '/bookings?status=expired', method: 'get' },
            undefined,
            expect.objectContaining({ replace: true }),
        );

        wrapper.unmount();
    });
});
