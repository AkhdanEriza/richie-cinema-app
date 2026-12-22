import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import TicketCard from './TicketCard.vue';

vi.mock('@inertiajs/vue3', () => ({
    Link: {
        name: 'Link',
        props: ['href'],
        template:
            '<a :href="typeof href === \'string\' ? href : href?.url"><slot /></a>',
    },
}));

describe('TicketCard', () => {
    const baseProps = {
        ulid: '01j9ticketulid000000000001',
        code: 'ABCD2EFGH3',
        seatLabel: 'A5',
        status: 'valid' as const,
        usedAt: null,
        filmTitle: 'Senja di Cikarang',
        ageRating: '13+' as const,
        cinemaName: 'AEON Mall Deltamas XXI',
        studioName: 'Studio 1',
        studioType: 'regular' as const,
        startsAt: '2026-12-22T12:00:00Z',
        endsAt: '2026-12-22T14:00:00Z',
        bookingCode: 'BK234567',
        validationWindowBeforeMinutes: 60,
        validationWindowStartsAt: '2026-12-22T11:00:00Z',
    };

    it('renders valid ticket with QR image by ulid, formatted code, and validation window', () => {
        const wrapper = mount(TicketCard, {
            props: {
                ...baseProps,
                showDetailLink: true,
            },
        });

        const img = wrapper.find('img');
        expect(img.exists()).toBe(true);
        expect(img.attributes('src')).toBe(
            '/tickets/01j9ticketulid000000000001/qr.svg',
        );
        expect(img.attributes('alt')).toBe('Kode QR tiket kursi A5');
        expect(img.attributes('width')).toBe('240');
        expect(img.attributes('height')).toBe('240');

        expect(wrapper.text()).toContain('Berlaku');
        expect(wrapper.text()).toContain('Kursi A5');
        expect(wrapper.text()).toContain('ABCD2 EFGH3');
        expect(wrapper.text()).toContain(
            'Dapat dipindai mulai 60 menit sebelum film dimulai',
        );
        expect(wrapper.text()).toContain('Senja di Cikarang');
        expect(wrapper.text()).toContain('AEON Mall Deltamas XXI');

        const link = wrapper.find('a');
        expect(link.exists()).toBe(true);
        expect(link.attributes('href')).toBe(
            '/tickets/01j9ticketulid000000000001',
        );

        wrapper.unmount();
    });

    it('renders used status and usage time when ticket has been scanned', () => {
        const wrapper = mount(TicketCard, {
            props: {
                ...baseProps,
                status: 'used',
                usedAt: '2026-12-22T11:30:00Z',
            },
        });

        expect(wrapper.text()).toContain('Sudah dipakai');
        expect(wrapper.text()).toContain('Tiket ini sudah dipindai pada');
        expect(wrapper.text()).toContain('18.30 WIB');
        expect(wrapper.find('img').exists()).toBe(true);

        wrapper.unmount();
    });

    it('shows error state and retries loading QR image on button click', async () => {
        const wrapper = mount(TicketCard, {
            props: baseProps,
        });

        await wrapper.find('img').trigger('error');

        expect(wrapper.find('[role="alert"]').text()).toContain(
            'Kode QR gagal dimuat.',
        );

        await wrapper.find('button').trigger('click');

        const retriedImg = wrapper.find('img');
        expect(retriedImg.exists()).toBe(true);
        expect(retriedImg.attributes('src')).toBe(
            '/tickets/01j9ticketulid000000000001/qr.svg?r=1',
        );

        wrapper.unmount();
    });
});
