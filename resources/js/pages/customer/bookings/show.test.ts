import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { reactive } from 'vue';
import type { CustomerBooking, CustomerPaymentAttempt } from '@/types/booking';
import BookingShowPage from './show.vue';

const cancelSubmitMock = vi.fn();
const paySubmitMock = vi.fn();

const formInstances: Array<Record<string, unknown>> = [];

const pageState = reactive({
    props: {
        app: {
            payment_simulation: true,
        },
        flash: {
            success: null as string | null,
            error: null as string | null,
            info: null as string | null,
            conflicts: [] as string[],
        },
    },
});

vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<div />' },
    Link: {
        props: ['href'],
        template:
            '<a :href="typeof href === \'string\' ? href : href?.url"><slot /></a>',
    },
    router: {
        reload: vi.fn(),
    },
    usePage: () => pageState,
    useForm: (initial: Record<string, unknown>) => {
        const isPayForm = 'method' in initial;
        const form = reactive({
            ...initial,
            errors: {} as Record<string, string>,
            processing: false,
            submit: isPayForm ? paySubmitMock : cancelSubmitMock,
        });
        formInstances.push(form);

        return form;
    },
}));

vi.mock('@/components/admin/ConfirmDialog.vue', () => ({
    default: {
        props: ['open', 'title', 'description', 'confirmLabel'],
        emits: ['confirm', 'update:open'],
        template:
            '<div v-if="open" data-test="confirm-dialog"><p>{{ title }}</p><button type="button" data-test="confirm-cancel" @click="$emit(\'confirm\')">{{ confirmLabel }}</button></div>',
    },
}));

vi.mock('@/routes', () => ({
    home: () => ({ url: '/' }),
}));

vi.mock('@/routes/films', () => ({
    index: () => ({ url: '/films' }),
    show: (slug: string) => ({ url: `/films/${slug}` }),
}));

vi.mock('@/routes/showtimes', () => ({
    show: (ulid: string) => ({ url: `/showtimes/${ulid}` }),
}));

vi.mock('@/routes/bookings', () => ({
    index: () => ({ url: '/bookings', method: 'get' }),
    cancel: (ulid: string) => ({
        url: `/bookings/${ulid}/cancel`,
        method: 'post',
    }),
}));

vi.mock('@/routes/bookings/payments', () => ({
    store: (ulid: string) => ({
        url: `/bookings/${ulid}/payments`,
        method: 'post',
    }),
}));

function makeBooking(
    overrides: Partial<CustomerBooking> = {},
): CustomerBooking {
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
        ...overrides,
    };
}

describe('customer/bookings/show', () => {
    beforeEach(() => {
        cancelSubmitMock.mockReset();
        paySubmitMock.mockReset();
        formInstances.length = 0;
        pageState.props.app.payment_simulation = true;
        pageState.props.flash.error = null;
    });

    it('renders formatted booking code, countdown, payment picker, and total for pending payment', () => {
        const wrapper = mount(BookingShowPage, {
            props: {
                booking: makeBooking(),
                seat_hold_minutes: 10,
                server_now: '2026-12-20T06:00:00Z',
            },
        });

        expect(wrapper.text()).toContain('ABCD 2345');
        expect(
            wrapper
                .findAll('a')
                .find((link) => link.text().includes('Pesanan Saya'))
                ?.attributes('href'),
        ).toBe('/bookings');
        expect(wrapper.text()).toContain('Menunggu pembayaran');
        expect(wrapper.text()).toContain('A1');
        expect(wrapper.text()).toContain('A2');
        expect(wrapper.text()).toContain('Rp 90.000');
        expect(wrapper.find('[role="timer"]').exists()).toBe(true);
        expect(wrapper.text()).toContain('QRIS');
        expect(wrapper.text()).toContain('E-Wallet');
        expect(wrapper.text()).toContain('Virtual Account');
        expect(wrapper.text()).toContain('Bayar Sekarang');

        wrapper.unmount();
    });

    it('submits payment with selected method and idempotency key, then rotates key on error', async () => {
        const wrapper = mount(BookingShowPage, {
            props: {
                booking: makeBooking(),
                seat_hold_minutes: 10,
                server_now: '2026-12-20T06:00:00Z',
            },
        });

        await wrapper.find('input[value="ewallet"]').trigger('change');
        await wrapper.find('form').trigger('submit.prevent');

        const payForm = formInstances.find((item) => 'method' in item)!;
        const firstKey = String(payForm.idempotency_key);

        expect(payForm.method).toBe('ewallet');
        expect(firstKey).toMatch(/^[A-Za-z0-9-]{20,64}$/);
        expect(paySubmitMock).toHaveBeenCalledWith(
            {
                url: '/bookings/01JFBOOKING00000000000001/payments',
                method: 'post',
            },
            expect.objectContaining({ preserveScroll: true }),
        );

        const options = paySubmitMock.mock.calls[0][1] as {
            onError: () => void;
        };
        options.onError();

        expect(payForm.idempotency_key).not.toBe(firstKey);
        wrapper.unmount();
    });

    it('shows resume payment copy when an actionable attempt exists and disables when simulation is off', () => {
        const activeAttempt: CustomerPaymentAttempt = {
            ulid: '01JFPAYMENT00000000000001',
            method: 'virtual_account',
            status: 'initiated',
            amount: 90000,
            expires_at: '2026-12-20T06:08:00Z',
            completed_at: null,
            gateway_reference: 'SIM-01JFPAYMENT00000000000001',
            failure_reason: null,
            is_actionable: true,
        };

        const wrapper = mount(BookingShowPage, {
            props: {
                booking: makeBooking(),
                seat_hold_minutes: 10,
                server_now: '2026-12-20T06:00:00Z',
                active_payment: activeAttempt,
            },
        });

        expect(wrapper.text()).toContain('Lanjutkan ke Pembayaran');
        expect(wrapper.text()).toContain('SIM-01JFPAYMENT00000000000001');
        wrapper.unmount();

        pageState.props.app.payment_simulation = false;
        const disabledWrapper = mount(BookingShowPage, {
            props: {
                booking: makeBooking(),
                seat_hold_minutes: 10,
                server_now: '2026-12-20T06:00:00Z',
            },
        });

        expect(disabledWrapper.text()).toContain(
            'Pembayaran belum tersedia saat ini.',
        );
        expect(
            disabledWrapper
                .find('button[type="submit"]')
                .attributes('disabled'),
        ).toBeDefined();
        disabledWrapper.unmount();
    });

    it('opens confirm dialog and posts cancel route when confirmed', async () => {
        const wrapper = mount(BookingShowPage, {
            props: {
                booking: makeBooking(),
                seat_hold_minutes: 10,
                server_now: '2026-12-20T06:00:00Z',
            },
        });

        const cancelBtn = wrapper
            .findAll('button')
            .find((node) => node.text().includes('Batalkan Pesanan'));
        expect(cancelBtn).toBeDefined();

        await cancelBtn?.trigger('click');
        expect(wrapper.find('[data-test="confirm-dialog"]').exists()).toBe(
            true,
        );

        await wrapper.find('[data-test="confirm-cancel"]').trigger('click');

        expect(cancelSubmitMock).toHaveBeenCalledWith(
            {
                url: '/bookings/01JFBOOKING00000000000001/cancel',
                method: 'post',
            },
            expect.objectContaining({ preserveScroll: true }),
        );

        wrapper.unmount();
    });

    it('renders expired and cancelled states with rebook link and no cancel button', () => {
        for (const status of ['expired', 'cancelled'] as const) {
            const wrapper = mount(BookingShowPage, {
                props: {
                    booking: makeBooking({ status }),
                    seat_hold_minutes: 10,
                    server_now: '2026-12-20T06:00:00Z',
                },
            });

            const cancelBtn = wrapper
                .findAll('button')
                .find((node) => node.text().includes('Batalkan Pesanan'));
            expect(cancelBtn).toBeUndefined();

            const rebookLink = wrapper
                .findAll('a')
                .find((node) => node.text().includes('Pilih Kursi Lagi'));
            expect(rebookLink?.attributes('href')).toBe(
                '/showtimes/01JFSHOWTIME0000000000001',
            );

            wrapper.unmount();
        }
    });
});
