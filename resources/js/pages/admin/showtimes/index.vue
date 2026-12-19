<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowDownUp,
    Lock,
    Pencil,
    Plus,
    Search,
    Trash2,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SkeletonBlock from '@/components/SkeletonBlock.vue';
import ConfirmDialog from '@/components/admin/ConfirmDialog.vue';
import { useDebouncedSearch } from '@/composables/useDebouncedSearch';
import {
    formatDateWib,
    formatRupiah,
    formatStudioType,
    formatTimeWib,
} from '@/composables/useFormatters';
import {
    create as showtimesCreate,
    destroy as showtimesDestroy,
    edit as showtimesEdit,
    index as showtimesIndex,
} from '@/routes/admin/showtimes';
import type {
    AdminCinemaOption,
    AdminPageContext,
    AdminPaginated,
    AdminShowtimeFilterFilmOption,
    AdminShowtimeFilters,
    AdminShowtimeFilterStudioOption,
    AdminShowtimeItem,
} from '@/types/admin';

const props = defineProps<{
    showtimes: AdminPaginated<AdminShowtimeItem>;
    filters: AdminShowtimeFilters;
    cinemas: AdminCinemaOption[];
    studios: AdminShowtimeFilterStudioOption[];
    films: AdminShowtimeFilterFilmOption[];
    admin: AdminPageContext;
}>();

const searchInput = ref(props.filters.q ?? '');
const dateInput = ref(props.filters.date ?? '');
const localFilters = ref<AdminShowtimeFilters>({ ...props.filters });
const loading = ref(false);
const hasError = ref(false);
const lastQuery = ref<Record<string, string | number>>({});

const deleteTarget = ref<AdminShowtimeItem | null>(null);
const actionProcessing = ref(false);

const hasActiveFilters = computed(
    () =>
        Boolean(props.filters.q) ||
        Boolean(props.filters.cinema) ||
        Boolean(props.filters.studio) ||
        Boolean(props.filters.film) ||
        Boolean(props.filters.date) ||
        props.filters.period !== 'all',
);

const availableStudios = computed(() => {
    if (!props.filters.cinema) {
        return props.studios;
    }

    return props.studios.filter(
        (studio) => studio.cinema_slug === props.filters.cinema,
    );
});

watch(
    () => props.filters,
    (next) => {
        localFilters.value = { ...next };
        searchInput.value = next.q ?? '';
        dateInput.value = next.date ?? '';
    },
);

function buildQuery(
    overrides: Partial<AdminShowtimeFilters> & { page?: number },
): Record<string, string | number> {
    const merged: AdminShowtimeFilters = {
        ...localFilters.value,
        ...(overrides.q !== undefined ? { q: overrides.q } : {}),
        ...(overrides.cinema !== undefined ? { cinema: overrides.cinema } : {}),
        ...(overrides.studio !== undefined ? { studio: overrides.studio } : {}),
        ...(overrides.film !== undefined ? { film: overrides.film } : {}),
        ...(overrides.date !== undefined ? { date: overrides.date } : {}),
        ...(overrides.period !== undefined ? { period: overrides.period } : {}),
        ...(overrides.sort !== undefined ? { sort: overrides.sort } : {}),
        ...(overrides.direction !== undefined
            ? { direction: overrides.direction }
            : {}),
        ...(overrides.per_page !== undefined
            ? { per_page: overrides.per_page }
            : {}),
    };
    localFilters.value = merged;

    const q = merged.q;
    const cinema = merged.cinema;
    const studio = merged.studio;
    const film = merged.film;
    const date = merged.date;
    const period = merged.period;
    const sort = merged.sort;
    const direction = merged.direction;
    const perPage = merged.per_page;
    const page = overrides.page ?? 1;

    const query: Record<string, string | number> = {};

    if (q && q.trim().length >= 2) {
        query.q = q.trim();
    }
    if (cinema) {
        query.cinema = cinema;
    }
    if (studio) {
        query.studio = studio;
    }
    if (film) {
        query.film = film;
    }
    if (date) {
        query.date = date;
    }
    if (period !== 'all') {
        query.period = period;
    }
    if (sort !== 'starts_at') {
        query.sort = sort;
    }
    if (direction !== 'asc') {
        query.direction = direction;
    }
    if (perPage !== 20) {
        query.per_page = perPage;
    }
    if (page > 1) {
        query.page = page;
    }

    return query;
}

function visit(query: Record<string, string | number>): void {
    cancel();
    lastQuery.value = query;
    hasError.value = false;

    router.get(showtimesIndex({ query }), undefined, {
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

const { schedule, cancel } = useDebouncedSearch((value) => {
    const trimmed = value.trim();
    if (trimmed === '' || trimmed.length >= 2) {
        visit(buildQuery({ q: trimmed || null, page: 1 }));
    }
}, 300);

function onSearchInput(event: Event): void {
    const value = (event.target as HTMLInputElement).value;
    searchInput.value = value;
    schedule(value);
}

function submitSearch(): void {
    cancel();
    const trimmed = searchInput.value.trim();
    visit(buildQuery({ q: trimmed.length >= 2 ? trimmed : null, page: 1 }));
}

function resetFilters(): void {
    cancel();
    searchInput.value = '';
    dateInput.value = '';
    localFilters.value = {
        q: null,
        cinema: null,
        studio: null,
        film: null,
        date: null,
        period: 'all',
        sort: 'starts_at',
        direction: 'asc',
        per_page: 20,
    };
    visit({});
}

function onDateChange(event: Event): void {
    const value = (event.target as HTMLInputElement).value;
    dateInput.value = value;
    visit(buildQuery({ date: value || null, page: 1 }));
}

function toggleSort(column: AdminShowtimeFilters['sort']): void {
    const nextDirection =
        localFilters.value.sort === column &&
        localFilters.value.direction === 'asc'
            ? 'desc'
            : 'asc';
    visit(buildQuery({ sort: column, direction: nextDirection, page: 1 }));
}

function ariaSortFor(
    column: AdminShowtimeFilters['sort'],
): 'ascending' | 'descending' | 'none' {
    if (props.filters.sort !== column) {
        return 'none';
    }

    return props.filters.direction === 'asc' ? 'ascending' : 'descending';
}

function executeDelete(): void {
    const target = deleteTarget.value;
    if (!target) {
        return;
    }

    actionProcessing.value = true;
    router.delete(showtimesDestroy(target.ulid), {
        preserveScroll: true,
        onFinish: () => {
            actionProcessing.value = false;
            deleteTarget.value = null;
        },
    });
}
</script>

<template>
    <Head title="Daftar Jadwal" />

    <div class="space-y-5">
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1
                    class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                >
                    Daftar Jadwal
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Atur jadwal tayang film per studio, jeda pembersihan, dan
                    harga per kursi.
                </p>
            </div>

            <Link
                :href="showtimesCreate()"
                class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
            >
                <Plus class="size-4" aria-hidden="true" />
                <span>Tambah Jadwal</span>
            </Link>
        </div>

        <form
            role="search"
            class="space-y-3 rounded-2xl border border-border/40 bg-[var(--surface)] p-4"
            @submit.prevent="submitSearch"
        >
            <div class="flex flex-col gap-3 lg:flex-row lg:items-end">
                <div class="min-w-0 flex-1 space-y-1">
                    <label
                        for="admin-showtime-search"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Cari film atau studio
                    </label>
                    <div class="relative flex items-center">
                        <Search
                            class="pointer-events-none absolute left-3 size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <input
                            id="admin-showtime-search"
                            :value="searchInput"
                            type="search"
                            maxlength="60"
                            placeholder="Ketik minimal 2 huruf..."
                            class="min-h-11 w-full rounded-lg border border-border/60 bg-background pr-10 pl-9 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary"
                            @input="onSearchInput"
                        />
                        <button
                            v-if="hasActiveFilters || searchInput"
                            type="button"
                            aria-label="Hapus pencarian dan filter"
                            class="absolute right-1 inline-flex min-h-9 min-w-9 items-center justify-center rounded-md text-muted-foreground hover:text-foreground"
                            @click="resetFilters"
                        >
                            <X class="size-4" aria-hidden="true" />
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-2 sm:grid-cols-3 lg:flex">
                    <div class="space-y-1">
                        <label
                            for="admin-showtime-date"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Tanggal (WIB)
                        </label>
                        <input
                            id="admin-showtime-date"
                            type="date"
                            :value="dateInput"
                            class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground tabular-nums"
                            @change="onDateChange"
                        />
                    </div>

                    <div class="space-y-1">
                        <label
                            for="admin-showtime-period"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Periode
                        </label>
                        <select
                            id="admin-showtime-period"
                            :value="filters.period"
                            class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground"
                            @change="
                                visit(
                                    buildQuery({
                                        period: (
                                            $event.target as HTMLSelectElement
                                        )
                                            .value as AdminShowtimeFilters['period'],
                                        page: 1,
                                    }),
                                )
                            "
                        >
                            <option value="all">Semua</option>
                            <option value="upcoming">Mendatang</option>
                            <option value="past">Sudah Lewat</option>
                        </select>
                    </div>

                    <div class="space-y-1">
                        <label
                            for="admin-showtime-per-page"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Per halaman
                        </label>
                        <select
                            id="admin-showtime-per-page"
                            :value="filters.per_page"
                            class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground tabular-nums"
                            @change="
                                visit(
                                    buildQuery({
                                        per_page: Number(
                                            ($event.target as HTMLSelectElement)
                                                .value,
                                        ),
                                        page: 1,
                                    }),
                                )
                            "
                        >
                            <option :value="10">10</option>
                            <option :value="20">20</option>
                            <option :value="50">50</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                <div v-if="cinemas.length > 0" class="space-y-1">
                    <label
                        for="admin-showtime-cinema"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Bioskop
                    </label>
                    <select
                        id="admin-showtime-cinema"
                        :value="filters.cinema ?? ''"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground"
                        @change="
                            visit(
                                buildQuery({
                                    cinema:
                                        ($event.target as HTMLSelectElement)
                                            .value || null,
                                    studio: null,
                                    page: 1,
                                }),
                            )
                        "
                    >
                        <option value="">Semua Bioskop</option>
                        <option
                            v-for="cinema in cinemas"
                            :key="cinema.slug"
                            :value="cinema.slug"
                        >
                            {{ cinema.name }}
                        </option>
                    </select>
                </div>

                <div class="space-y-1">
                    <label
                        for="admin-showtime-studio"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Studio
                    </label>
                    <select
                        id="admin-showtime-studio"
                        :value="filters.studio ?? ''"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground"
                        @change="
                            visit(
                                buildQuery({
                                    studio:
                                        ($event.target as HTMLSelectElement)
                                            .value || null,
                                    page: 1,
                                }),
                            )
                        "
                    >
                        <option value="">Semua Studio</option>
                        <option
                            v-for="studio in availableStudios"
                            :key="studio.ulid"
                            :value="studio.ulid"
                        >
                            {{
                                cinemas.length > 0
                                    ? `${studio.cinema_name}, ${studio.name}`
                                    : studio.name
                            }}
                        </option>
                    </select>
                </div>

                <div class="space-y-1">
                    <label
                        for="admin-showtime-film"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Film
                    </label>
                    <select
                        id="admin-showtime-film"
                        :value="filters.film ?? ''"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground"
                        @change="
                            visit(
                                buildQuery({
                                    film:
                                        ($event.target as HTMLSelectElement)
                                            .value || null,
                                    page: 1,
                                }),
                            )
                        "
                    >
                        <option value="">Semua Film</option>
                        <option
                            v-for="film in films"
                            :key="film.slug"
                            :value="film.slug"
                        >
                            {{ film.title }}
                        </option>
                    </select>
                </div>
            </div>
        </form>

        <SkeletonBlock v-if="loading" variant="cinema-list" :count="4" />

        <ErrorState
            v-else-if="hasError"
            title="Gagal memuat daftar jadwal"
            description="Terjadi kendala saat memuat data jadwal. Coba muat ulang sekarang."
            @retry="visit(lastQuery)"
        />

        <template v-else-if="showtimes.data.length > 0">
            <!-- Mobile Card Stack -->
            <div class="space-y-3 md:hidden">
                <article
                    v-for="item in showtimes.data"
                    :key="item.ulid"
                    class="space-y-3 rounded-2xl border border-border/40 bg-background p-4"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <h2 class="text-base font-bold text-foreground">
                                {{ item.film?.title ?? 'Film dihapus' }}
                            </h2>
                            <p class="mt-0.5 text-xs text-muted-foreground">
                                {{ item.studio?.name ?? '-' }}
                                <template v-if="item.studio">
                                    ({{ formatStudioType(item.studio.type) }})
                                </template>
                                <template v-if="item.cinema">
                                    , {{ item.cinema.name }}
                                </template>
                            </p>
                        </div>
                        <span
                            v-if="(item.active_bookings_count ?? 0) > 0"
                            class="inline-flex shrink-0 items-center gap-1 rounded-md bg-[var(--warning-bg)] px-2 py-1 text-xs font-semibold text-[var(--warning-text)] tabular-nums"
                        >
                            <Lock class="size-3.5" aria-hidden="true" />
                            <span>{{ item.active_bookings_count }} aktif</span>
                        </span>
                    </div>

                    <div
                        class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-foreground tabular-nums"
                    >
                        <span>
                            {{ formatDateWib(item.starts_at) }}
                        </span>
                        <span class="font-semibold">
                            {{ formatTimeWib(item.starts_at) }} sampai
                            {{ formatTimeWib(item.ends_at) }}
                        </span>
                        <span class="font-bold text-primary">
                            {{ formatRupiah(item.price_per_seat) }}
                        </span>
                    </div>

                    <div
                        class="flex flex-wrap gap-2 border-t border-border/30 pt-3"
                    >
                        <Link
                            :href="showtimesEdit(item.ulid)"
                            class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-lg border border-border/60 bg-background px-3 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
                        >
                            <Pencil class="size-4" aria-hidden="true" />
                            <span>Ubah</span>
                        </Link>
                        <button
                            type="button"
                            class="inline-flex min-h-11 min-w-11 items-center justify-center gap-1.5 rounded-lg border border-[var(--danger)]/40 bg-[var(--danger-bg)] px-3 text-sm font-semibold text-[var(--danger-text)]"
                            :aria-label="`Hapus jadwal ${item.film?.title ?? ''}`"
                            @click="deleteTarget = item"
                        >
                            <Trash2 class="size-4" aria-hidden="true" />
                            <span>Hapus</span>
                        </button>
                    </div>
                </article>
            </div>

            <!-- Desktop Table -->
            <div
                class="hidden overflow-x-auto rounded-2xl border border-border/40 bg-background md:block"
            >
                <table class="w-full border-collapse text-left text-sm">
                    <caption class="sr-only">
                        Daftar jadwal tayang bioskop Richie Cinema
                    </caption>
                    <thead>
                        <tr
                            class="border-b border-border/40 bg-[var(--surface)] text-xs font-semibold text-muted-foreground"
                        >
                            <th
                                scope="col"
                                :aria-sort="ariaSortFor('starts_at')"
                                class="px-4 py-3"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-foreground hover:text-primary"
                                    @click="toggleSort('starts_at')"
                                >
                                    <span>Waktu Tayang (WIB)</span>
                                    <ArrowDownUp
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3">Film</th>
                            <th scope="col" class="px-4 py-3">
                                Studio & Bioskop
                            </th>
                            <th
                                scope="col"
                                :aria-sort="ariaSortFor('price_per_seat')"
                                class="px-4 py-3"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-foreground hover:text-primary"
                                    @click="toggleSort('price_per_seat')"
                                >
                                    <span>Harga</span>
                                    <ArrowDownUp
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3">Pesanan Aktif</th>
                            <th scope="col" class="px-4 py-3 text-right">
                                Aksi
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/30">
                        <tr
                            v-for="item in showtimes.data"
                            :key="item.ulid"
                            class="hover:bg-[var(--surface)]/50"
                        >
                            <td
                                class="px-4 py-3 whitespace-nowrap tabular-nums"
                            >
                                <p class="font-bold text-foreground">
                                    {{ formatDateWib(item.starts_at) }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ formatTimeWib(item.starts_at) }} sampai
                                    {{ formatTimeWib(item.ends_at) }}
                                </p>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-bold text-foreground">
                                    {{ item.film?.title ?? 'Film dihapus' }}
                                </p>
                                <p
                                    v-if="item.film"
                                    class="text-xs text-muted-foreground tabular-nums"
                                >
                                    {{ item.film.duration_minutes }} menit,
                                    {{ item.film.age_rating }}
                                    <template v-if="item.film.is_deleted">
                                        (Film dihapus)
                                    </template>
                                </p>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-semibold text-foreground">
                                    {{ item.studio?.name ?? '-' }}
                                    <span
                                        v-if="item.studio"
                                        class="ml-1 inline-flex items-center rounded-md bg-[var(--primary-soft-bg)] px-2 py-0.5 text-xs font-semibold text-[var(--primary-soft-text)]"
                                    >
                                        {{ formatStudioType(item.studio.type) }}
                                    </span>
                                </p>
                                <p
                                    v-if="item.cinema"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ item.cinema.name }}
                                </p>
                            </td>
                            <td
                                class="px-4 py-3 font-semibold whitespace-nowrap tabular-nums"
                            >
                                {{ formatRupiah(item.price_per_seat) }}
                            </td>
                            <td
                                class="px-4 py-3 whitespace-nowrap tabular-nums"
                            >
                                <span
                                    v-if="(item.active_bookings_count ?? 0) > 0"
                                    class="inline-flex items-center gap-1 rounded-md bg-[var(--warning-bg)] px-2 py-1 text-xs font-semibold text-[var(--warning-text)]"
                                >
                                    <Lock class="size-3.5" aria-hidden="true" />
                                    <span>
                                        {{ item.active_bookings_count }} aktif
                                    </span>
                                </span>
                                <span
                                    v-else
                                    class="text-xs text-muted-foreground"
                                >
                                    Belum ada
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-2">
                                    <Link
                                        :href="showtimesEdit(item.ulid)"
                                        class="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-border/60 bg-background px-3 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
                                    >
                                        <Pencil
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                        <span>Ubah</span>
                                    </Link>
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-[var(--danger)]/40 bg-[var(--danger-bg)] px-3 text-sm font-semibold text-[var(--danger-text)] hover:opacity-90"
                                        @click="deleteTarget = item"
                                    >
                                        <Trash2
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                        <span>Hapus</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar
                :meta="showtimes.meta"
                @change="(page) => visit(buildQuery({ page }))"
            />
        </template>

        <EmptyState
            v-else
            :title="
                hasActiveFilters
                    ? 'Tidak ada jadwal yang cocok'
                    : 'Belum ada jadwal'
            "
            :description="
                hasActiveFilters
                    ? 'Coba ubah kata kunci, tanggal, atau filter pencarian kamu.'
                    : 'Tambahkan jadwal pertama agar film bisa dipesan oleh pengunjung.'
            "
            :action-label="hasActiveFilters ? 'Hapus Filter' : undefined"
            @action="resetFilters"
        />

        <ConfirmDialog
            :open="deleteTarget !== null"
            title="Hapus Jadwal?"
            :description="
                (deleteTarget?.active_bookings_count ?? 0) > 0
                    ? `Jadwal '${deleteTarget?.film?.title ?? ''}' memiliki ${deleteTarget?.active_bookings_count} pesanan aktif sehingga penghapusan akan ditolak oleh server.`
                    : `Jadwal '${deleteTarget?.film?.title ?? ''}' pada ${deleteTarget ? `${formatDateWib(deleteTarget.starts_at)}, ${formatTimeWib(deleteTarget.starts_at)}` : ''} akan dihapus dari daftar tayang.`
            "
            confirm-label="Hapus Jadwal"
            danger
            :processing="actionProcessing"
            @update:open="(open) => !open && (deleteTarget = null)"
            @confirm="executeDelete"
        />
    </div>
</template>
