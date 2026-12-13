<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowDownUp, Plus, Power, PowerOff, Search, X } from '@lucide/vue';
import { ref, watch } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SkeletonBlock from '@/components/SkeletonBlock.vue';
import ConfirmDialog from '@/components/admin/ConfirmDialog.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import { useDebouncedSearch } from '@/composables/useDebouncedSearch';
import {
    create as cinemasCreate,
    disable as cinemasDisable,
    edit as cinemasEdit,
    enable as cinemasEnable,
    index as cinemasIndex,
} from '@/routes/admin/cinemas';
import type {
    AdminCinemaFilters,
    AdminCinemaItem,
    AdminPageContext,
    AdminPaginated,
} from '@/types/admin';

const props = defineProps<{
    cinemas: AdminPaginated<AdminCinemaItem>;
    filters: AdminCinemaFilters;
    admin: AdminPageContext;
}>();

const searchInput = ref(props.filters.q ?? '');
const loading = ref(false);
const hasError = ref(false);
const lastQuery = ref<Record<string, string | number>>({});

const confirmTarget = ref<{
    mode: 'disable' | 'enable';
    cinema: AdminCinemaItem;
} | null>(null);
const actionProcessing = ref(false);

watch(
    () => props.filters.q,
    (next) => {
        searchInput.value = next ?? '';
    },
);

function buildQuery(
    overrides: Partial<AdminCinemaFilters> & { page?: number },
): Record<string, string | number> {
    const q = overrides.q !== undefined ? overrides.q : props.filters.q;
    const sort = overrides.sort ?? props.filters.sort;
    const direction = overrides.direction ?? props.filters.direction;
    const perPage = overrides.per_page ?? props.filters.per_page;
    const page = overrides.page ?? 1;

    const query: Record<string, string | number> = {};

    if (q && q.trim().length >= 2) {
        query.q = q.trim();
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
    lastQuery.value = query;
    hasError.value = false;

    router.get(cinemasIndex({ query }), undefined, {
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

function toggleSort(column: AdminCinemaFilters['sort']): void {
    const nextDirection =
        props.filters.sort === column && props.filters.direction === 'asc'
            ? 'desc'
            : 'asc';
    visit(buildQuery({ sort: column, direction: nextDirection, page: 1 }));
}

function ariaSortFor(
    column: AdminCinemaFilters['sort'],
): 'ascending' | 'descending' | 'none' {
    if (props.filters.sort !== column) {
        return 'none';
    }

    return props.filters.direction === 'asc' ? 'ascending' : 'descending';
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

    if (target.mode === 'disable') {
        router.post(cinemasDisable(target.cinema.slug), undefined, options);
    } else {
        router.post(cinemasEnable(target.cinema.slug), undefined, options);
    }
}
</script>

<template>
    <Head title="Daftar Bioskop" />

    <div class="space-y-5">
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1
                    class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                >
                    Daftar Bioskop
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{
                        admin.can_manage_cinemas
                            ? 'Kelola data bioskop dan status operasionalnya.'
                            : 'Perbarui nama, alamat, dan kontak bioskop yang kamu kelola.'
                    }}
                </p>
            </div>

            <Link
                v-if="admin.can_manage_cinemas"
                :href="cinemasCreate()"
                class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
            >
                <Plus class="size-4" aria-hidden="true" />
                <span>Tambah Bioskop</span>
            </Link>
        </div>

        <form
            v-if="admin.can_manage_cinemas || cinemas.meta.total > 1"
            role="search"
            class="flex flex-col gap-3 rounded-2xl border border-border/40 bg-[var(--surface)] p-4 md:flex-row md:items-end"
            @submit.prevent="submitSearch"
        >
            <div class="min-w-0 flex-1 space-y-1">
                <label
                    for="admin-cinema-search"
                    class="block text-xs font-semibold text-foreground"
                >
                    Cari nama bioskop
                </label>
                <div class="relative flex items-center">
                    <Search
                        class="pointer-events-none absolute left-3 size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <input
                        id="admin-cinema-search"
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
                        for="admin-cinema-sort"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Urutkan
                    </label>
                    <select
                        id="admin-cinema-sort"
                        :value="filters.sort"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground"
                        @change="
                            visit(
                                buildQuery({
                                    sort: ($event.target as HTMLSelectElement)
                                        .value as AdminCinemaFilters['sort'],
                                    page: 1,
                                }),
                            )
                        "
                    >
                        <option value="name">Nama</option>
                        <option value="city">Kota</option>
                    </select>
                </div>

                <div class="space-y-1">
                    <label
                        for="admin-cinema-per-page"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Per halaman
                    </label>
                    <select
                        id="admin-cinema-per-page"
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

        <SkeletonBlock v-if="loading" variant="cinema-list" :count="3" />

        <ErrorState
            v-else-if="hasError"
            title="Gagal memuat daftar bioskop"
            description="Terjadi kendala saat memuat data bioskop. Coba muat ulang sekarang."
            @retry="visit(lastQuery)"
        />

        <template v-else-if="cinemas.data.length > 0">
            <!-- Mobile Card Stack -->
            <div class="space-y-3 md:hidden">
                <article
                    v-for="cinema in cinemas.data"
                    :key="cinema.slug"
                    class="space-y-3 rounded-2xl border border-border/40 bg-background p-4"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <h2 class="text-base font-bold text-foreground">
                                {{ cinema.name }}
                            </h2>
                            <p class="text-xs text-muted-foreground">
                                {{ cinema.city }} · {{ cinema.slug }}
                            </p>
                        </div>
                        <StatusBadge
                            :variant="cinema.is_enabled ? 'active' : 'inactive'"
                            :label="cinema.is_enabled ? 'Aktif' : 'Nonaktif'"
                        />
                    </div>

                    <p class="text-sm text-muted-foreground">
                        {{ cinema.address }}
                    </p>
                    <p
                        v-if="cinema.phone"
                        class="text-xs text-muted-foreground tabular-nums"
                    >
                        Telepon: {{ cinema.phone }}
                    </p>
                    <p class="text-xs font-semibold tabular-nums">
                        Jumlah studio: {{ cinema.studios_count ?? 0 }}
                    </p>

                    <div
                        class="flex flex-wrap gap-2 border-t border-border/30 pt-3"
                    >
                        <Link
                            :href="cinemasEdit(cinema.slug)"
                            class="inline-flex min-h-11 flex-1 items-center justify-center rounded-lg border border-border/60 bg-background px-3 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
                        >
                            Ubah
                        </Link>
                        <button
                            v-if="admin.can_manage_cinemas && cinema.is_enabled"
                            type="button"
                            class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-lg border border-[var(--danger)]/40 bg-[var(--danger-bg)] px-3 text-sm font-semibold text-[var(--danger-text)]"
                            @click="
                                confirmTarget = {
                                    mode: 'disable',
                                    cinema,
                                }
                            "
                        >
                            <PowerOff class="size-4" aria-hidden="true" />
                            <span>Nonaktifkan</span>
                        </button>
                        <button
                            v-else-if="admin.can_manage_cinemas"
                            type="button"
                            class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-lg bg-primary px-3 text-sm font-semibold text-primary-foreground"
                            @click="
                                confirmTarget = {
                                    mode: 'enable',
                                    cinema,
                                }
                            "
                        >
                            <Power class="size-4" aria-hidden="true" />
                            <span>Aktifkan</span>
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
                        Daftar bioskop Richie Cinema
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
                                    <span>Bioskop</span>
                                    <ArrowDownUp
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th
                                scope="col"
                                :aria-sort="ariaSortFor('city')"
                                class="px-4 py-3"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-foreground hover:text-primary"
                                    @click="toggleSort('city')"
                                >
                                    <span>Kota</span>
                                    <ArrowDownUp
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3">Alamat</th>
                            <th scope="col" class="px-4 py-3">Studio</th>
                            <th scope="col" class="px-4 py-3">Status</th>
                            <th scope="col" class="px-4 py-3 text-right">
                                Aksi
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/30">
                        <tr
                            v-for="cinema in cinemas.data"
                            :key="cinema.slug"
                            class="hover:bg-[var(--surface)]/50"
                        >
                            <td class="px-4 py-3">
                                <p class="font-bold text-foreground">
                                    {{ cinema.name }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ cinema.slug }}
                                </p>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                {{ cinema.city }}
                            </td>
                            <td class="px-4 py-3 text-muted-foreground">
                                <p>{{ cinema.address }}</p>
                                <p
                                    v-if="cinema.phone"
                                    class="text-xs tabular-nums"
                                >
                                    {{ cinema.phone }}
                                </p>
                            </td>
                            <td class="px-4 py-3 tabular-nums">
                                {{ cinema.studios_count ?? 0 }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <StatusBadge
                                    :variant="
                                        cinema.is_enabled
                                            ? 'active'
                                            : 'inactive'
                                    "
                                    :label="
                                        cinema.is_enabled ? 'Aktif' : 'Nonaktif'
                                    "
                                />
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-2">
                                    <Link
                                        :href="cinemasEdit(cinema.slug)"
                                        class="inline-flex min-h-11 items-center rounded-lg border border-border/60 bg-background px-3 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
                                    >
                                        Ubah
                                    </Link>
                                    <button
                                        v-if="
                                            admin.can_manage_cinemas &&
                                            cinema.is_enabled
                                        "
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-[var(--danger)]/40 bg-[var(--danger-bg)] px-3 text-sm font-semibold text-[var(--danger-text)] hover:opacity-90"
                                        @click="
                                            confirmTarget = {
                                                mode: 'disable',
                                                cinema,
                                            }
                                        "
                                    >
                                        <PowerOff
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                        <span>Nonaktifkan</span>
                                    </button>
                                    <button
                                        v-else-if="admin.can_manage_cinemas"
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 rounded-lg bg-primary px-3 text-sm font-semibold text-primary-foreground hover:bg-[var(--primary-hover)]"
                                        @click="
                                            confirmTarget = {
                                                mode: 'enable',
                                                cinema,
                                            }
                                        "
                                    >
                                        <Power
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                        <span>Aktifkan</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar
                :meta="cinemas.meta"
                @change="(page) => visit(buildQuery({ page }))"
            />
        </template>

        <EmptyState
            v-else
            title="Belum ada bioskop yang cocok"
            description="Tidak ada bioskop yang sesuai dengan pencarian kamu."
            :action-label="filters.q ? 'Hapus Filter' : undefined"
            @action="resetFilters"
        />

        <ConfirmDialog
            :open="confirmTarget !== null"
            :title="
                confirmTarget?.mode === 'disable'
                    ? 'Nonaktifkan Bioskop?'
                    : 'Aktifkan Bioskop?'
            "
            :description="
                confirmTarget?.mode === 'disable'
                    ? `Bioskop '${confirmTarget.cinema.name}' akan disembunyikan dari katalog publik.`
                    : `Bioskop '${confirmTarget?.cinema.name}' akan ditampilkan kembali di katalog publik.`
            "
            :confirm-label="
                confirmTarget?.mode === 'disable'
                    ? 'Nonaktifkan Bioskop'
                    : 'Aktifkan Bioskop'
            "
            :danger="confirmTarget?.mode === 'disable'"
            :processing="actionProcessing"
            @update:open="(open) => !open && (confirmTarget = null)"
            @confirm="executeConfirm"
        />
    </div>
</template>
