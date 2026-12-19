<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ChevronRight,
    Clock,
    Film as FilmIcon,
    MapPin,
    Phone,
} from '@lucide/vue';
import { ref } from 'vue';
import ShowtimeButton from '@/components/catalog/ShowtimeButton.vue';
import ShowtimePicker from '@/components/catalog/ShowtimePicker.vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import SkeletonBlock from '@/components/SkeletonBlock.vue';
import {
    formatAgeRating,
    formatDateWib,
    formatDuration,
    formatStudioType,
} from '@/composables/useFormatters';
import { home } from '@/routes';
import { index as cinemasIndex, show as cinemaShow } from '@/routes/cinemas';
import { show as filmShow } from '@/routes/films';
import { show as showtimeShow } from '@/routes/showtimes';
import type {
    CinemaFilmScheduleItem,
    CinemaItem,
    CinemaShowFilters,
} from '@/types/catalog';

const props = defineProps<{
    cinema: CinemaItem;
    films: CinemaFilmScheduleItem[];
    dates: string[];
    filters: CinemaShowFilters;
    server_now: string;
}>();

const loading = ref(false);
const hasError = ref(false);
const lastDate = ref<string>(props.filters.date);

function reloadDate(date: string): void {
    lastDate.value = date;
    hasError.value = false;

    router.get(cinemaShow(props.cinema.slug, { query: { date } }), undefined, {
        only: ['films', 'dates', 'filters', 'server_now'],
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onStart: () => {
            loading.value = true;
        },
        onFinish: () => {
            loading.value = false;
        },
        onError: () => {
            hasError.value = true;
        },
        onHttpException: () => {
            hasError.value = true;

            return false;
        },
        onNetworkError: () => {
            hasError.value = true;

            return false;
        },
    });
}

function jumpToNearestDate(): void {
    if (props.filters.nearest_date) {
        reloadDate(props.filters.nearest_date);
    }
}
</script>

<template>
    <Head :title="cinema.name">
        <meta
            head-key="description"
            name="description"
            :content="`Jadwal film dan informasi studio di ${cinema.name}, ${cinema.city}.`"
        />
    </Head>

    <div
        class="mx-auto w-full max-w-[1200px] space-y-8 px-4 py-6 sm:px-6 sm:py-8"
    >
        <nav
            aria-label="Breadcrumb"
            class="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground sm:text-sm"
        >
            <Link
                :href="home()"
                class="inline-flex min-h-11 items-center hover:text-primary"
            >
                Beranda
            </Link>
            <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
            <Link
                :href="cinemasIndex()"
                class="inline-flex min-h-11 items-center hover:text-primary"
            >
                Bioskop
            </Link>
            <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
            <span class="font-semibold text-foreground">{{ cinema.name }}</span>
        </nav>

        <section
            aria-labelledby="cinema-detail-heading"
            class="rounded-2xl border border-border/40 bg-[var(--surface)] p-5 sm:p-7"
        >
            <div
                class="flex flex-col gap-5 lg:flex-row lg:items-start lg:justify-between"
            >
                <div class="space-y-2.5">
                    <h1
                        id="cinema-detail-heading"
                        class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                    >
                        {{ cinema.name }}
                    </h1>

                    <p
                        class="flex items-center gap-1.5 text-sm font-medium text-muted-foreground"
                    >
                        <MapPin
                            class="size-4 shrink-0 text-primary"
                            aria-hidden="true"
                        />
                        <span>{{ cinema.city }}</span>
                    </p>

                    <p
                        class="max-w-2xl text-sm leading-relaxed text-foreground"
                    >
                        {{ cinema.address }}
                    </p>

                    <p
                        v-if="cinema.phone"
                        class="flex items-center gap-1.5 text-sm font-medium text-muted-foreground tabular-nums"
                    >
                        <Phone class="size-4 shrink-0" aria-hidden="true" />
                        <span>{{ cinema.phone }}</span>
                    </p>
                </div>

                <div
                    class="rounded-xl border border-border/40 bg-background p-4 lg:min-w-[290px]"
                >
                    <p class="text-xs font-semibold text-foreground">
                        Studio &amp; kapasitas
                    </p>
                    <ul class="mt-2 space-y-1.5">
                        <li
                            v-for="studio in cinema.studios"
                            :key="studio.name"
                            class="flex items-center justify-between gap-4 text-xs text-muted-foreground tabular-nums"
                        >
                            <span>
                                {{ studio.name }} ({{
                                    formatStudioType(studio.type)
                                }})
                            </span>
                            <span class="font-semibold text-foreground">
                                {{ studio.seat_count }} kursi
                            </span>
                        </li>
                    </ul>
                </div>
            </div>
        </section>

        <section aria-labelledby="cinema-schedule-heading" class="space-y-5">
            <div>
                <h2
                    id="cinema-schedule-heading"
                    class="text-xl font-bold tracking-tight text-foreground sm:text-2xl"
                >
                    Film yang Tayang
                </h2>
                <p class="mt-0.5 text-sm text-muted-foreground">
                    Jadwal penayangan pada {{ formatDateWib(filters.date) }}.
                </p>
            </div>

            <ShowtimePicker
                :dates="dates"
                :selected-date="filters.date"
                :server-now="server_now"
                :show-cinema-filters="false"
                @select-date="reloadDate"
            />

            <SkeletonBlock v-if="loading" variant="showtime-list" :count="2" />

            <ErrorState
                v-else-if="hasError"
                title="Gagal memuat jadwal bioskop"
                description="Terjadi kendala saat memperbarui daftar jadwal. Coba muat ulang."
                @retry="reloadDate(lastDate)"
            />

            <div v-else-if="films.length > 0" class="space-y-5">
                <article
                    v-for="entry in films"
                    :key="entry.film.slug"
                    class="rounded-2xl border border-border/40 bg-card p-4 sm:p-6"
                >
                    <div class="grid gap-5 md:grid-cols-[120px_1fr]">
                        <Link
                            :href="filmShow(entry.film.slug)"
                            :aria-label="`Lihat detail film ${entry.film.title}`"
                            class="mx-auto block w-[120px] min-w-0 overflow-hidden rounded-xl border border-border/40 bg-[var(--surface)] md:mx-0"
                        >
                            <img
                                v-if="entry.film.poster_url"
                                :src="entry.film.poster_url"
                                :alt="`Poster film ${entry.film.title}`"
                                width="400"
                                height="600"
                                loading="lazy"
                                class="aspect-[2/3] w-full object-cover"
                            />
                            <div
                                v-else
                                class="flex aspect-[2/3] w-full items-center justify-center bg-[var(--primary-soft-bg)] p-3 text-center text-xs font-semibold text-[var(--primary-soft-text)]"
                            >
                                <FilmIcon class="size-6" aria-hidden="true" />
                            </div>
                        </Link>

                        <div class="min-w-0 space-y-4">
                            <div class="space-y-1.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <Link
                                        :href="filmShow(entry.film.slug)"
                                        class="text-lg font-bold text-foreground hover:text-primary"
                                    >
                                        {{ entry.film.title }}
                                    </Link>
                                    <span
                                        class="rounded-md bg-[var(--neutral-bg)] px-2 py-0.5 text-xs font-bold text-[var(--neutral-text)]"
                                    >
                                        {{
                                            formatAgeRating(
                                                entry.film.age_rating,
                                            )
                                        }}
                                    </span>
                                </div>

                                <div
                                    class="flex flex-wrap items-center gap-3 text-xs text-muted-foreground"
                                >
                                    <span
                                        class="inline-flex items-center gap-1"
                                    >
                                        <Clock
                                            class="size-3.5 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span>{{
                                            formatDuration(
                                                entry.film.duration_minutes,
                                            )
                                        }}</span>
                                    </span>
                                    <span
                                        v-for="genre in entry.film.genres"
                                        :key="genre.slug"
                                        class="rounded bg-[var(--surface)] px-2 py-0.5 font-medium"
                                    >
                                        {{ genre.name }}
                                    </span>
                                </div>
                            </div>

                            <div
                                class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
                            >
                                <ShowtimeButton
                                    v-for="showtime in entry.showtimes"
                                    :key="showtime.ulid"
                                    :showtime="showtime"
                                    :href="showtimeShow(showtime.ulid).url"
                                />
                            </div>
                        </div>
                    </div>
                </article>
            </div>

            <EmptyState
                v-else-if="filters.nearest_date"
                title="Belum ada jadwal di tanggal ini"
                description="Belum ada jadwal di tanggal ini. Coba cek tanggal terdekat."
                :action-label="`Lihat Jadwal ${formatDateWib(filters.nearest_date)}`"
                @action="jumpToNearestDate"
            />

            <EmptyState
                v-else
                title="Belum ada jadwal di bioskop ini"
                description="Bioskop ini belum memiliki jadwal penayangan aktif dalam 30 hari ke depan."
                action-label="Lihat Daftar Bioskop Lain"
                :action-href="cinemasIndex()"
            />
        </section>
    </div>
</template>
