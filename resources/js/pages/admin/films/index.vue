<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowDownUp, Plus, RotateCcw, Search, Trash2, X } from '@lucide/vue';
import { ref, watch } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SkeletonBlock from '@/components/SkeletonBlock.vue';
import ConfirmDialog from '@/components/admin/ConfirmDialog.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import { useDebouncedSearch } from '@/composables/useDebouncedSearch';
import { formatDateWib, formatDuration } from '@/composables/useFormatters';
import {
    create as filmsCreate,
    destroy as filmsDestroy,
    edit as filmsEdit,
    index as filmsIndex,
    restore as filmsRestore,
} from '@/routes/admin/films';
import type {
    AdminFilmFilters,
    AdminFilmItem,
    AdminPageContext,
    AdminPaginated,
} from '@/types/admin';

const props = defineProps<{
    films: AdminPaginated<AdminFilmItem>;
    filters: AdminFilmFilters;
    admin: AdminPageContext;
}>();

const searchInput = ref(props.filters.q ?? '');
const loading = ref(false);
const hasError = ref(false);
const lastQuery = ref<Record<string, string | number>>({});

const confirmTarget = ref<{
    mode: 'delete' | 'restore';
    film: AdminFilmItem;
} | null>(null);
const actionProcessing = ref(false);

watch(
    () => props.filters.q,
    (next) => {
        searchInput.value = next ?? '';
    },
);

function buildQuery(
    overrides: Partial<AdminFilmFilters> & { page?: number },
): Record<string, string | number> {
    const q = overrides.q !== undefined ? overrides.q : props.filters.q;
    const sort = overrides.sort ?? props.filters.sort;
    const direction = overrides.direction ?? props.filters.direction;
    const perPage = overrides.per_page ?? props.filters.per_page;
    const scope = overrides.scope ?? props.filters.scope;
    const page = overrides.page ?? 1;

    const query: Record<string, string | number> = {};

    if (q && q.trim().length >= 2) {
        query.q = q.trim();
    }
    if (sort !== 'release_date') {
        query.sort = sort;
    }
    if (direction !== 'desc') {
        query.direction = direction;
    }
    if (perPage !== 20) {
        query.per_page = perPage;
    }
    if (scope !== 'active') {
        query.scope = scope;
    }
    if (page > 1) {
        query.page = page;
    }

    return query;
}

function visit(query: Record<string, string | number>): void {
    lastQuery.value = query;
    hasError.value = false;

    router.get(filmsIndex({ query }), undefined, {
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
    visit({});
}

function toggleSort(column: AdminFilmFilters['sort']): void {
    const nextDirection =
        props.filters.sort === column && props.filters.direction === 'asc'
            ? 'desc'
            : 'asc';
    visit(buildQuery({ sort: column, direction: nextDirection, page: 1 }));
}

function ariaSortFor(
    column: AdminFilmFilters['sort'],
): 'ascending' | 'descending' | 'none' {
    if (props.filters.sort !== column) {
        return 'none';
    }

    return props.filters.direction === 'asc' ? 'ascending' : 'descending';
}

function openConfirm(mode: 'delete' | 'restore', film: AdminFilmItem): void {
    confirmTarget.value = { mode, film };
}

function executeConfirm(): void {
    const target = confirmTarget.value;
    if (!target) {
        return;
    }

    actionProcessing.value = true;

    const options = {
        preserveScroll: true,
        onFinish: () => {
            actionProcessing.value = false;
            confirmTarget.value = null;
        },
    };

    if (target.mode === 'delete') {
        router.delete(filmsDestroy(target.film.slug), options);
    } else {
        router.post(filmsRestore(target.film.slug), undefined, options);
    }
}
</script>

<template>
    <Head title="Daftar Film" />

    <div class="space-y-5">
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1
                    class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                >
                    Daftar Film
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Kelola judul film, genre, poster, dan durasi tayang di
                    katalog.
                </p>
            </div>

            <Link
                v-if="admin.can_manage_films"
                :href="filmsCreate()"
                class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
            >
                <Plus class="size-4" aria-hidden="true" />
                <span>Tambah Film</span>
            </Link>
        </div>

        <!-- Scope Tabs + Filters -->
        <div
            class="space-y-3 rounded-2xl border border-border/40 bg-[var(--surface)] p-4"
        >
            <div
                v-if="admin.can_manage_films"
                class="flex flex-wrap gap-2"
                role="tablist"
                aria-label="Filter status arsip film"
            >
                <button
                    type="button"
                    role="tab"
                    :aria-selected="filters.scope === 'active'"
                    :class="
                        filters.scope === 'active'
                            ? 'inline-flex min-h-11 items-center rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground'
                            : 'inline-flex min-h-11 items-center rounded-lg border border-border/50 bg-background px-4 text-sm font-medium text-foreground hover:bg-background/80'
                    "
                    @click="visit(buildQuery({ scope: 'active', page: 1 }))"
                >
                    Film Aktif
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="filters.scope === 'trashed'"
                    :class="
                        filters.scope === 'trashed'
                            ? 'inline-flex min-h-11 items-center rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground'
                            : 'inline-flex min-h-11 items-center rounded-lg border border-border/50 bg-background px-4 text-sm font-medium text-foreground hover:bg-background/80'
                    "
                    @click="visit(buildQuery({ scope: 'trashed', page: 1 }))"
                >
                    Arsip Terhapus
                </button>
            </div>

            <form
                role="search"
                class="flex flex-col gap-3 md:flex-row md:items-end"
                @submit.prevent="submitSearch"
            >
                <div class="min-w-0 flex-1 space-y-1">
                    <label
                        for="admin-film-search"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Cari judul film
                    </label>
                    <div class="relative flex items-center">
                        <Search
                            class="pointer-events-none absolute left-3 size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <input
                            id="admin-film-search"
                            :value="searchInput"
                            type="search"
                            maxlength="60"
                            placeholder="Ketik minimal 2 huruf..."
                            class="min-h-11 w-full rounded-lg border border-border/60 bg-background pr-10 pl-9 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary"
                            @input="onSearchInput"
                        />
                        <button
                            v-if="searchInput"
                            type="button"
                            aria-label="Hapus pencarian"
                            class="absolute right-1 inline-flex min-h-9 min-w-9 items-center justify-center rounded-md text-muted-foreground hover:text-foreground"
                            @click="resetFilters"
                        >
                            <X class="size-4" aria-hidden="true" />
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-2 sm:flex sm:items-end">
                    <div class="space-y-1">
                        <label
                            for="admin-film-sort"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Urutkan
                        </label>
                        <select
                            id="admin-film-sort"
                            :value="filters.sort"
                            class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground"
                            @change="
                                visit(
                                    buildQuery({
                                        sort: (
                                            $event.target as HTMLSelectElement
                                        ).value as AdminFilmFilters['sort'],
                                        page: 1,
                                    }),
                                )
                            "
                        >
                            <option value="release_date">Tanggal rilis</option>
                            <option value="title">Judul</option>
                            <option value="duration_minutes">Durasi</option>
                        </select>
                    </div>

                    <div class="space-y-1">
                        <label
                            for="admin-film-per-page"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Per halaman
                        </label>
                        <select
                            id="admin-film-per-page"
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

                    <button
                        v-if="
                            filters.q ||
                            filters.sort !== 'release_date' ||
                            filters.direction !== 'desc'
                        "
                        type="button"
                        class="col-span-2 inline-flex min-h-11 items-center justify-center rounded-lg border border-border/60 bg-background px-3.5 text-sm font-semibold text-foreground hover:bg-background/80 sm:col-span-1"
                        @click="resetFilters"
                    >
                        Reset
                    </button>
                </div>
            </form>
        </div>

        <SkeletonBlock v-if="loading" variant="showtime-list" :count="5" />

        <ErrorState
            v-else-if="hasError"
            title="Gagal memuat daftar film"
            description="Terjadi kendala saat memuat data film. Coba muat ulang daftar sekarang."
            @retry="visit(lastQuery)"
        />

        <template v-else-if="films.data.length > 0">
            <!-- Mobile Card Stack -->
            <div class="space-y-3 md:hidden">
                <article
                    v-for="film in films.data"
                    :key="film.slug"
                    class="rounded-2xl border border-border/40 bg-background p-4"
                >
                    <div class="flex gap-3">
                        <img
                            v-if="film.poster_url"
                            :src="film.poster_url"
                            :alt="`Poster ${film.title}`"
                            width="56"
                            height="84"
                            class="h-[84px] w-14 shrink-0 rounded-lg border border-border/30 object-cover"
                        />
                        <div class="min-w-0 flex-1 space-y-1">
                            <div
                                class="flex flex-wrap items-start justify-between gap-2"
                            >
                                <h2 class="text-base font-bold text-foreground">
                                    {{ film.title }}
                                </h2>
                                <StatusBadge
                                    :variant="
                                        film.is_deleted ? 'deleted' : 'active'
                                    "
                                    :label="
                                        film.is_deleted ? 'Dihapus' : 'Aktif'
                                    "
                                />
                            </div>
                            <p class="text-xs text-muted-foreground">
                                {{ film.age_rating }},
                                {{ formatDuration(film.duration_minutes) }},
                                {{ formatDateWib(film.release_date) }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ film.genres.map((g) => g.name).join(', ') }}
                            </p>
                            <p class="text-xs font-semibold tabular-nums">
                                Jadwal mendatang:
                                {{ film.upcoming_showtimes_count ?? 0 }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="admin.can_manage_films"
                        class="mt-3 flex flex-wrap gap-2 border-t border-border/30 pt-3"
                    >
                        <template v-if="!film.is_deleted">
                            <Link
                                :href="filmsEdit(film.slug)"
                                class="inline-flex min-h-11 flex-1 items-center justify-center rounded-lg border border-border/60 bg-background px-3 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
                            >
                                Ubah
                            </Link>
                            <button
                                type="button"
                                class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-lg border border-[var(--danger)]/40 bg-[var(--danger-bg)] px-3 text-sm font-semibold text-[var(--danger-text)]"
                                @click="openConfirm('delete', film)"
                            >
                                <Trash2 class="size-4" aria-hidden="true" />
                                <span>Hapus</span>
                            </button>
                        </template>
                        <button
                            v-else
                            type="button"
                            class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-lg bg-primary px-3 text-sm font-semibold text-primary-foreground"
                            @click="openConfirm('restore', film)"
                        >
                            <RotateCcw class="size-4" aria-hidden="true" />
                            <span>Pulihkan</span>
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
                        Daftar film Richie Cinema
                    </caption>
                    <thead>
                        <tr
                            class="border-b border-border/40 bg-[var(--surface)] text-xs font-semibold text-muted-foreground"
                        >
                            <th
                                scope="col"
                                :aria-sort="ariaSortFor('title')"
                                class="px-4 py-3"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-foreground hover:text-primary"
                                    @click="toggleSort('title')"
                                >
                                    <span>Film</span>
                                    <ArrowDownUp
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3">Genre</th>
                            <th
                                scope="col"
                                :aria-sort="ariaSortFor('duration_minutes')"
                                class="px-4 py-3"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-foreground hover:text-primary"
                                    @click="toggleSort('duration_minutes')"
                                >
                                    <span>Durasi</span>
                                    <ArrowDownUp
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th
                                scope="col"
                                :aria-sort="ariaSortFor('release_date')"
                                class="px-4 py-3"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-foreground hover:text-primary"
                                    @click="toggleSort('release_date')"
                                >
                                    <span>Rilis</span>
                                    <ArrowDownUp
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3">Jadwal</th>
                            <th scope="col" class="px-4 py-3">Status</th>
                            <th
                                v-if="admin.can_manage_films"
                                scope="col"
                                class="px-4 py-3 text-right"
                            >
                                Aksi
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/30">
                        <tr
                            v-for="film in films.data"
                            :key="film.slug"
                            class="hover:bg-[var(--surface)]/50"
                        >
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <img
                                        v-if="film.poster_url"
                                        :src="film.poster_url"
                                        :alt="`Poster ${film.title}`"
                                        width="40"
                                        height="60"
                                        class="h-[60px] w-10 shrink-0 rounded border border-border/30 object-cover"
                                    />
                                    <div class="min-w-0">
                                        <p class="font-bold text-foreground">
                                            {{ film.title }}
                                        </p>
                                        <p
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ film.age_rating }} ·
                                            {{ film.slug }}
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-muted-foreground">
                                {{ film.genres.map((g) => g.name).join(', ') }}
                            </td>
                            <td
                                class="px-4 py-3 whitespace-nowrap tabular-nums"
                            >
                                {{ formatDuration(film.duration_minutes) }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                {{ formatDateWib(film.release_date) }}
                            </td>
                            <td class="px-4 py-3 tabular-nums">
                                {{ film.upcoming_showtimes_count ?? 0 }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <StatusBadge
                                    :variant="
                                        film.is_deleted ? 'deleted' : 'active'
                                    "
                                    :label="
                                        film.is_deleted ? 'Dihapus' : 'Aktif'
                                    "
                                />
                            </td>
                            <td
                                v-if="admin.can_manage_films"
                                class="px-4 py-3 text-right whitespace-nowrap"
                            >
                                <div class="inline-flex items-center gap-2">
                                    <template v-if="!film.is_deleted">
                                        <Link
                                            :href="filmsEdit(film.slug)"
                                            class="inline-flex min-h-11 items-center rounded-lg border border-border/60 bg-background px-3 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
                                        >
                                            Ubah
                                        </Link>
                                        <button
                                            type="button"
                                            class="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-[var(--danger)]/40 bg-[var(--danger-bg)] px-3 text-sm font-semibold text-[var(--danger-text)] hover:opacity-90"
                                            @click="openConfirm('delete', film)"
                                        >
                                            <Trash2
                                                class="size-4"
                                                aria-hidden="true"
                                            />
                                            <span>Hapus</span>
                                        </button>
                                    </template>
                                    <button
                                        v-else
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 rounded-lg bg-primary px-3 text-sm font-semibold text-primary-foreground hover:bg-[var(--primary-hover)]"
                                        @click="openConfirm('restore', film)"
                                    >
                                        <RotateCcw
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                        <span>Pulihkan</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar
                :meta="films.meta"
                @change="(page) => visit(buildQuery({ page }))"
            />
        </template>

        <EmptyState
            v-else
            :title="
                filters.scope === 'trashed'
                    ? 'Belum ada film yang dihapus'
                    : 'Belum ada film yang cocok'
            "
            :description="
                filters.q
                    ? 'Tidak ada film yang cocok dengan kata kunci pencarian kamu.'
                    : filters.scope === 'trashed'
                      ? 'Film yang kamu hapus sementara akan muncul di sini.'
                      : 'Tambahkan film pertama agar tampil di katalog Richie Cinema.'
            "
            :action-label="
                filters.q
                    ? 'Hapus Filter'
                    : admin.can_manage_films && filters.scope === 'active'
                      ? 'Tambah Film'
                      : undefined
            "
            :action-href="
                !filters.q &&
                admin.can_manage_films &&
                filters.scope === 'active'
                    ? filmsCreate()
                    : undefined
            "
            @action="resetFilters"
        />

        <ConfirmDialog
            :open="confirmTarget !== null"
            :title="
                confirmTarget?.mode === 'delete'
                    ? 'Hapus Film?'
                    : 'Pulihkan Film?'
            "
            :description="
                confirmTarget?.mode === 'delete'
                    ? `Film '${confirmTarget.film.title}' akan disembunyikan dari katalog publik dan pilihan jadwal baru.`
                    : `Film '${confirmTarget?.film.title}' akan ditampilkan kembali di katalog publik.`
            "
            :confirm-label="
                confirmTarget?.mode === 'delete'
                    ? 'Hapus Film'
                    : 'Pulihkan Film'
            "
            :danger="confirmTarget?.mode === 'delete'"
            :processing="actionProcessing"
            @update:open="(open) => !open && (confirmTarget = null)"
            @confirm="executeConfirm"
        />
    </div>
</template>
