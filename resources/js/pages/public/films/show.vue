<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Building2,
    Calendar,
    ChevronRight,
    Clock,
    ExternalLink,
    Film as FilmIcon,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ShowtimeButton from '@/components/catalog/ShowtimeButton.vue';
import ShowtimePicker from '@/components/catalog/ShowtimePicker.vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import SkeletonBlock from '@/components/SkeletonBlock.vue';
import {
    formatAgeRating,
    formatDateWib,
    formatDuration,
} from '@/composables/useFormatters';
import { home } from '@/routes';
import { show as cinemaShow } from '@/routes/cinemas';
import { index as filmsIndex, show as filmShow } from '@/routes/films';
import { show as showtimeShow } from '@/routes/showtimes';
import type {
    CinemaOption,
    FilmDetailItem,
    FilmShowFilters,
    ShowtimeItem,
    StudioType,
} from '@/types/catalog';

const props = defineProps<{
    film: FilmDetailItem;
    showtimes: ShowtimeItem[];
    dates: string[];
    cinemas: CinemaOption[];
    filters: FilmShowFilters;
    server_now: string;
}>();

const posterFailed = ref(false);
const loading = ref(false);
const hasError = ref(false);
const lastQuery = ref<Record<string, string>>({});
const activeFilters = ref<FilmShowFilters>({ ...props.filters });

watch(
    () => props.film.poster_url,
    () => {
        posterFailed.value = false;
    },
);

watch(
    () => props.filters,
    (nextFilters) => {
        activeFilters.value = { ...nextFilters };
    },
);

const hasPoster = computed(
    () => props.film.poster_url !== null && !posterFailed.value,
);

const groupedShowtimes = computed(() => {
    const groups = new Map<
        string,
        { cinemaSlug: string; cinemaName: string; items: ShowtimeItem[] }
    >();

    for (const showtime of props.showtimes) {
        const key = showtime.cinema.slug;
        if (!groups.has(key)) {
            groups.set(key, {
                cinemaSlug: showtime.cinema.slug,
                cinemaName: showtime.cinema.name,
                items: [],
            });
        }
        groups.get(key)?.items.push(showtime);
    }

    return Array.from(groups.values());
});

const hasCinemaOrStudioFilter = computed(
    () =>
        activeFilters.value.cinema !== null ||
        activeFilters.value.studio_type !== null,
);

function reloadShowtimes(query: Record<string, string>): void {
    lastQuery.value = query;
    hasError.value = false;

    router.get(filmShow(props.film.slug, { query }), undefined, {
        only: ['showtimes', 'dates', 'filters', 'server_now'],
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

function buildQuery(
    overrides: Partial<FilmShowFilters>,
): Record<string, string> {
    const nextDate = overrides.date ?? activeFilters.value.date;
    const nextCinema =
        overrides.cinema !== undefined
            ? overrides.cinema
            : activeFilters.value.cinema;
    const nextStudioType =
        overrides.studio_type !== undefined
            ? overrides.studio_type
            : activeFilters.value.studio_type;

    activeFilters.value = {
        ...activeFilters.value,
        date: nextDate,
        cinema: nextCinema,
        studio_type: nextStudioType,
    };

    const query: Record<string, string> = {
        date: nextDate,
    };

    if (nextCinema) {
        query.cinema = nextCinema;
    }
    if (nextStudioType) {
        query.studio_type = nextStudioType;
    }

    return query;
}

function selectDate(date: string): void {
    reloadShowtimes(buildQuery({ date }));
}

function updateCinema(cinema: string | null): void {
    reloadShowtimes(buildQuery({ cinema }));
}

function updateStudioType(studioType: StudioType | null): void {
    reloadShowtimes(buildQuery({ studio_type: studioType }));
}

function resetSecondaryFilters(): void {
    reloadShowtimes(buildQuery({ cinema: null, studio_type: null }));
}

function jumpToNearestDate(): void {
    if (props.filters.nearest_date) {
        reloadShowtimes(buildQuery({ date: props.filters.nearest_date }));
    }
}
</script>

<template>
    <Head :title="film.title">
        <meta
            head-key="description"
            name="description"
            :content="`Jadwal tayang dan sinopsis film ${film.title} di Richie Cinema.`"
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
                :href="filmsIndex()"
                class="inline-flex min-h-11 items-center hover:text-primary"
            >
                Daftar Film
            </Link>
            <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
            <span class="font-semibold text-foreground">{{ film.title }}</span>
        </nav>

        <section
            aria-labelledby="film-detail-heading"
            class="grid gap-6 md:grid-cols-[240px_1fr] lg:grid-cols-[270px_1fr] lg:gap-8"
        >
            <div
                class="mx-auto w-full max-w-[260px] min-w-0 md:mx-0 md:max-w-none"
            >
                <div
                    class="overflow-hidden rounded-2xl border border-border/40 bg-[var(--surface)]"
                >
                    <img
                        v-if="hasPoster"
                        :src="film.poster_url ?? undefined"
                        :alt="`Poster film ${film.title}`"
                        width="400"
                        height="600"
                        fetchpriority="high"
                        class="aspect-[2/3] w-full object-cover"
                        @error="posterFailed = true"
                    />
                    <div
                        v-else
                        class="flex aspect-[2/3] w-full flex-col items-center justify-center gap-2 bg-[var(--primary-soft-bg)] p-5 text-center text-[var(--primary-soft-text)]"
                    >
                        <FilmIcon class="size-10 shrink-0" aria-hidden="true" />
                        <span class="text-sm font-semibold">{{
                            film.title
                        }}</span>
                    </div>
                </div>
            </div>

            <div class="min-w-0 space-y-4">
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        v-if="film.status === 'now_showing'"
                        class="rounded-md bg-[var(--success-bg)] px-2.5 py-1 text-xs font-semibold text-[var(--success-text)]"
                    >
                        Sedang Tayang
                    </span>
                    <span
                        v-else-if="film.status === 'coming_soon'"
                        class="rounded-md bg-[var(--primary-soft-bg)] px-2.5 py-1 text-xs font-semibold text-[var(--primary-soft-text)]"
                    >
                        Akan Tayang
                    </span>

                    <span
                        class="rounded-md bg-[var(--neutral-bg)] px-2.5 py-1 text-xs font-bold text-[var(--neutral-text)]"
                    >
                        {{ formatAgeRating(film.age_rating) }}
                    </span>
                </div>

                <h1
                    id="film-detail-heading"
                    class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                >
                    {{ film.title }}
                </h1>

                <div
                    class="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-muted-foreground"
                >
                    <span class="inline-flex items-center gap-1.5">
                        <Clock class="size-4 shrink-0" aria-hidden="true" />
                        <span>{{ formatDuration(film.duration_minutes) }}</span>
                    </span>

                    <span class="inline-flex items-center gap-1.5">
                        <Calendar class="size-4 shrink-0" aria-hidden="true" />
                        <span
                            >Rilis {{ formatDateWib(film.release_date) }}</span
                        >
                    </span>
                </div>

                <div v-if="film.genres.length > 0" class="flex flex-wrap gap-2">
                    <Link
                        v-for="genre in film.genres"
                        :key="genre.slug"
                        :href="filmsIndex({ query: { genre: genre.slug } })"
                        class="inline-flex min-h-11 items-center rounded-lg border border-border/50 bg-[var(--surface)] px-3 text-xs font-semibold text-foreground transition-colors hover:border-primary hover:text-primary"
                    >
                        {{ genre.name }}
                    </Link>
                </div>

                <div class="space-y-1.5 pt-1">
                    <h2 class="text-sm font-bold text-foreground">Sinopsis</h2>
                    <p
                        class="max-w-prose text-sm leading-relaxed text-muted-foreground sm:text-base"
                    >
                        {{ film.synopsis }}
                    </p>
                </div>

                <div v-if="film.trailer_url" class="pt-1">
                    <a
                        :href="film.trailer_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-border/70 bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:border-primary hover:bg-[var(--surface)]"
                    >
                        <ExternalLink
                            class="size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span>Tonton Trailer</span>
                    </a>
                </div>
            </div>
        </section>

        <section aria-labelledby="film-schedule-heading" class="space-y-5">
            <div>
                <h2
                    id="film-schedule-heading"
                    class="text-xl font-bold tracking-tight text-foreground sm:text-2xl"
                >
                    Jadwal Tayang
                </h2>
                <p class="mt-0.5 text-sm text-muted-foreground">
                    Pilih tanggal dan lokasi bioskop untuk melihat jam tayang
                    dan sisa kursi terkini.
                </p>
            </div>

            <ShowtimePicker
                :dates="dates"
                :selected-date="activeFilters.date"
                :server-now="server_now"
                :cinemas="cinemas"
                :selected-cinema="activeFilters.cinema"
                :selected-studio-type="activeFilters.studio_type"
                :show-cinema-filters="true"
                @select-date="selectDate"
                @update-cinema="updateCinema"
                @update-studio-type="updateStudioType"
                @reset-filters="resetSecondaryFilters"
            />

            <SkeletonBlock v-if="loading" variant="showtime-list" :count="2" />

            <ErrorState
                v-else-if="hasError"
                title="Gagal memuat jadwal"
                description="Terjadi kendala saat memperbarui daftar jadwal. Coba muat ulang."
                @retry="reloadShowtimes(lastQuery)"
            />

            <div v-else-if="groupedShowtimes.length > 0" class="space-y-4">
                <article
                    v-for="group in groupedShowtimes"
                    :key="group.cinemaSlug"
                    class="rounded-2xl border border-border/40 bg-card p-5"
                >
                    <div
                        class="mb-4 flex flex-wrap items-center justify-between gap-2"
                    >
                        <Link
                            :href="
                                cinemaShow(group.cinemaSlug, {
                                    query: { date: filters.date },
                                })
                            "
                            class="inline-flex min-h-11 items-center gap-2 text-base font-bold text-foreground hover:text-primary sm:text-lg"
                        >
                            <Building2
                                class="size-4 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                            <span>{{ group.cinemaName }}</span>
                        </Link>
                    </div>

                    <div
                        class="grid gap-3 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4"
                    >
                        <ShowtimeButton
                            v-for="showtime in group.items"
                            :key="showtime.ulid"
                            :showtime="showtime"
                            :href="showtimeShow(showtime.ulid).url"
                        />
                    </div>
                </article>
            </div>

            <EmptyState
                v-else-if="hasCinemaOrStudioFilter"
                title="Tidak ada jadwal yang cocok dengan filter"
                description="Coba ubah pilihan bioskop atau tipe studio, atau hapus filter yang sedang aktif."
                action-label="Hapus Filter"
                @action="resetSecondaryFilters"
            />

            <EmptyState
                v-else-if="filters.nearest_date"
                title="Belum ada jadwal di tanggal ini"
                description="Belum ada jadwal di tanggal ini. Coba cek tanggal terdekat."
                :action-label="`Lihat Jadwal ${formatDateWib(filters.nearest_date)}`"
                @action="jumpToNearestDate"
            />

            <EmptyState
                v-else
                title="Jadwal tayang belum tersedia"
                description="Film ini belum memiliki jadwal penayangan aktif dalam 30 hari ke depan."
                action-label="Kembali ke Daftar Film"
                :action-href="filmsIndex()"
            />
        </section>
    </div>
</template>
