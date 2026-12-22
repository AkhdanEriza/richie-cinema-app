import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import ChartBar from './ChartBar.vue';
import ChartLine from './ChartLine.vue';
import KpiCard from './KpiCard.vue';

describe('Report components', () => {
    it('renders KpiCard with label, formatted value, and hint', () => {
        const wrapper = mount(KpiCard, {
            props: {
                label: 'Omzet',
                value: 'Rp 250.000',
                hint: 'Berdasarkan tanggal pembayaran (WIB).',
                emphasis: 'primary',
            },
        });

        expect(wrapper.text()).toContain('Omzet');
        expect(wrapper.text()).toContain('Rp 250.000');
        expect(wrapper.text()).toContain(
            'Berdasarkan tanggal pembayaran (WIB).',
        );
    });

    it('renders ChartLine question title and accessible equivalent data table', async () => {
        const wrapper = mount(ChartLine, {
            props: {
                title: 'Bagaimana pergerakan omzet harian pada periode ini?',
                subtitle: 'Berdasarkan tanggal pembayaran (WIB).',
                points: [
                    { day: '2026-12-01', revenue: 0, tickets: 0, orders: 0 },
                    {
                        day: '2026-12-02',
                        revenue: 150000,
                        tickets: 3,
                        orders: 2,
                    },
                ],
            },
        });

        expect(wrapper.text()).toContain(
            'Bagaimana pergerakan omzet harian pada periode ini?',
        );
        expect(wrapper.find('table').exists()).toBe(true);
        expect(wrapper.text()).toContain('Rp 0');
        expect(wrapper.text()).toContain('Rp 150.000');

        await wrapper.find('button').trigger('click');
        expect(wrapper.find('table').exists()).toBe(false);
    });

    it('renders ChartBar with top films equivalent table including deleted label', () => {
        const wrapper = mount(ChartBar, {
            props: {
                title: 'Film mana yang menghasilkan omzet tertinggi?',
                subtitle: 'Menampilkan maksimal 10 film teratas.',
                items: [
                    {
                        slug: 'laskar-fajar',
                        title: 'Laskar Fajar',
                        is_deleted: false,
                        showtimes_count: 4,
                        tickets: 20,
                        orders: 8,
                        revenue: 1000000,
                        sold_showtimes: 20,
                        capacity: 40,
                        occupancy_percent: 50,
                    },
                    {
                        slug: 'film-lama',
                        title: 'Film Lama',
                        is_deleted: true,
                        showtimes_count: 2,
                        tickets: 5,
                        orders: 2,
                        revenue: 250000,
                        sold_showtimes: 5,
                        capacity: 20,
                        occupancy_percent: 25,
                    },
                ],
            },
        });

        expect(wrapper.text()).toContain('Laskar Fajar');
        expect(wrapper.text()).toContain('Film Lama');
        expect(wrapper.text()).toContain('Dihapus');
        expect(wrapper.text()).toContain('Rp 1.000.000');
        expect(wrapper.text()).toContain('50%');
    });
});
