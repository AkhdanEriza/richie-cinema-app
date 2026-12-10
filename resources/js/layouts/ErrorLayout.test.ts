import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import Error403 from '@/pages/errors/403.vue';
import Error404 from '@/pages/errors/404.vue';
import Error419 from '@/pages/errors/419.vue';
import Error429 from '@/pages/errors/429.vue';
import Error500 from '@/pages/errors/500.vue';
import Error503 from '@/pages/errors/503.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: {
        name: 'Head',
        template: '<div />',
    },
    Link: {
        name: 'Link',
        props: ['href'],
        template:
            '<a :href="typeof href === \'string\' ? href : href.url"><slot /></a>',
    },
}));

vi.mock('@/routes', () => ({
    home: () => ({ url: '/', method: 'get' }),
}));

afterEach(() => {
    vi.useRealTimers();
});

describe('Error pages', () => {
    it.each([
        {
            component: Error403,
            status: '403',
            title: 'Akses ditolak',
            description: 'Kamu tidak punya izin untuk membuka halaman ini.',
        },
        {
            component: Error404,
            status: '404',
            title: 'Halaman tidak ditemukan',
            description:
                'Halaman yang kamu cari tidak ada atau sudah dipindahkan.',
        },
        {
            component: Error419,
            status: '419',
            title: 'Sesi berakhir',
            description:
                'Sesi kamu sudah berakhir. Muat ulang halaman lalu coba lagi.',
        },
        {
            component: Error429,
            status: '429',
            title: 'Terlalu banyak permintaan',
            description: 'Tunggu sebentar sebelum mencoba lagi.',
        },
        {
            component: Error500,
            status: '500',
            title: 'Terjadi kesalahan',
            description:
                'Maaf, ada gangguan di sisi kami. Coba lagi sebentar lagi.',
        },
        {
            component: Error503,
            status: '503',
            title: 'Layanan belum tersedia',
            description:
                'Layanan sedang tidak tersedia. Kembali lagi sebentar lagi, ya.',
        },
    ])(
        'renders accessible landmarks, copy, and home link for HTTP $status',
        ({ component, status, title, description }) => {
            const wrapper = mount(component);

            expect(wrapper.find('header').exists()).toBe(true);
            expect(wrapper.find('main#main-content').exists()).toBe(true);
            expect(wrapper.find('footer').exists()).toBe(true);
            expect(wrapper.find('a[href="#main-content"]').text()).toContain(
                'Lewati ke konten',
            );

            const headings = wrapper.findAll('h1');
            expect(headings).toHaveLength(1);
            expect(headings[0].text()).toBe(title);

            const text = wrapper.text();
            expect(text).toContain(status);
            expect(text).toContain(description);
            expect(text).not.toContain('—');

            const homeLink = wrapper.find('main a[href="/"]');
            expect(homeLink.exists()).toBe(true);
            expect(homeLink.text()).toContain('Kembali ke Beranda');
        },
    );

    it('formats and counts down retryAfter seconds on 429 error page', async () => {
        vi.useFakeTimers();

        const wrapper = mount(Error429, {
            props: {
                retryAfter: 95,
            },
        });

        const statusBanner = wrapper.find('[role="status"]');
        expect(statusBanner.exists()).toBe(true);
        expect(statusBanner.text()).toContain(
            'Coba lagi dalam 1 menit 35 detik.',
        );

        await vi.advanceTimersByTimeAsync(95_000);
        expect(wrapper.find('[role="status"]').text()).toContain(
            'Kamu sudah bisa mencoba lagi sekarang.',
        );
    });

    it('shows reload button on 419 error page and navigates to reloadUrl when provided', async () => {
        const assignSpy = vi.fn();
        Object.defineProperty(window, 'location', {
            configurable: true,
            value: {
                assign: assignSpy,
                reload: vi.fn(),
            },
        });

        const wrapper = mount(Error419, {
            props: {
                reloadUrl: '/settings/profile',
            },
        });

        const reloadButton = wrapper.find('button');
        expect(reloadButton.exists()).toBe(true);
        expect(reloadButton.text()).toContain('Muat Ulang Halaman');

        await reloadButton.trigger('click');
        expect(assignSpy).toHaveBeenCalledWith('/settings/profile');
    });
});
