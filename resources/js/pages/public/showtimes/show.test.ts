import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { reactive } from 'vue';
import type { SeatState } from '@/types/booking';
import ShowtimeSeatMapPage from './show.vue';

type ReloadOptions = {
    only?: string[];
    onHttpException?: () => boolean;
    onFinish?: () => void;
    onSuccess?: () => void;
};

const reloadMock = vi.fn<(options: ReloadOptions) => void>();
const submitMock = vi.fn();
const transformMock = vi.fn((cb: () => unknown) => {
    lastTransformResult = cb();

    return formState;
});
let lastTransformResult: unknown = null;

const formState = reactive({
    seats: [] as string[],
    processing: false,
    errors: {} as Record<string, string>,
    transform: transformMock,
    submit: submitMock,
});

const pageState = reactive({
    props: {
        auth: {
            user: null as {
                name: string;
                role: string;
                email_verified: boolean;
                two_factor_enabled: boolean;
            } | null,
        },
        flash: {
            success: null,
            error: null,
            info: null,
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
    router: {
        reload: (options: ReloadOptions) => reloadMock(options),
    },
}));

vi.mock('@/routes/bookings', () => ({
    store: (showtimeUlid: string) => ({
        url: `/showtimes/${showtimeUlid}/bookings`,
        method: 'post',
    }),
    show: (bookingUlid: string) => ({
        url: `/bookings/${bookingUlid}`,
        method: 'get',
    }),
}));

vi.mock('@/routes', () => ({
    home: () => ({ url: '/' }),
    login: () => ({ url: '/login' }),
}));

vi.mock('@/routes/films', () => ({
    index: () => ({ url: '/films' }),
    show: (slug: string) => ({ url: `/films/${slug}` }),
}));

vi.mock('@/routes/cinemas', () => ({
    show: (slug: string) => ({ url: `/cinemas/${slug}` }),
}));

vi.mock('@/routes/verification', () => ({
    notice: () => ({ url: '/email/verify' }),
}));

function makeProps(overrides: Record<string, unknown> = {}) {
    const seats: SeatState[] = [
        { label: 'A1', row: 1, col: 1, state: 'available' },
        { label: 'A2', row: 1, col: 2, state: 'available' },
        { label: 'A3', row: 1, col: 3, state: 'held' },
    ];

    return {
        showtime: {
            ulid: '01JF1234567890ABCDEFGHJKMN',
            starts_at: '2026-12-20T12:00:00Z',
            ends_at: '2026-12-20T14:00:00Z',
            price_per_seat: 45000,
            is_bookable: true,
            film: {
                slug: 'langit-senja',
                title: 'Langit Senja',
                age_rating: '13+' as const,
                duration_minutes: 120,
                poster_url: null,
            },
            cinema: {
                slug: 'aeon-deltamas-xxi',
                name: 'AEON Mall Deltamas XXI',
                city: 'Cikarang',
            },
        },
        studio: {
            name: 'Studio 1',
            type: 'regular' as const,
            grid_rows: 1,
            grid_cols: 3,
            row_labels: ['A'],
        },
        seats,
        max_seats: 6,
        price_per_seat: 45000,
        is_bookable: true,
        seat_hold_minutes: 10,
        booking_close_minutes_before: 10,
        poll_interval_seconds: 10,
        pending_booking: null,
        server_now: '2026-12-20T05:00:00Z',
        ...overrides,
    };
}

describe('public/showtimes/show', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        reloadMock.mockReset();
        submitMock.mockReset();
        transformMock.mockClear();
        lastTransformResult = null;
        formState.processing = false;
        formState.errors = {};
        pageState.props.auth.user = null;
        pageState.props.flash.conflicts = [];
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('renders showtime details, updates summary on selection, and links guests to login', async () => {
        const wrapper = mount(ShowtimeSeatMapPage, {
            props: makeProps(),
        });

        expect(wrapper.text()).toContain('Langit Senja');
        expect(wrapper.text()).toContain('AEON Mall Deltamas XXI');
        expect(wrapper.text()).toContain('Studio 1');
        expect(wrapper.text()).toContain('Rp 45.000');

        const loginLink = wrapper
            .findAll('a')
            .find((node) => node.text().includes('Masuk untuk Lanjut'));
        expect(loginLink?.attributes('href')).toBe('/login');

        await wrapper.find('button[data-seat-label="A1"]').trigger('click');
        await wrapper.find('button[data-seat-label="A2"]').trigger('click');

        expect(wrapper.text()).toContain('A1, A2');
        expect(wrapper.text()).toContain('Rp 90.000');

        wrapper.unmount();
    });

    it('polls only seats prop and surfaces retry banner on polling error', async () => {
        const wrapper = mount(ShowtimeSeatMapPage, {
            props: makeProps(),
        });

        vi.advanceTimersByTime(10_000);
        expect(reloadMock).toHaveBeenCalledTimes(1);
        expect(reloadMock.mock.calls[0][0].only).toEqual(['seats']);

        reloadMock.mock.calls[0][0].onHttpException?.();
        reloadMock.mock.calls[0][0].onFinish?.();
        await wrapper.vm.$nextTick();

        expect(wrapper.text()).toContain('Koneksi terputus. Coba lagi');
        const retryBtn = wrapper
            .findAll('button')
            .find((node) => node.text().includes('Muat Ulang Status'));
        expect(retryBtn).toBeDefined();
        await retryBtn?.trigger('click');
        expect(reloadMock).toHaveBeenCalledTimes(2);

        wrapper.unmount();
    });

    it('stops polling and disables seat selection when showtime is closed', async () => {
        const wrapper = mount(ShowtimeSeatMapPage, {
            props: makeProps({ is_bookable: false }),
        });

        expect(wrapper.text()).toContain('Pemesanan ditutup');
        expect(
            wrapper
                .find('button[data-seat-label="A1"]')
                .attributes('aria-disabled'),
        ).toBe('true');

        await wrapper.find('button[data-seat-label="A1"]').trigger('click');
        expect(wrapper.text()).toContain('Belum ada kursi dipilih');

        vi.advanceTimersByTime(30_000);
        expect(reloadMock).not.toHaveBeenCalled();

        wrapper.unmount();
    });

    it('submits selected seat labels to bookings.store for verified customers', async () => {
        pageState.props.auth.user = {
            name: 'Budi',
            role: 'customer',
            email_verified: true,
            two_factor_enabled: false,
        };

        const wrapper = mount(ShowtimeSeatMapPage, {
            props: makeProps(),
        });

        await wrapper.find('button[data-seat-label="A1"]').trigger('click');
        await wrapper.find('button[data-seat-label="A2"]').trigger('click');

        const submitButton = wrapper
            .findAll('button')
            .find((node) => node.text().trim() === 'Lanjut');
        expect(submitButton).toBeDefined();

        await submitButton?.trigger('click');

        expect(transformMock).toHaveBeenCalledTimes(1);
        expect(lastTransformResult).toEqual({ seats: ['A1', 'A2'] });
        expect(submitMock).toHaveBeenCalledWith(
            {
                url: '/showtimes/01JF1234567890ABCDEFGHJKMN/bookings',
                method: 'post',
            },
            { preserveScroll: true },
        );

        wrapper.unmount();
    });

    it('links verified customers with an existing pending booking to bookings.show', () => {
        pageState.props.auth.user = {
            name: 'Budi',
            role: 'customer',
            email_verified: true,
            two_factor_enabled: false,
        };

        const wrapper = mount(ShowtimeSeatMapPage, {
            props: makeProps({
                pending_booking: { ulid: '01JFPENDINGBOOKING00000001' },
            }),
        });

        const bookingLink = wrapper
            .findAll('a')
            .find((node) => node.text().includes('Lanjut ke Pesanan'));
        expect(bookingLink?.attributes('href')).toBe(
            '/bookings/01JFPENDINGBOOKING00000001',
        );

        wrapper.unmount();
    });

    it('clears conflicting seats and displays conflict alert from flash props', () => {
        pageState.props.flash.conflicts = ['A2'];

        const wrapper = mount(ShowtimeSeatMapPage, {
            props: makeProps(),
        });

        expect(wrapper.text()).toContain('Kursi A2 baru saja diambil');

        wrapper.unmount();
    });
});
