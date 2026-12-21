import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { CustomerBooking, CustomerPaymentAttempt } from '@/types/booking';
import SimulatedGatewayPage from './simulated.vue';

const { submitMock, formState } = vi.hoisted(() => {
    const submit = vi.fn();
    return {
        submitMock: submit,
        formState: {
            outcome: 'succeeded',
            processing: false,
            errors: {} as Record<string, string>,
            submit,
        },
    };
});

vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<div />' },
    Link: {
        props: ['href'],
        template:
            '<a :href="typeof href === \'string\' ? href : href?.url"><slot /></a>',
    },
    useForm: () => formState,
    usePage: () => ({
        props: {
            flash: { success: null, error: null, info: null, conflicts: [] },
        },
    }),
    router: {
        reload: vi.fn(),
    },
}));

vi.mock('@/routes/bookings', () => ({
    show: (ulid: string) => ({ url: `/bookings/${ulid}` }),
}));

vi.mock('@/routes/gateway/simulated', () => ({
    store: (ulid: string) => ({
        url: `/simulated-gateway/${ulid}`,
        method: 'post',
    }),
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

describe('customer/gateway/simulated', () => {
    beforeEach(() => {
        submitMock.mockClear();
        formState.outcome = 'succeeded';
        formState.processing = false;
        formState.errors = {};
    });

    it('renders simulation banner, summary, countdown, and enabled outcome buttons submitting selected outcome', async () => {
        const wrapper = mount(SimulatedGatewayPage, {
            props: {
                payment: makePayment(),
                booking: makeBooking(),
                can_simulate: true,
                server_now: '2026-12-20T06:00:00Z',
            },
        });

        expect(wrapper.text()).toContain(
            'Simulasi pembayaran: tidak ada transaksi uang nyata.',
        );
        expect(wrapper.text()).toContain('SIM-01JFPAYMENT00000000000001');
        expect(wrapper.text()).toContain('Langit Senja');
        expect(wrapper.text()).toContain('Rp 90.000');
        expect(wrapper.find('[role="timer"]').exists()).toBe(true);

        const buttons = wrapper.findAll('button[data-outcome]');
        expect(buttons).toHaveLength(3);
        for (const button of buttons) {
            expect(button.attributes('disabled')).toBeUndefined();
        }

        await wrapper.find('button[data-outcome="succeeded"]').trigger('click');
        expect(formState.outcome).toBe('succeeded');
        expect(submitMock).toHaveBeenLastCalledWith(
            {
                url: '/simulated-gateway/01JFPAYMENT00000000000001',
                method: 'post',
            },
            expect.any(Object),
        );

        await wrapper.find('button[data-outcome="failed"]').trigger('click');
        expect(formState.outcome).toBe('failed');

        await wrapper.find('button[data-outcome="expired"]').trigger('click');
        expect(formState.outcome).toBe('expired');
        expect(submitMock).toHaveBeenCalledTimes(3);

        const backLink = wrapper
            .findAll('a')
            .find((node) => node.text().includes('Kembali ke Halaman Pesanan'));
        expect(backLink?.attributes('href')).toBe(
            '/bookings/01JFBOOKING00000000000001',
        );

        wrapper.unmount();
    });

    it('disables outcome buttons while submitting', () => {
        formState.processing = true;

        const wrapper = mount(SimulatedGatewayPage, {
            props: {
                payment: makePayment(),
                booking: makeBooking(),
                can_simulate: true,
                server_now: '2026-12-20T06:00:00Z',
            },
        });

        const buttons = wrapper.findAll('button[data-outcome]');
        expect(buttons).toHaveLength(3);
        for (const button of buttons) {
            expect(button.attributes('disabled')).toBeDefined();
        }

        wrapper.unmount();
    });

    it('hides outcome buttons and countdown when payment attempt is expired', () => {
        const wrapper = mount(SimulatedGatewayPage, {
            props: {
                payment: makePayment({
                    status: 'expired',
                    is_actionable: false,
                }),
                booking: makeBooking(),
                can_simulate: false,
                server_now: '2026-12-20T06:10:00Z',
            },
        });

        expect(wrapper.find('[role="timer"]').exists()).toBe(false);
        expect(wrapper.findAll('button[data-outcome]')).toHaveLength(0);
        expect(wrapper.text()).toContain(
            'Waktu percobaan pembayaran ini sudah habis',
        );

        wrapper.unmount();
    });
});
