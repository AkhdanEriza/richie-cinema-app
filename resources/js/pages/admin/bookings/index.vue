<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowDownUp,
    CheckCircle2,
    Clock,
    Eye,
    Hourglass,
    Search,
    X,
    XCircle,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import DateTimeWib from '@/components/DateTimeWib.vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import MoneyText from '@/components/MoneyText.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SkeletonBlock from '@/components/SkeletonBlock.vue';
import {
    formatDateTimeWib,
    formatStudioType,
} from '@/composables/useFormatters';
import {
    index as bookingsIndex,
    show as bookingsShow,
} from '@/routes/admin/bookings';
import type {
    AdminBookingFilters,
    AdminBookingListItem,
    AdminBookingShowtimeOption,
    AdminBookingStatus,
    AdminCinemaOption,
    AdminPageContext,
    AdminPaginated,
} from '@/types/admin';

const props = defineProps<{
    bookings: AdminPaginated<AdminBookingListItem>;
    filters: AdminBookingFilters;
    statuses: AdminBookingStatus[];
    cinemas: AdminCinemaOption[];
    showtimes: AdminBookingShowtimeOption[];
    admin: AdminPageContext;
}>();

const searchInput = ref(props.filters.q ?? '');
const fromInput = ref(props.filters.from ?? '');
const toInput = ref(props.filters.to ?? '');
const localFilters = ref<AdminBookingFilters>({ ...props.filters });
const loading = ref(false);
const hasError = ref(false);
const lastQuery = ref<Record<string, string | number>>({});

const isScopedAdmin = computed(() => props.cinemas.length === 0);
const hasActiveFilters = computed(
    () =>
        Boolean(props.filters.q) ||
        Boolean(props.filters.status) ||
        Boolean(props.filters.showtime) ||
        (!isScopedAdmin.value && Boolean(props.filters.cinema)) ||
        Boolean(props.filters.from) ||
        Boolean(props.filters.to),
);

watch(
    () => props.filters,
    (next) => {
        localFilters.value = { ...next };
        searchInput.value = next.q ?? '';
        fromInput.value = next.from ?? '';
        toInput.value = next.to ?? '';
    },
);

function formatBookingCode(code: string): string {
    return code.replace(/^(.{4})(.+)$/, '$1 $2');
}

function statusMeta(status: AdminBookingStatus) {
    switch (status) {
        case 'paid':
            return {
                label: 'Lunas',
                icon: CheckCircle2,
                classes:
                    'border-[var(--success)]/30 bg-[var(--success-bg)] text-[var(--success-text)]',
            };
        case 'expired':
            return {
                label: 'Kedaluwarsa',
                icon: Hourglass,
                classes:
                    'border-border/40 bg-[var(--neutral-bg)] text-[var(--neutral-text)]',
            };
        case 'cancelled':
            return {
                label: 'Dibatalkan',
                icon: XCircle,
                classes:
                    'border-border/40 bg-[var(--neutral-bg)] text-[var(--neutral-text)]',
            };
        default:
            return {
                label: 'Menunggu pembayaran',
                icon: Clock,
                classes:
                    'border-[var(--warning-text)]/30 bg-[var(--warning-bg)] text-[var(--warning-text)]',
            };
    }
}

function statusOptionLabel(status: AdminBookingStatus): string {
    return statusMeta(status).label;
}

function showtimeOptionLabel(option: AdminBookingShowtimeOption): string {
    const base = `${option.film_title}, ${option.studio_name}, ${formatDateTimeWib(option.starts_at)}`;

    return isScopedAdmin.value ? base : `${option.cinema_name}: ${base}`;
}

function buildQuery(
    overrides: Partial<AdminBookingFilters> & { page?: number },
): Record<string, string | number> {
    const merged: AdminBookingFilters = {
        ...localFilters.value,
        q:
            overrides.q !== undefined
                ? overrides.q
                : searchInput.value.trim() || null,
        from:
            overrides.from !== undefined
                ? overrides.from
                : fromInput.value || null,
        to: overrides.to !== undefined ? overrides.to : toInput.value || null,
        ...(overrides.status !== undefined ? { status: overrides.status } : {}),
        ...(overrides.showtime !== undefined
            ? { showtime: overrides.showtime }
            : {}),
        ...(overrides.cinema !== undefined ? { cinema: overrides.cinema } : {}),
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
    if (merged.q) {
        query.q = merged.q;
    }
    if (merged.status) {
        query.status = merged.status;
    }
    if (merged.showtime) {
        query.showtime = merged.showtime;
    }
    if (!isScopedAdmin.value && merged.cinema) {
        query.cinema = merged.cinema;
    }
    if (merged.from) {
        query.from = merged.from;
    }
    if (merged.to) {
        query.to = merged.to;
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
    lastQuery.value = query;
    hasError.value = false;

    router.get(bookingsIndex({ query }), undefined, {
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

function submitFilters(): void {
    visit(
        buildQuery({
            q: searchInput.value.trim() || null,
            from: fromInput.value || null,
            to: toInput.value || null,
            page: 1,
        }),
    );
}

function resetFilters(): void {
    searchInput.value = '';
    fromInput.value = '';
    toInput.value = '';
    localFilters.value = {
        q: null,
        status: null,
        showtime: null,
        cinema: null,
        from: null,
        to: null,
        sort: 'created_at',
        direction: 'desc',
        per_page: 20,
    };
    visit({});
}

function toggleSort(column: AdminBookingFilters['sort']): void {
    const nextDirection =
        localFilters.value.sort === column &&
        localFilters.value.direction === 'asc'
            ? 'desc'
            : 'asc';
    visit(buildQuery({ sort: column, direction: nextDirection, page: 1 }));
}

function ariaSortFor(
    column: AdminBookingFilters['sort'],
): 'ascending' | 'descending' | 'none' {
    if (props.filters.sort !== column) {
        return 'none';
    }

    return props.filters.direction === 'asc' ? 'ascending' : 'descending';
}
</script>

<template>
    <Head title="Daftar Pesanan" />

    <div class="space-y-5">
        <div
            class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <h1
                    class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                >
                    Pesanan
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Daftar pesanan hanya-baca untuk memantau status pembayaran
                    dan kursi.
                    <template v-if="isScopedAdmin">
                        Nama pelanggan dimasking serta email dan kontak tidak
                        ditampilkan.
                    </template>
                </p>
            </div>
            <p class="text-sm font-semibold text-muted-foreground tabular-nums">
                {{ bookings.meta.total }} pesanan
            </p>
        </div>

        <form
            role="search"
            class="space-y-3 rounded-2xl border border-border/40 bg-[var(--surface)] p-4"
            @submit.prevent="submitFilters"
        >
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="space-y-1">
                    <label
                        for="booking-search"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Kode booking
                    </label>
                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <input
                            id="booking-search"
                            v-model="searchInput"
                            type="text"
                            maxlength="60"
                            placeholder="mis. ABCD EFGH"
                            class="min-h-11 w-full rounded-lg border border-border/60 bg-background pr-3 pl-9 text-sm text-foreground uppercase placeholder:text-muted-foreground placeholder:normal-case"
                        />
                    </div>
                </div>

                <div class="space-y-1">
                    <label
                        for="booking-status"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Status
                    </label>
                    <select
                        id="booking-status"
                        :value="filters.status ?? ''"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground"
                        @change="
                            visit(
                                buildQuery({
                                    status:
                                        (($event.target as HTMLSelectElement)
                                            .value as AdminBookingStatus) ||
                                        null,
                                    page: 1,
                                }),
                            )
                        "
                    >
                        <option value="">Semua Status</option>
                        <option
                            v-for="status in statuses"
                            :key="status"
                            :value="status"
                        >
                            {{ statusOptionLabel(status) }}
                        </option>
                    </select>
                </div>

                <div class="space-y-1">
                    <label
                        for="booking-showtime"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Jadwal
                    </label>
                    <select
                        id="booking-showtime"
                        :value="filters.showtime ?? ''"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground"
                        @change="
                            visit(
                                buildQuery({
                                    showtime:
                                        ($event.target as HTMLSelectElement)
                                            .value || null,
                                    page: 1,
                                }),
                            )
                        "
                    >
                        <option value="">Semua Jadwal</option>
                        <option
                            v-for="option in showtimes"
                            :key="option.ulid"
                            :value="option.ulid"
                        >
                            {{ showtimeOptionLabel(option) }}
                        </option>
                    </select>
                </div>

                <div v-if="!isScopedAdmin" class="space-y-1">
                    <label
                        for="booking-cinema"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Bioskop
                    </label>
                    <select
                        id="booking-cinema"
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
            </div>

            <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                <div class="grid flex-1 grid-cols-1 gap-3 sm:grid-cols-3">
                    <div class="space-y-1">
                        <label
                            for="booking-from"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Dari tanggal (WIB)
                        </label>
                        <input
                            id="booking-from"
                            v-model="fromInput"
                            type="date"
                            class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground tabular-nums"
                        />
                    </div>

                    <div class="space-y-1">
                        <label
                            for="booking-to"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Sampai tanggal (WIB)
                        </label>
                        <input
                            id="booking-to"
                            v-model="toInput"
                            type="date"
                            class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground tabular-nums"
                        />
                    </div>

                    <div class="space-y-1">
                        <label
                            for="booking-per-page"
                            class="block text-xs font-semibold text-foreground"
                        >
                            Per halaman
                        </label>
                        <select
                            id="booking-per-page"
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

                <div class="flex gap-2">
                    <button
                        type="submit"
                        class="inline-flex min-h-11 items-center justify-center rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground hover:bg-[var(--primary-hover)]"
                    >
                        Terapkan
                    </button>
                    <button
                        v-if="hasActiveFilters"
                        type="button"
                        class="inline-flex min-h-11 items-center justify-center gap-1 rounded-lg border border-border/60 bg-background px-3 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
                        @click="resetFilters"
                    >
                        <X class="size-4" aria-hidden="true" />
                        <span>Reset</span>
                    </button>
                </div>
            </div>
        </form>

        <SkeletonBlock v-if="loading" variant="booking-list" :count="4" />

        <ErrorState
            v-else-if="hasError"
            title="Gagal memuat daftar pesanan"
            description="Terjadi kendala saat mengambil data pesanan. Coba muat ulang sekarang."
            @retry="visit(lastQuery)"
        />

        <template v-else-if="bookings.data.length > 0">
            <!-- Mobile Cards -->
            <div class="space-y-3 md:hidden">
                <article
                    v-for="item in bookings.data"
                    :key="item.ulid"
                    class="space-y-3 rounded-2xl border border-border/40 bg-background p-4"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p
                                class="text-sm font-bold tracking-wider text-foreground tabular-nums"
                            >
                                {{ formatBookingCode(item.code) }}
                            </p>
                            <p
                                v-if="item.created_at"
                                class="mt-0.5 text-xs text-muted-foreground tabular-nums"
                            >
                                <DateTimeWib
                                    :value="item.created_at"
                                    format="datetime"
                                />
                            </p>
                        </div>
                        <span
                            :class="[
                                'inline-flex shrink-0 items-center gap-1.5 rounded-md border px-2 py-0.5 text-xs font-semibold',
                                statusMeta(item.status).classes,
                            ]"
                        >
                            <component
                                :is="statusMeta(item.status).icon"
                                class="size-3.5 shrink-0"
                                aria-hidden="true"
                            />
                            <span>{{ statusMeta(item.status).label }}</span>
                        </span>
                    </div>

                    <div class="space-y-1 text-sm">
                        <p class="font-bold text-foreground">
                            {{ item.showtime?.film?.title ?? 'Film dihapus' }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ item.cinema?.name ?? '-' }},
                            {{ item.showtime?.studio?.name ?? '-' }}
                            <template v-if="item.showtime?.studio">
                                ({{
                                    formatStudioType(item.showtime.studio.type)
                                }})
                            </template>
                        </p>
                        <p
                            v-if="item.showtime"
                            class="text-xs text-muted-foreground tabular-nums"
                        >
                            Tayang:
                            <DateTimeWib
                                :value="item.showtime.starts_at"
                                format="datetime"
                            />
                        </p>
                    </div>

                    <div
                        class="flex items-center justify-between gap-3 border-t border-border/30 pt-3 text-xs"
                    >
                        <div class="min-w-0">
                            <p class="truncate font-semibold text-foreground">
                                {{ item.customer?.name ?? '-' }}
                            </p>
                            <p
                                v-if="item.customer?.email"
                                class="truncate text-muted-foreground"
                            >
                                {{ item.customer.email }}
                            </p>
                            <p class="text-muted-foreground tabular-nums">
                                Kursi: {{ item.seats.join(', ') || '-' }}
                            </p>
                        </div>
                        <p
                            class="shrink-0 text-sm font-bold text-primary tabular-nums"
                        >
                            <MoneyText :value="item.total_amount" />
                        </p>
                    </div>

                    <Link
                        :href="bookingsShow(item.ulid)"
                        class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-lg border border-border/60 bg-background px-3 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
                    >
                        <Eye class="size-4" aria-hidden="true" />
                        <span>Lihat Detail</span>
                    </Link>
                </article>
            </div>

            <!-- Desktop Table -->
            <div
                class="hidden overflow-x-auto rounded-2xl border border-border/40 bg-background md:block"
            >
                <table class="w-full border-collapse text-left text-sm">
                    <caption class="sr-only">
                        Daftar pesanan tiket bioskop Richie Cinema
                    </caption>
                    <thead>
                        <tr
                            class="border-b border-border/40 bg-[var(--surface)] text-xs font-semibold text-muted-foreground"
                        >
                            <th
                                scope="col"
                                :aria-sort="ariaSortFor('code')"
                                class="px-4 py-3"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-foreground hover:text-primary"
                                    @click="toggleSort('code')"
                                >
                                    <span>Kode Booking</span>
                                    <ArrowDownUp
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3">Pelanggan</th>
                            <th scope="col" class="px-4 py-3">Film & Jadwal</th>
                            <th scope="col" class="px-4 py-3">Kursi</th>
                            <th
                                scope="col"
                                :aria-sort="ariaSortFor('status')"
                                class="px-4 py-3"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-foreground hover:text-primary"
                                    @click="toggleSort('status')"
                                >
                                    <span>Status</span>
                                    <ArrowDownUp
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th
                                scope="col"
                                :aria-sort="ariaSortFor('total_amount')"
                                class="px-4 py-3 text-right"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-foreground hover:text-primary"
                                    @click="toggleSort('total_amount')"
                                >
                                    <span>Total</span>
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
                                    <span>Dibuat (WIB)</span>
                                    <ArrowDownUp
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3 text-right">
                                Aksi
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/30">
                        <tr
                            v-for="item in bookings.data"
                            :key="item.ulid"
                            class="align-top hover:bg-[var(--surface)]/50"
                        >
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    class="font-bold tracking-wider text-foreground tabular-nums"
                                >
                                    {{ formatBookingCode(item.code) }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-semibold text-foreground">
                                    {{ item.customer?.name ?? '-' }}
                                </p>
                                <p
                                    v-if="item.customer?.email"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ item.customer.email }}
                                </p>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-semibold text-foreground">
                                    {{
                                        item.showtime?.film?.title ??
                                        'Film dihapus'
                                    }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ item.cinema?.name ?? '-' }},
                                    {{ item.showtime?.studio?.name ?? '-' }}
                                </p>
                                <p
                                    v-if="item.showtime"
                                    class="text-xs text-muted-foreground tabular-nums"
                                >
                                    <DateTimeWib
                                        :value="item.showtime.starts_at"
                                        format="datetime"
                                    />
                                </p>
                            </td>
                            <td
                                class="px-4 py-3 text-xs font-semibold text-foreground tabular-nums"
                            >
                                {{ item.seats.join(', ') || '-' }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    :class="[
                                        'inline-flex items-center gap-1.5 rounded-md border px-2 py-0.5 text-xs font-semibold',
                                        statusMeta(item.status).classes,
                                    ]"
                                >
                                    <component
                                        :is="statusMeta(item.status).icon"
                                        class="size-3.5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span>{{
                                        statusMeta(item.status).label
                                    }}</span>
                                </span>
                            </td>
                            <td
                                class="px-4 py-3 text-right font-bold whitespace-nowrap text-foreground tabular-nums"
                            >
                                <MoneyText :value="item.total_amount" />
                            </td>
                            <td
                                class="px-4 py-3 text-xs whitespace-nowrap text-muted-foreground tabular-nums"
                            >
                                <DateTimeWib
                                    v-if="item.created_at"
                                    :value="item.created_at"
                                    format="datetime"
                                />
                                <span v-else>-</span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <Link
                                    :href="bookingsShow(item.ulid)"
                                    class="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-border/60 bg-background px-3 text-xs font-semibold text-foreground hover:bg-[var(--surface)]"
                                >
                                    <Eye class="size-3.5" aria-hidden="true" />
                                    <span>Detail</span>
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <PaginationBar
                :meta="bookings.meta"
                item-label="pesanan"
                @change="(page) => visit(buildQuery({ page }))"
            />
        </template>

        <EmptyState
            v-else
            :title="
                hasActiveFilters
                    ? 'Tidak ada pesanan yang cocok'
                    : 'Belum ada pesanan masuk'
            "
            :description="
                hasActiveFilters
                    ? 'Coba ubah kode booking, status, jadwal, atau rentang tanggal.'
                    : 'Pesanan dari pengunjung akan muncul di sini setelah kursi dikunci.'
            "
            :action-label="hasActiveFilters ? 'Hapus Filter' : undefined"
            @action="resetFilters"
        />
    </div>
</template>
