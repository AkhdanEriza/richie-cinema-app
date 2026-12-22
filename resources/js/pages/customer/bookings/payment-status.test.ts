import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import type { CustomerBooking, CustomerPaymentAttempt } from '@/types/booking';
import PaymentStatusPage from './payment-status.vue';

const { reloadMock, visitMock } = vi.hoisted(() => ({
    reloadMock: vi.fn(),
    visitMock: vi.fn(),
}));

vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<div />' },
    Link: {
        props: ['href'],
        template:
            '<a :href="typeof href === \'string\' ? href : href?.url"><slot /></a>',
    },
    router: {
        reload: reloadMock,
        visit: visitMock,
    },
}));

vi.mock('@/routes/bookings', () => ({
    index: () => ({ url: '/bookings' }),
    show: (ulid: string) => ({ url: `/bookings/${ulid}` }),
}));

function makeBooking(): CustomerBooking {
    return {
        ulid: '01JFBOOKING00000000000001',
        code: 'ABCD2345',
        status: 'pending_payment',
        seat_count: 2,
        unit_price: 45000,
        total_amount: 90000,
        expires_at: '2026-12-20T06:10:00Z',
        paid_at: null,
        cancelled_at: null,
        expired_at: null,
        seats: ['A1', 'A2'],
        showtime: {
            ulid: '01JFSHOWTIME0000000000001',
            starts_at: '2026-12-20T12:00:00Z',
            ends_at: '2026-12-20T14:00:00Z',
            is_bookable: true,
            film: {
                slug: 'langit-senja',
                title: 'Langit Senja',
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
    };
}

function makePayment(
    overrides: Partial<CustomerPaymentAttempt> = {},
): CustomerPaymentAttempt {
    return {
        ulid: '01JFPAYMENT00000000000001',
        method: 'qris',
        status: 'initiated',
        amount: 90000,
        expires_at: '2026-12-20T06:08:00Z',
        completed_at: null,
        gateway_reference: 'SIM-01JFPAYMENT00000000000001',
        failure_reason: null,
        is_actionable: true,
        ...overrides,
    };
}

describe('customer/bookings/payment-status', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        reloadMock.mockReset();
        visitMock.mockReset();
        Object.defineProperty(document, 'hidden', {
            configurable: true,
            get: () => false,
        });
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('renders waiting state and polls every 2 seconds for payment, booking, and server_now', () => {
        const wrapper = mount(PaymentStatusPage, {
            props: {
                payment: makePayment(),
                booking: makeBooking(),
                server_now: '2026-12-20T06:00:00Z',
                poll_interval_seconds: 2,
                max_poll_seconds: 60,
            },
        });

        expect(wrapper.text()).toContain('Menunggu konfirmasi pembayaran');
        expect(wrapper.text()).toContain('SIM-01JFPAYMENT00000000000001');
        expect(wrapper.text()).toContain('Rp 90.000');

        vi.advanceTimersByTime(2000);
        expect(reloadMock).toHaveBeenCalledTimes(1);
        expect(reloadMock).toHaveBeenCalledWith(
            expect.objectContaining({
                only: ['payment', 'booking', 'server_now'],
            }),
        );

        wrapper.unmount();
    });

    it('shows timeout message after 60 seconds and resumes polling when requested', async () => {
        const wrapper = mount(PaymentStatusPage, {
            props: {
                payment: makePayment(),
                booking: makeBooking(),
                server_now: '2026-12-20T06:00:00Z',
                poll_interval_seconds: 2,
                max_poll_seconds: 60,
            },
        });

        vi.advanceTimersByTime(60000);
        await nextTick();

        expect(wrapper.text()).toContain(
            'Pembayaran kamu belum terkonfirmasi. Coba cek di Pesanan Saya, ya.',
        );
        expect(
            wrapper
                .findAll('a')
                .find((link) => link.text().includes('Buka Pesanan Saya'))
                ?.attributes('href'),
        ).toBe('/bookings');

        const retryButton = wrapper
            .findAll('button')
            .find((btn) => btn.text().includes('Periksa Status Lagi'));
        expect(retryButton).toBeDefined();

        reloadMock.mockClear();
        await retryButton!.trigger('click');
        expect(reloadMock).toHaveBeenCalledTimes(1);
        expect(wrapper.text()).toContain('Menunggu konfirmasi pembayaran');

        wrapper.unmount();
    });

    it('shows network error banner and allows manual retry', async () => {
        let capturedOnNetworkError: (() => boolean) | undefined;
        let capturedOnFinish: (() => void) | undefined;
        reloadMock.mockImplementation((options) => {
            capturedOnNetworkError = options.onNetworkError;
            capturedOnFinish = options.onFinish;
        });

        const wrapper = mount(PaymentStatusPage, {
            props: {
                payment: makePayment(),
                booking: makeBooking(),
                server_now: '2026-12-20T06:00:00Z',
                poll_interval_seconds: 2,
                max_poll_seconds: 60,
            },
        });

        vi.advanceTimersByTime(2000);
        capturedOnNetworkError?.();
        capturedOnFinish?.();
        await nextTick();

        expect(wrapper.text()).toContain('Koneksi terputus. Coba lagi');

        const retryButton = wrapper
            .findAll('button')
            .find((btn) => btn.text().includes('Periksa Status Sekarang'));
        expect(retryButton).toBeDefined();

        reloadMock.mockClear();
        await retryButton!.trigger('click');
        expect(reloadMock).toHaveBeenCalledTimes(1);

        wrapper.unmount();
    });

    it('redirects to booking detail when payment status transitions to terminal state', async () => {
        const wrapper = mount(PaymentStatusPage, {
            props: {
                payment: makePayment({ status: 'initiated' }),
                booking: makeBooking(),
                server_now: '2026-12-20T06:00:00Z',
                poll_interval_seconds: 2,
                max_poll_seconds: 60,
            },
        });

        await wrapper.setProps({
            payment: makePayment({ status: 'succeeded', is_actionable: false }),
        });

        expect(visitMock).toHaveBeenCalledWith(
            { url: '/bookings/01JFBOOKING00000000000001' },
            { replace: true },
        );

        wrapper.unmount();
    });
});
