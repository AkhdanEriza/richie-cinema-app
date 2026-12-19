<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowDownUp, CheckCircle2, Clock, Eye, Search, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SkeletonBlock from '@/components/SkeletonBlock.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import { useDebouncedSearch } from '@/composables/useDebouncedSearch';
import { formatDateWib } from '@/composables/useFormatters';
import {
    index as customersIndex,
    show as customersShow,
} from '@/routes/admin/customers';
import type {
    AdminCustomerFilters,
    AdminCustomerItem,
    AdminPageContext,
    AdminPaginated,
} from '@/types/admin';

const props = defineProps<{
    customers: AdminPaginated<AdminCustomerItem>;
    filters: AdminCustomerFilters;
    admin: AdminPageContext;
}>();

const searchInput = ref(props.filters.q ?? '');
const localFilters = ref<AdminCustomerFilters>({ ...props.filters });
const loading = ref(false);
const hasError = ref(false);
const lastQuery = ref<Record<string, string | number>>({});

const hasActiveFilters = computed(
    () =>
        Boolean(props.filters.q) ||
        props.filters.status !== 'all' ||
        props.filters.verified !== 'all',
);

watch(
    () => props.filters,
    (next) => {
        localFilters.value = { ...next };
        searchInput.value = next.q ?? '';
    },
);

function buildQuery(
    overrides: Partial<AdminCustomerFilters> & { page?: number },
): Record<string, string | number> {
    const trimmedSearch = searchInput.value.trim();
    const merged: AdminCustomerFilters = {
        ...localFilters.value,
        q:
            overrides.q !== undefined
                ? overrides.q
                : trimmedSearch.length >= 2
                  ? trimmedSearch
                  : null,
        ...(overrides.status !== undefined ? { status: overrides.status } : {}),
        ...(overrides.verified !== undefined
            ? { verified: overrides.verified }
            : {}),
        ...(overrides.sort !== undefined ? { sort: overrides.sort } : {}),
        ...(overrides.direction !== undefined
            ? { direction: overrides.direction }
            : {}),
        ...(overrides.per_page !== undefined
            ? { per_page: overrides.per_page }
            : {}),
    };
    localFilters.value = merged;

    const query: Record<string, string | number> = {};
    if (merged.q && merged.q.trim().length >= 2) {
        query.q = merged.q.trim();
    }
    if (merged.status !== 'all') {
        query.status = merged.status;
    }
    if (merged.verified !== 'all') {
        query.verified = merged.verified;
    }
    if (merged.sort !== 'created_at') {
        query.sort = merged.sort;
    }
    if (merged.direction !== 'desc') {
        query.direction = merged.direction;
    }
    if (merged.per_page !== 20) {
        query.per_page = merged.per_page;
    }
    const page = overrides.page ?? 1;
    if (page > 1) {
        query.page = page;
    }

    return query;
}

function visit(query: Record<string, string | number>): void {
    cancel();
    lastQuery.value = query;
    hasError.value = false;

    router.get(customersIndex({ query }), undefined, {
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
    localFilters.value = {
        q: null,
        status: 'all',
        verified: 'all',
        sort: 'created_at',
        direction: 'desc',
        per_page: 20,
    };
    visit({});
}

function toggleSort(column: AdminCustomerFilters['sort']): void {
    const nextDirection =
        localFilters.value.sort === column &&
        localFilters.value.direction === 'asc'
            ? 'desc'
            : 'asc';
    visit(buildQuery({ sort: column, direction: nextDirection, page: 1 }));
}

function ariaSortFor(
    column: AdminCustomerFilters['sort'],
): 'ascending' | 'descending' | 'none' {
    if (props.filters.sort !== column) {
        return 'none';
    }

    return props.filters.direction === 'asc' ? 'ascending' : 'descending';
}
</script>

<template>
    <Head title="Akun Customer" />

    <div class="space-y-5">
        <div>
            <h1
                class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
            >
                Akun Customer
            </h1>
            <p class="mt-1 text-sm text-muted-foreground">
                Lihat ringkasan akun pelanggan serta kunci atau buka kunci akun
                dengan alasan wajib. Setiap pembukaan detail dicatat di audit
                log.
            </p>
        </div>

        <form
            role="search"
            class="grid grid-cols-1 gap-3 rounded-2xl border border-border/40 bg-[var(--surface)] p-4 md:grid-cols-4"
            @submit.prevent="submitSearch"
        >
            <div class="space-y-1 md:col-span-2">
                <label
                    for="admin-customer-search"
                    class="block text-xs font-semibold text-foreground"
                >
                    Cari nama atau awalan email
                </label>
                <div class="relative flex items-center">
                    <Search
                        class="pointer-events-none absolute left-3 size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <input
                        id="admin-customer-search"
                        :value="searchInput"
                        type="search"
                        maxlength="60"
                        placeholder="Minimal 2 huruf..."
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

            <div class="space-y-1">
                <label
                    for="admin-customer-verified"
                    class="block text-xs font-semibold text-foreground"
                >
                    Verifikasi email
                </label>
                <select
                    id="admin-customer-verified"
                    :value="filters.verified"
                    class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground"
                    @change="
                        visit(
                            buildQuery({
                                verified: ($event.target as HTMLSelectElement)
                                    .value as AdminCustomerFilters['verified'],
                                page: 1,
                            }),
                        )
                    "
                >
                    <option value="all">Semua</option>
                    <option value="verified">Terverifikasi</option>
                    <option value="unverified">Belum Verifikasi</option>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-2">
                <div class="space-y-1">
                    <label
                        for="admin-customer-status"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Status
                    </label>
                    <select
                        id="admin-customer-status"
                        :value="filters.status"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground"
                        @change="
                            visit(
                                buildQuery({
                                    status: ($event.target as HTMLSelectElement)
                                        .value as AdminCustomerFilters['status'],
                                    page: 1,
                                }),
                            )
                        "
                    >
                        <option value="all">Semua</option>
                        <option value="active">Aktif</option>
                        <option value="locked">Terkunci</option>
                    </select>
                </div>

                <div class="space-y-1">
                    <label
                        for="admin-customer-per-page"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Baris
                    </label>
                    <select
                        id="admin-customer-per-page"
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
            title="Gagal memuat akun customer"
            description="Terjadi kendala saat memuat data pelanggan. Coba muat ulang sekarang."
            @retry="visit(lastQuery)"
        />

        <template v-else-if="customers.data.length > 0">
            <!-- Mobile Cards -->
            <div class="space-y-3 md:hidden">
                <article
                    v-for="item in customers.data"
                    :key="item.ulid"
                    class="space-y-3 rounded-2xl border border-border/40 bg-background p-4"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <h2
                                class="truncate text-base font-bold text-foreground"
                            >
                                {{ item.name }}
                            </h2>
                            <p class="truncate text-xs text-muted-foreground">
                                {{ item.email }}
                            </p>
                        </div>
                        <StatusBadge
                            :variant="item.is_locked ? 'deleted' : 'active'"
                            :label="item.is_locked ? 'Terkunci' : 'Aktif'"
                        />
                    </div>

                    <div
                        class="flex flex-wrap items-center gap-3 text-xs text-muted-foreground tabular-nums"
                    >
                        <span
                            v-if="item.is_verified"
                            class="inline-flex items-center gap-1 font-semibold text-[var(--success-text)]"
                        >
                            <CheckCircle2 class="size-3.5" aria-hidden="true" />
                            Terverifikasi
                        </span>
                        <span
                            v-else
                            class="inline-flex items-center gap-1 font-medium"
                        >
                            <Clock class="size-3.5" aria-hidden="true" />
                            Belum Verifikasi
                        </span>
                        <span>{{ item.bookings_count ?? 0 }} pesanan</span>
                        <span v-if="item.created_at">
                            {{ formatDateWib(item.created_at) }}
                        </span>
                    </div>

                    <div class="border-t border-border/30 pt-3">
                        <Link
                            :href="customersShow(item.ulid)"
                            class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-lg border border-border/60 bg-background px-3 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
                        >
                            <Eye class="size-4" aria-hidden="true" />
                            <span>Lihat Detail</span>
                        </Link>
                    </div>
                </article>
            </div>

            <!-- Desktop Table -->
            <div
                class="hidden overflow-x-auto rounded-2xl border border-border/40 bg-background md:block"
            >
                <table class="w-full border-collapse text-left text-sm">
                    <caption class="sr-only">
                        Daftar akun pelanggan Richie Cinema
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
                                    <span>Nama & Email</span>
                                    <ArrowDownUp
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3">Verifikasi</th>
                            <th
                                scope="col"
                                :aria-sort="ariaSortFor('bookings_count')"
                                class="px-4 py-3"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-foreground hover:text-primary"
                                    @click="toggleSort('bookings_count')"
                                >
                                    <span>Pesanan</span>
                                    <ArrowDownUp
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th
                                scope="col"
                                :aria-sort="ariaSortFor('created_at')"
                                class="px-4 py-3"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-foreground hover:text-primary"
                                    @click="toggleSort('created_at')"
                                >
                                    <span>Daftar</span>
                                    <ArrowDownUp
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3">Status</th>
                            <th scope="col" class="px-4 py-3 text-right">
                                Aksi
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/30">
                        <tr
                            v-for="item in customers.data"
                            :key="item.ulid"
                            class="hover:bg-[var(--surface)]/50"
                        >
                            <td class="px-4 py-3">
                                <p class="font-bold text-foreground">
                                    {{ item.name }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ item.email }}
                                </p>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    v-if="item.is_verified"
                                    class="inline-flex items-center gap-1 text-xs font-semibold text-[var(--success-text)]"
                                >
                                    <CheckCircle2
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    Terverifikasi
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 text-xs font-medium text-muted-foreground"
                                >
                                    <Clock class="size-4" aria-hidden="true" />
                                    Belum
                                </span>
                            </td>
                            <td
                                class="px-4 py-3 font-semibold whitespace-nowrap tabular-nums"
                            >
                                {{ item.bookings_count ?? 0 }}
                            </td>
                            <td
                                class="px-4 py-3 text-xs whitespace-nowrap text-muted-foreground tabular-nums"
                            >
                                {{
                                    item.created_at
                                        ? formatDateWib(item.created_at)
                                        : '-'
                                }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <StatusBadge
                                    :variant="
                                        item.is_locked ? 'deleted' : 'active'
                                    "
                                    :label="
                                        item.is_locked ? 'Terkunci' : 'Aktif'
                                    "
                                />
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <Link
                                    :href="customersShow(item.ulid)"
                                    class="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-border/60 bg-background px-3 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
                                >
                                    <Eye class="size-4" aria-hidden="true" />
                                    <span>Detail</span>
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar
                :meta="customers.meta"
                @change="(page) => visit(buildQuery({ page }))"
            />
        </template>

        <EmptyState
            v-else
            :title="
                hasActiveFilters
                    ? 'Tidak ada pelanggan yang cocok'
                    : 'Belum ada akun pelanggan'
            "
            :description="
                hasActiveFilters
                    ? 'Coba ubah kata kunci atau filter pencarian kamu.'
                    : 'Pelanggan yang mendaftar lewat katalog publik akan muncul di sini.'
            "
            :action-label="hasActiveFilters ? 'Hapus Filter' : undefined"
            @action="resetFilters"
        />
    </div>
</template>
