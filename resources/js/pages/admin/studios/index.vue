<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowDownUp, Grid2x2, Plus, Search, Trash2, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SkeletonBlock from '@/components/SkeletonBlock.vue';
import ConfirmDialog from '@/components/admin/ConfirmDialog.vue';
import { useDebouncedSearch } from '@/composables/useDebouncedSearch';
import { formatStudioType } from '@/composables/useFormatters';
import {
    create as studiosCreate,
    destroy as studiosDestroy,
    edit as studiosEdit,
    index as studiosIndex,
} from '@/routes/admin/studios';
import { edit as studioLayoutEdit } from '@/routes/admin/studios/layout';
import type {
    AdminCinemaOption,
    AdminPageContext,
    AdminPaginated,
    AdminStudioFilters,
    AdminStudioItem,
} from '@/types/admin';
import type { StudioType } from '@/types/catalog';

const props = defineProps<{
    studios: AdminPaginated<AdminStudioItem>;
    filters: AdminStudioFilters;
    cinemas: AdminCinemaOption[];
    studio_types: StudioType[];
    admin: AdminPageContext;
}>();

const searchInput = ref(props.filters.q ?? '');
const loading = ref(false);
const hasError = ref(false);
const lastQuery = ref<Record<string, string | number>>({});

const deleteTarget = ref<AdminStudioItem | null>(null);
const actionProcessing = ref(false);

const hasActiveFilters = computed(
    () =>
        Boolean(props.filters.q) ||
        Boolean(props.filters.cinema) ||
        Boolean(props.filters.type),
);

watch(
    () => props.filters.q,
    (next) => {
        searchInput.value = next ?? '';
    },
);

function buildQuery(
    overrides: Partial<AdminStudioFilters> & { page?: number },
): Record<string, string | number> {
    const q = overrides.q !== undefined ? overrides.q : props.filters.q;
    const cinema =
        overrides.cinema !== undefined
            ? overrides.cinema
            : props.filters.cinema;
    const type =
        overrides.type !== undefined ? overrides.type : props.filters.type;
    const sort = overrides.sort ?? props.filters.sort;
    const direction = overrides.direction ?? props.filters.direction;
    const perPage = overrides.per_page ?? props.filters.per_page;
    const page = overrides.page ?? 1;

    const query: Record<string, string | number> = {};

    if (q && q.trim().length >= 2) {
        query.q = q.trim();
    }
    if (cinema) {
        query.cinema = cinema;
    }
    if (type) {
        query.type = type;
    }
    if (sort !== 'name') {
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

    router.get(studiosIndex({ query }), undefined, {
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

function toggleSort(column: AdminStudioFilters['sort']): void {
    const nextDirection =
        props.filters.sort === column && props.filters.direction === 'asc'
            ? 'desc'
            : 'asc';
    visit(buildQuery({ sort: column, direction: nextDirection, page: 1 }));
}

function ariaSortFor(
    column: AdminStudioFilters['sort'],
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
    router.delete(studiosDestroy(target.ulid), {
        preserveScroll: true,
        onFinish: () => {
            actionProcessing.value = false;
            deleteTarget.value = null;
        },
    });
}
</script>

<template>
    <Head title="Daftar Studio" />

    <div class="space-y-5">
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1
                    class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                >
                    Daftar Studio
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Kelola studio, tipe ruang tayang, dan tata letak kursi.
                </p>
            </div>

            <Link
                :href="studiosCreate()"
                class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
            >
                <Plus class="size-4" aria-hidden="true" />
                <span>Tambah Studio</span>
            </Link>
        </div>

        <form
            role="search"
            class="flex flex-col gap-3 rounded-2xl border border-border/40 bg-[var(--surface)] p-4 lg:flex-row lg:items-end"
            @submit.prevent="submitSearch"
        >
            <div class="min-w-0 flex-1 space-y-1">
                <label
                    for="admin-studio-search"
                    class="block text-xs font-semibold text-foreground"
                >
                    Cari nama studio
                </label>
                <div class="relative flex items-center">
                    <Search
                        class="pointer-events-none absolute left-3 size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <input
                        id="admin-studio-search"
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

            <div
                class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:flex lg:items-end"
            >
                <div v-if="cinemas.length > 0" class="space-y-1">
                    <label
                        for="admin-studio-cinema"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Bioskop
                    </label>
                    <select
                        id="admin-studio-cinema"
                        :value="filters.cinema ?? ''"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground"
                        @change="
                            visit(
                                buildQuery({
                                    cinema:
                                        ($event.target as HTMLSelectElement)
                                            .value || null,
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
                        for="admin-studio-type"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Tipe
                    </label>
                    <select
                        id="admin-studio-type"
                        :value="filters.type ?? ''"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground"
                        @change="
                            visit(
                                buildQuery({
                                    type:
                                        (($event.target as HTMLSelectElement)
                                            .value as StudioType) || null,
                                    page: 1,
                                }),
                            )
                        "
                    >
                        <option value="">Semua Tipe</option>
                        <option
                            v-for="studioType in studio_types"
                            :key="studioType"
                            :value="studioType"
                        >
                            {{ formatStudioType(studioType) }}
                        </option>
                    </select>
                </div>

                <div class="space-y-1">
                    <label
                        for="admin-studio-per-page"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Per halaman
                    </label>
                    <select
                        id="admin-studio-per-page"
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
        </form>

        <SkeletonBlock v-if="loading" variant="cinema-list" :count="4" />

        <ErrorState
            v-else-if="hasError"
            title="Gagal memuat daftar studio"
            description="Terjadi kendala saat memuat data studio. Coba muat ulang sekarang."
            @retry="visit(lastQuery)"
        />

        <template v-else-if="studios.data.length > 0">
            <!-- Mobile Card Stack -->
            <div class="space-y-3 md:hidden">
                <article
                    v-for="studio in studios.data"
                    :key="studio.ulid"
                    class="space-y-3 rounded-2xl border border-border/40 bg-background p-4"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <h2 class="text-base font-bold text-foreground">
                                {{ studio.name }}
                            </h2>
                            <p
                                v-if="studio.cinema"
                                class="text-xs text-muted-foreground"
                            >
                                {{ studio.cinema.name }}
                            </p>
                        </div>
                        <span
                            class="inline-flex shrink-0 items-center rounded-md bg-[var(--primary-soft-bg)] px-2 py-1 text-xs font-semibold text-[var(--primary-soft-text)]"
                        >
                            {{ formatStudioType(studio.type) }}
                        </span>
                    </div>

                    <div
                        class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground tabular-nums"
                    >
                        <span>
                            Grid: {{ studio.grid_rows }} x
                            {{ studio.grid_cols }}
                        </span>
                        <span>
                            Kursi: {{ studio.enabled_seats_count ?? 0 }}/{{
                                studio.seats_count ?? 0
                            }}
                            aktif
                        </span>
                        <span>
                            Jadwal mendatang:
                            {{ studio.upcoming_showtimes_count ?? 0 }}
                        </span>
                    </div>

                    <div
                        class="flex flex-wrap gap-2 border-t border-border/30 pt-3"
                    >
                        <Link
                            :href="studioLayoutEdit(studio.ulid)"
                            class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-lg bg-primary px-3 text-sm font-semibold text-primary-foreground hover:bg-[var(--primary-hover)]"
                        >
                            <Grid2x2 class="size-4" aria-hidden="true" />
                            <span>Tata Letak</span>
                        </Link>
                        <Link
                            :href="studiosEdit(studio.ulid)"
                            class="inline-flex min-h-11 flex-1 items-center justify-center rounded-lg border border-border/60 bg-background px-3 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
                        >
                            Ubah
                        </Link>
                        <button
                            type="button"
                            class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg border border-[var(--danger)]/40 bg-[var(--danger-bg)] px-3 text-sm font-semibold text-[var(--danger-text)]"
                            :aria-label="`Hapus ${studio.name}`"
                            @click="deleteTarget = studio"
                        >
                            <Trash2 class="size-4" aria-hidden="true" />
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
                        Daftar studio bioskop Richie Cinema
                    </caption>
                    <thead>
                        <tr
                            class="border-b border-border/40 bg-[var(--surface)] text-xs font-semibold text-muted-foreground"
                        >
                            <th
                                scope="col"
                                :aria-sort="ariaSortFor('name')"
                                class="px-4 py-3"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-foreground hover:text-primary"
                                    @click="toggleSort('name')"
                                >
                                    <span>Studio</span>
                                    <ArrowDownUp
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th
                                scope="col"
                                :aria-sort="ariaSortFor('type')"
                                class="px-4 py-3"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-foreground hover:text-primary"
                                    @click="toggleSort('type')"
                                >
                                    <span>Tipe</span>
                                    <ArrowDownUp
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th
                                scope="col"
                                :aria-sort="ariaSortFor('grid_rows')"
                                class="px-4 py-3"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-foreground hover:text-primary"
                                    @click="toggleSort('grid_rows')"
                                >
                                    <span>Grid</span>
                                    <ArrowDownUp
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3">Kursi Aktif</th>
                            <th scope="col" class="px-4 py-3">
                                Jadwal Mendatang
                            </th>
                            <th scope="col" class="px-4 py-3 text-right">
                                Aksi
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/30">
                        <tr
                            v-for="studio in studios.data"
                            :key="studio.ulid"
                            class="hover:bg-[var(--surface)]/50"
                        >
                            <td class="px-4 py-3">
                                <p class="font-bold text-foreground">
                                    {{ studio.name }}
                                </p>
                                <p
                                    v-if="studio.cinema"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ studio.cinema.name }}
                                </p>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    class="inline-flex items-center rounded-md bg-[var(--primary-soft-bg)] px-2 py-1 text-xs font-semibold text-[var(--primary-soft-text)]"
                                >
                                    {{ formatStudioType(studio.type) }}
                                </span>
                            </td>
                            <td
                                class="px-4 py-3 whitespace-nowrap tabular-nums"
                            >
                                {{ studio.grid_rows }} x {{ studio.grid_cols }}
                            </td>
                            <td
                                class="px-4 py-3 whitespace-nowrap tabular-nums"
                            >
                                {{ studio.enabled_seats_count ?? 0 }} /
                                {{ studio.seats_count ?? 0 }}
                            </td>
                            <td
                                class="px-4 py-3 whitespace-nowrap tabular-nums"
                            >
                                {{ studio.upcoming_showtimes_count ?? 0 }}
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-2">
                                    <Link
                                        :href="studioLayoutEdit(studio.ulid)"
                                        class="inline-flex min-h-11 items-center gap-1.5 rounded-lg bg-primary px-3 text-sm font-semibold text-primary-foreground hover:bg-[var(--primary-hover)]"
                                    >
                                        <Grid2x2
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                        <span>Tata Letak</span>
                                    </Link>
                                    <Link
                                        :href="studiosEdit(studio.ulid)"
                                        class="inline-flex min-h-11 items-center rounded-lg border border-border/60 bg-background px-3 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
                                    >
                                        Ubah
                                    </Link>
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-[var(--danger)]/40 bg-[var(--danger-bg)] px-3 text-sm font-semibold text-[var(--danger-text)] hover:opacity-90"
                                        @click="deleteTarget = studio"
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
                :meta="studios.meta"
                @change="(page) => visit(buildQuery({ page }))"
            />
        </template>

        <EmptyState
            v-else
            :title="
                hasActiveFilters
                    ? 'Tidak ada studio yang cocok'
                    : 'Belum ada studio'
            "
            :description="
                hasActiveFilters
                    ? 'Coba ubah kata kunci atau filter pencarian kamu.'
                    : 'Tambahkan studio pertama agar tata letak kursi dan jadwal bisa dibuat.'
            "
            :action-label="hasActiveFilters ? 'Hapus Filter' : undefined"
            @action="resetFilters"
        />

        <ConfirmDialog
            :open="deleteTarget !== null"
            title="Hapus Studio?"
            :description="`Studio '${deleteTarget?.name ?? ''}' dan seluruh kursinya akan dihapus permanen. Studio yang pernah memiliki jadwal tidak bisa dihapus.`"
            confirm-label="Hapus Studio"
            danger
            :processing="actionProcessing"
            @update:open="(open) => !open && (deleteTarget = null)"
            @confirm="executeDelete"
        />
    </div>
</template>
