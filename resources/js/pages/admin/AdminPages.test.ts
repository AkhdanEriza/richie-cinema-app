import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vite-plus/test';
import { reactive } from 'vue';
import CinemaFormPage from './cinemas/form.vue';
import FilmFormPage from './films/form.vue';

const submitMock = vi.fn();
const visitMock = vi.fn();

vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<div />' },
    Link: {
        props: ['href'],
        template:
            '<a :href="typeof href === \'string\' ? href : href?.url"><slot /></a>',
    },
    router: {
        on: () => () => {},
        visit: (...args: unknown[]) => visitMock(...args),
    },
    useForm: (initial: Record<string, unknown>) =>
        reactive({
            ...initial,
            errors: {},
            processing: false,
            isDirty: false,
            submit: submitMock,
        }),
}));

vi.mock('@/routes/admin/films', () => ({
    index: () => ({ url: '/admin/films', method: 'get' }),
    store: () => ({ url: '/admin/films', method: 'post' }),
    update: (slug: string) => ({ url: `/admin/films/${slug}`, method: 'put' }),
}));

vi.mock('@/routes/admin/cinemas', () => ({
    index: () => ({ url: '/admin/cinemas', method: 'get' }),
    store: () => ({ url: '/admin/cinemas', method: 'post' }),
    update: (slug: string) => ({
        url: `/admin/cinemas/${slug}`,
        method: 'put',
    }),
}));

describe('Admin film and cinema form pages', () => {
    it('selects local poster and genres on FilmFormPage and displays 409 conflict banner on stale submit', async () => {
        submitMock.mockReset();

        const wrapper = mount(FilmFormPage, {
            props: {
                film: null,
                options: {
                    genres: [
                        { slug: 'drama', name: 'Drama' },
                        { slug: 'aksi', name: 'Aksi' },
                    ],
                    posters: [
                        {
                            file: 'kota-di-bawah-hujan.svg',
                            url: '/images/posters/kota-di-bawah-hujan.svg',
                        },
                        {
                            file: 'detak-terakhir.svg',
                            url: '/images/posters/detak-terakhir.svg',
                        },
                    ],
                    age_ratings: ['SU', '13+'],
                },
                admin: {
                    role_label: 'Super Admin',
                    cinema_name: null,
                    can_manage_films: true,
                    can_manage_cinemas: true,
                },
            },
        });

        const secondPosterBtn = wrapper.findAll('button[aria-pressed]')[1];
        await secondPosterBtn.trigger('click');
        expect(secondPosterBtn.attributes('aria-pressed')).toBe('true');

        await wrapper.find('form').trigger('submit');
        expect(submitMock).toHaveBeenCalledTimes(1);

        const options = submitMock.mock.calls[0][1] as {
            onHttpException: (res: { status: number }) => boolean;
        };
        const handled = options.onHttpException({ status: 409 });
        expect(handled).toBe(false);

        await wrapper.vm.$nextTick();
        expect(wrapper.text()).toContain(
            'Data telah diubah pengguna lain, muat ulang halaman.',
        );

        visitMock.mockReset();
        const reloadBtn = wrapper
            .findAll('button')
            .find((button) => button.text().includes('Muat Ulang Halaman'));
        await reloadBtn?.trigger('click');
        expect(visitMock).toHaveBeenCalledWith(window.location.href, {
            preserveState: false,
        });
    });

    it('hides slug and locks city field for Cinema Admin when editing CinemaFormPage', () => {
        const cinema = {
            slug: 'aeon-deltamas',
            name: 'AEON Mall Deltamas XXI',
            city: 'Cikarang',
            address: 'Jl. Deltamas Boulevard',
            phone: '+62 21 5551234',
            is_enabled: true,
            updated_at: '2026-12-13T00:00:00+00:00',
        };

        const cinemaAdminView = mount(CinemaFormPage, {
            props: {
                cinema,
                admin: {
                    role_label: 'Admin Bioskop',
                    cinema_name: 'AEON Mall Deltamas XXI',
                    can_manage_films: false,
                    can_manage_cinemas: false,
                },
            },
        });

        expect(cinemaAdminView.find('#cinema-slug').exists()).toBe(false);
        expect(cinemaAdminView.find('#cinema-city').exists()).toBe(false);
        expect(cinemaAdminView.text()).toContain(
            'hanya dapat diubah oleh Super Admin',
        );

        const superAdminView = mount(CinemaFormPage, {
            props: {
                cinema,
                admin: {
                    role_label: 'Super Admin',
                    cinema_name: null,
                    can_manage_films: true,
                    can_manage_cinemas: true,
                },
            },
        });

        expect(superAdminView.find('#cinema-slug').exists()).toBe(false);
        expect(superAdminView.find('#cinema-city').exists()).toBe(true);
    });
});
