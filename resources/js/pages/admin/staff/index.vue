<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowDownUp,
    Eye,
    Lock,
    Mail,
    Plus,
    Search,
    ShieldCheck,
    ShieldOff,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SkeletonBlock from '@/components/SkeletonBlock.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import { useDebouncedSearch } from '@/composables/useDebouncedSearch';
import {
    create as staffCreate,
    index as staffIndex,
    show as staffShow,
} from '@/routes/admin/staff';
import type {
    AdminCinemaOption,
    AdminPageContext,
    AdminPaginated,
    AdminStaffFilters,
    AdminStaffItem,
} from '@/types/admin';

const props = defineProps<{
    staff: AdminPaginated<AdminStaffItem>;
    filters: AdminStaffFilters;
    cinemas: AdminCinemaOption[];
    admin: AdminPageContext;
}>();

const searchInput = ref(props.filters.q ?? '');
const localFilters = ref<AdminStaffFilters>({ ...props.filters });
const loading = ref(false);
const hasError = ref(false);
const lastQuery = ref<Record<string, string | number>>({});

const hasActiveFilters = computed(
    () =>
        Boolean(props.filters.q) ||
        Boolean(props.filters.role) ||
        Boolean(props.filters.cinema) ||
        props.filters.status !== 'all',
);

watch(
    () => props.filters,
    (next) => {
        localFilters.value = { ...next };
        searchInput.value = next.q ?? '';
    },
);

function buildQuery(
    overrides: Partial<AdminStaffFilters> & { page?: number },
): Record<string, string | number> {
    const trimmedSearch = searchInput.value.trim();
    const merged: AdminStaffFilters = {
        ...localFilters.value,
        q:
            overrides.q !== undefined
                ? overrides.q
                : trimmedSearch.length >= 2
                  ? trimmedSearch
                  : null,
        ...(overrides.role !== undefined ? { role: overrides.role } : {}),
        ...(overrides.cinema !== undefined ? { cinema: overrides.cinema } : {}),
        ...(overrides.status !== undefined ? { status: overrides.status } : {}),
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
    if (merged.role) {
        query.role = merged.role;
    }
    if (merged.cinema) {
        query.cinema = merged.cinema;
    }
    if (merged.status !== 'all') {
        query.status = merged.status;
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

    router.get(staffIndex({ query }), undefined, {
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
        role: null,
        cinema: null,
        status: 'all',
        sort: 'created_at',
        direction: 'desc',
        per_page: 20,
    };
    visit({});
}

function toggleSort(column: AdminStaffFilters['sort']): void {
    const nextDirection =
        localFilters.value.sort === column &&
        localFilters.value.direction === 'asc'
            ? 'desc'
            : 'asc';
    visit(buildQuery({ sort: column, direction: nextDirection, page: 1 }));
}

function ariaSortFor(
    column: AdminStaffFilters['sort'],
): 'ascending' | 'descending' | 'none' {
    if (props.filters.sort !== column) {
        return 'none';
    }

    return props.filters.direction === 'asc' ? 'ascending' : 'descending';
}

function statusBadge(item: AdminStaffItem): {
    variant: 'active' | 'inactive' | 'deleted';
    label: string;
} {
    if (item.is_locked) {
        return { variant: 'deleted', label: 'Terkunci' };
    }
    if (!item.has_password) {
        return { variant: 'inactive', label: 'Menunggu Aktivasi' };
    }

    return { variant: 'active', label: 'Aktif' };
}
</script>

<template>
    <Head title="Akun Staf" />

    <div class="space-y-5">
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1
                    class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                >
                    Akun Staf
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Kelola undangan, peran, penugasan bioskop, dan status kunci
                    staf.
                </p>
            </div>

            <Link
                :href="staffCreate()"
                class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
            >
                <Plus class="size-4" aria-hidden="true" />
                <span>Tambah Staf</span>
            </Link>
        </div>

        <form
            role="search"
            class="space-y-3 rounded-2xl border border-border/40 bg-[var(--surface)] p-4"
            @submit.prevent="submitSearch"
        >
            <div class="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-4">
                <div class="space-y-1">
                    <label
                        for="admin-staff-search"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Cari nama atau email
                    </label>
                    <div class="relative flex items-center">
                        <Search
                            class="pointer-events-none absolute left-3 size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <input
                            id="admin-staff-search"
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
                        for="admin-staff-role"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Peran
                    </label>
                    <select
                        id="admin-staff-role"
                        :value="filters.role ?? ''"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground"
                        @change="
                            visit(
                                buildQuery({
                                    role:
                                        (($event.target as HTMLSelectElement)
                                            .value as AdminStaffFilters['role']) ||
                                        null,
                                    page: 1,
                                }),
                            )
                        "
                    >
                        <option value="">Semua Peran</option>
                        <option value="super_admin">Super Admin</option>
                        <option value="cinema_admin">Admin Bioskop</option>
                        <option value="validator">Petugas Validasi</option>
                    </select>
                </div>

                <div class="space-y-1">
                    <label
                        for="admin-staff-cinema"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Bioskop
                    </label>
                    <select
                        id="admin-staff-cinema"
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

                <div class="grid grid-cols-2 gap-2">
                    <div class="space-y-1">
                        <label
                            for="admin-staff-status"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Status
                        </label>
                        <select
                            id="admin-staff-status"
                            :value="filters.status"
                            class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground"
                            @change="
                                visit(
                                    buildQuery({
                                        status: (
                                            $event.target as HTMLSelectElement
                                        ).value as AdminStaffFilters['status'],
                                        page: 1,
                                    }),
                                )
                            "
                        >
                            <option value="all">Semua</option>
                            <option value="active">Aktif</option>
                            <option value="pending_invitation">Menunggu</option>
                            <option value="locked">Terkunci</option>
                        </select>
                    </div>

                    <div class="space-y-1">
                        <label
                            for="admin-staff-per-page"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Baris
                        </label>
                        <select
                            id="admin-staff-per-page"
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
        </form>

        <SkeletonBlock v-if="loading" variant="cinema-list" :count="4" />

        <ErrorState
            v-else-if="hasError"
            title="Gagal memuat akun staf"
            description="Terjadi kendala saat memuat data staf. Coba muat ulang sekarang."
            @retry="visit(lastQuery)"
        />

        <template v-else-if="staff.data.length > 0">
            <!-- Mobile Cards -->
            <div class="space-y-3 md:hidden">
                <article
                    v-for="item in staff.data"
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
                        <StatusBadge v-bind="statusBadge(item)" />
                    </div>

                    <div class="flex flex-wrap gap-2 text-xs text-foreground">
                        <span
                            class="rounded-md bg-[var(--primary-soft-bg)] px-2 py-1 font-semibold text-[var(--primary-soft-text)]"
                        >
                            {{ item.role_label }}
                        </span>
                        <span
                            class="rounded-md bg-[var(--neutral-bg)] px-2 py-1 font-medium text-[var(--neutral-text)]"
                        >
                            {{ item.cinema?.name ?? 'Semua Bioskop' }}
                        </span>
                        <span
                            class="inline-flex items-center gap-1 rounded-md border border-border/40 px-2 py-1 font-medium"
                        >
                            <ShieldCheck
                                v-if="item.two_factor_enabled"
                                class="size-3.5 text-[var(--success)]"
                                aria-hidden="true"
                            />
                            <ShieldOff
                                v-else
                                class="size-3.5 text-muted-foreground"
                                aria-hidden="true"
                            />
                            {{
                                item.two_factor_enabled
                                    ? '2FA Aktif'
                                    : '2FA Belum Aktif'
                            }}
                        </span>
                    </div>

                    <div class="border-t border-border/30 pt-3">
                        <Link
                            :href="staffShow(item.ulid)"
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
                        Daftar akun staf Richie Cinema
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
                            <th
                                scope="col"
                                :aria-sort="ariaSortFor('role')"
                                class="px-4 py-3"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-foreground hover:text-primary"
                                    @click="toggleSort('role')"
                                >
                                    <span>Peran</span>
                                    <ArrowDownUp
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3">Bioskop</th>
                            <th scope="col" class="px-4 py-3">2FA</th>
                            <th scope="col" class="px-4 py-3">Status</th>
                            <th scope="col" class="px-4 py-3 text-right">
                                Aksi
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/30">
                        <tr
                            v-for="item in staff.data"
                            :key="item.ulid"
                            class="hover:bg-[var(--surface)]/50"
                        >
                            <td class="px-4 py-3">
                                <p class="font-bold text-foreground">
                                    {{ item.name }}
                                </p>
                                <p
                                    class="flex items-center gap-1 text-xs text-muted-foreground"
                                >
                                    <Mail
                                        class="size-3.5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span>{{ item.email }}</span>
                                </p>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    class="rounded-md bg-[var(--primary-soft-bg)] px-2.5 py-1 text-xs font-semibold text-[var(--primary-soft-text)]"
                                >
                                    {{ item.role_label }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-foreground">
                                {{ item.cinema?.name ?? 'Semua Bioskop' }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    v-if="item.two_factor_enabled"
                                    class="inline-flex items-center gap-1 text-xs font-semibold text-[var(--success-text)]"
                                >
                                    <ShieldCheck
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    Aktif
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 text-xs font-medium text-muted-foreground"
                                >
                                    <ShieldOff
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    Belum
                                </span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="inline-flex items-center gap-1">
                                    <Lock
                                        v-if="item.is_locked"
                                        class="sr-only"
                                        aria-hidden="true"
                                    />
                                    <StatusBadge v-bind="statusBadge(item)" />
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <Link
                                    :href="staffShow(item.ulid)"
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
                :meta="staff.meta"
                @change="(page) => visit(buildQuery({ page }))"
            />
        </template>

        <EmptyState
            v-else
            :title="
                hasActiveFilters
                    ? 'Tidak ada staf yang cocok'
                    : 'Belum ada akun staf'
            "
            :description="
                hasActiveFilters
                    ? 'Coba ubah kata kunci atau filter pencarian kamu.'
                    : 'Tambahkan akun staf pertama dan kirim email undangan untuk mulai bekerja.'
            "
            :action-label="hasActiveFilters ? 'Hapus Filter' : undefined"
            @action="resetFilters"
        />
    </div>
</template>
