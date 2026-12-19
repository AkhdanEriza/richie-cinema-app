import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { reactive } from 'vue';
import type { CustomerBooking } from '@/types/booking';
import BookingShowPage from './show.vue';

const submitMock = vi.fn();
const formState = reactive({
    processing: false,
    submit: submitMock,
});

const pageState = reactive({
    props: {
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
    usePage: () => pageState,
    useForm: () => formState,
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
    cancel: (ulid: string) => ({
        url: `/bookings/${ulid}/cancel`,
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
        submitMock.mockReset();
        formState.processing = false;
    });

    it('renders formatted booking code, status badge, seats, and total for pending payment', () => {
        const wrapper = mount(BookingShowPage, {
            props: {
                booking: makeBooking(),
                seat_hold_minutes: 10,
                server_now: '2026-12-20T06:00:00Z',
            },
        });

        expect(wrapper.text()).toContain('ABCD 2345');
        expect(wrapper.text()).toContain('Menunggu pembayaran');
        expect(wrapper.text()).toContain('A1');
        expect(wrapper.text()).toContain('A2');
        expect(wrapper.text()).toContain('Rp 90.000');

        wrapper.unmount();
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

        expect(submitMock).toHaveBeenCalledWith(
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
