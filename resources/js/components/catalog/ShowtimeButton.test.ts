import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import type { ShowtimeItem } from '@/types/catalog';
import ShowtimeButton from './ShowtimeButton.vue';

function makeShowtime(overrides: Partial<ShowtimeItem> = {}): ShowtimeItem {
    return {
        ulid: '01JF1234567890ABCDEFGHJKMN',
        starts_at: '2026-12-05T12:00:00Z',
        ends_at: '2026-12-05T14:00:00Z',
        price_per_seat: 45000,
        studio: {
            name: 'Studio 1',
            type: 'regular',
        },
        cinema: {
            slug: 'aeon-deltamas-xxi',
            name: 'AEON Mall Deltamas XXI',
        },
        is_bookable: true,
        available_seats: 24,
        is_almost_full: false,
        ...overrides,
    };
}

describe('ShowtimeButton', () => {
    it('renders accessible details and closed booking state', () => {
        const wrapper = mount(ShowtimeButton, {
            props: {
                showtime: makeShowtime({
                    is_bookable: false,
                    available_seats: 12,
                }),
            },
        });

        const button = wrapper.find('button');
        expect(button.exists()).toBe(true);
        expect(button.attributes('disabled')).toBeDefined();
        expect(button.attributes('aria-label')).toContain('19.00 WIB');
        expect(button.attributes('aria-label')).toContain('Studio 1 Reguler');
        expect(button.attributes('aria-label')).toContain('Rp 45.000');
        expect(wrapper.text()).toContain('Pemesanan ditutup');
    });

    it('highlights almost full seat count when available seats are low', () => {
        const wrapper = mount(ShowtimeButton, {
            props: {
                showtime: makeShowtime({
                    is_bookable: true,
                    available_seats: 5,
                    is_almost_full: true,
                }),
                href: '/showtimes/01JF1234567890ABCDEFGHJKMN',
            },
            global: {
                stubs: {
                    Link: {
                        template:
                            '<a :href="href" v-bind="$attrs"><slot /></a>',
                        props: ['href'],
                    },
                },
            },
        });

        const link = wrapper.find('a');
        expect(link.exists()).toBe(true);
        expect(link.text()).toContain('Hampir penuh (5 kursi)');
        expect(link.text()).toContain('Rp 45.000');
    });
});
