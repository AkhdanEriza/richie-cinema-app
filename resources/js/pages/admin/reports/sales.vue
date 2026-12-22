<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { ArrowDownUp, Download, Info } from '@lucide/vue';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import KpiCard from '@/components/admin/KpiCard.vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SkeletonBlock from '@/components/SkeletonBlock.vue';
import {
    formatDateTimeWib,
    formatRupiah,
    formatStudioType,
    toWibDateString,
} from '@/composables/useFormatters';
import { sales as adminReportsSales } from '@/routes/admin/reports';
import { exportMethod as adminReportsSalesExport } from '@/routes/admin/reports/sales';
import type {
    AdminPageContext,
    AdminSalesReportCinemaRow,
    AdminSalesReportDailyPoint,
    AdminSalesReportFilmRow,
    AdminSalesReportFilters,
    AdminSalesReportOptions,
    AdminSalesReportShowtimePagination,
    AdminSalesReportSummary,
    AdminSalesReportView,
} from '@/types/admin';

const ChartLine = defineAsyncComponent(
    () => import('@/components/admin/ChartLine.vue'),
);
const ChartBar = defineAsyncComponent(
    () => import('@/components/admin/ChartBar.vue'),
);

const props = defineProps<{
    view: AdminSalesReportView;
    filters: AdminSalesReportFilters;
    options: AdminSalesReportOptions;
    summary: AdminSalesReportSummary | null;
    daily_series: AdminSalesReportDailyPoint[];
    films_report: AdminSalesReportFilmRow[];
    top_films: AdminSalesReportFilmRow[];
    cinemas_report: AdminSalesReportCinemaRow[];
    showtimes_report: AdminSalesReportShowtimePagination | null;
    can_view_cinemas: boolean;
    max_days: number;
    admin: AdminPageContext;
}>();

const page = usePage();

const fromInput = ref(props.filters.from);
const toInput = ref(props.filters.to);
const cinemaInput = ref(props.filters.cinema ?? '');
const filmInput = ref(props.filters.film ?? '');
const studioTypeInput = ref(props.filters.studio_type ?? '');

const loading = ref(false);
const hasError = ref(false);
const lastQuery = ref<Record<string, string | number>>({});

const parseServerNowMs = (): number => {
    const raw = page.props.server_now as string | undefined;
    const parsed = raw ? Date.parse(raw) : Number.NaN;

    return Number.isNaN(parsed) ? Date.now() : parsed;
};

let serverNowAnchorMs = parseServerNowMs();
let clientAnchorMs = Date.now();

watch(
    () => page.props.server_now,
    () => {
        serverNowAnchorMs = parseServerNowMs();
        clientAnchorMs = Date.now();
    },
);

watch(
    () => props.filters,
    (next) => {
        fromInput.value = next.from;
        toInput.value = next.to;
        cinemaInput.value = next.cinema ?? '';
        filmInput.value = next.film ?? '';
        studioTypeInput.value = next.studio_type ?? '';
    },
);

const validationErrors = computed<Record<string, string>>(() => {
    const raw = page.props.errors as Record<string, string> | undefined;

    return raw ?? {};
});

const errorMessages = computed<string[]>(() =>
    Object.values(validationErrors.value).filter((msg) => Boolean(msg)),
);

const scopeLabel = computed(() => {
    if (!props.can_view_cinemas) {
        return props.admin.cinema_name ?? 'Bioskop tugas kamu';
    }

    if (props.filters.cinema) {
        const match = props.options.cinemas.find(
            (cinema) => cinema.slug === props.filters.cinema,
        );

        return match ? match.name : props.filters.cinema;
    }

    return 'Seluruh bioskop';
});

const tabs = computed<Array<{ key: AdminSalesReportView; label: string }>>(
    () => {
        const items: Array<{ key: AdminSalesReportView; label: string }> = [
            { key: 'summary', label: 'Ringkasan' },
            { key: 'films', label: 'Per Film' },
        ];

        if (props.can_view_cinemas) {
            items.push({ key: 'cinemas', label: 'Per Bioskop' });
        }

        items.push({ key: 'showtimes', label: 'Per Jadwal' });

        return items;
    },
);

const activeExportQuery = computed<Record<string, string | number>>(() => {
    const query: Record<string, string | number> = {
        view: props.view,
        from: props.filters.from,
        to: props.filters.to,
    };

    if (props.can_view_cinemas && props.filters.cinema) {
        query.cinema = props.filters.cinema;
    }
    if (props.filters.film) {
        query.film = props.filters.film;
    }
    if (props.filters.studio_type) {
        query.studio_type = props.filters.studio_type;
    }
    if (props.view !== 'summary') {
        query.sort = props.filters.sort;
        query.direction = props.filters.direction;
    }

    return query;
});

const exportUrl = computed(
    () => adminReportsSalesExport({ query: activeExportQuery.value }).url,
);

const isSummaryCompletelyEmpty = computed(
    () =>
        props.summary !== null &&
        props.summary.paid_orders === 0 &&
        props.summary.total_capacity === 0,
);

function buildQuery(
    overrides: Partial<{
        view: AdminSalesReportView;
        from: string;
        to: string;
        cinema: string;
        film: string;
        studio_type: string;
        sort: string;
        direction: 'asc' | 'desc';
        page: number;
    }> = {},
): Record<string, string | number> {
    const nextView = overrides.view ?? props.view;
    const query: Record<string, string | number> = {
        view: nextView,
        from: overrides.from ?? fromInput.value,
        to: overrides.to ?? toInput.value,
    };

    const nextCinema =
        overrides.cinema !== undefined ? overrides.cinema : cinemaInput.value;
    if (props.can_view_cinemas && nextCinema) {
        query.cinema = nextCinema;
    }

    const nextFilm =
        overrides.film !== undefined ? overrides.film : filmInput.value;
    if (nextFilm) {
        query.film = nextFilm;
    }

    const nextStudioType =
        overrides.studio_type !== undefined
            ? overrides.studio_type
            : studioTypeInput.value;
    if (nextStudioType) {
        query.studio_type = nextStudioType;
    }

    if (overrides.sort !== undefined) {
        query.sort = overrides.sort;
    } else if (nextView === props.view && props.view !== 'summary') {
        query.sort = props.filters.sort;
    }

    if (overrides.direction !== undefined) {
        query.direction = overrides.direction;
    } else if (nextView === props.view && props.view !== 'summary') {
        query.direction = props.filters.direction;
    }

    if (overrides.page !== undefined && overrides.page > 1) {
        query.page = overrides.page;
    }

    if (props.filters.per_page !== 20) {
        query.per_page = props.filters.per_page;
    }

    return query;
}

function visit(query: Record<string, string | number>): void {
    lastQuery.value = query;
    hasError.value = false;

    router.get(adminReportsSales({ query }), undefined, {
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
            // 422 validation errors are shown inline on the filter form.
            hasError.value = false;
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

function applyFilters(): void {
    visit(buildQuery({ page: 1 }));
}

function resetFilters(): void {
    cinemaInput.value = '';
    filmInput.value = '';
    studioTypeInput.value = '';
    visit({ view: props.view });
}

function applyPresetDays(days: number): void {
    const currentServerMs = serverNowAnchorMs + (Date.now() - clientAnchorMs);
    const todayYmd = toWibDateString(new Date(currentServerMs).toISOString());
    const todayDate = new Date(`${todayYmd}T00:00:00+07:00`);
    const fromDate = new Date(
        todayDate.getTime() - (days - 1) * 24 * 60 * 60 * 1000,
    );
    const fromYmd = toWibDateString(fromDate.toISOString());

    fromInput.value = fromYmd;
    toInput.value = todayYmd;

    visit(buildQuery({ from: fromYmd, to: todayYmd, page: 1 }));
}

function switchTab(nextView: AdminSalesReportView): void {
    if (nextView === props.view) {
        return;
    }

    visit(
        buildQuery({
            view: nextView,
            from: props.filters.from,
            to: props.filters.to,
            cinema: props.filters.cinema ?? '',
            film: props.filters.film ?? '',
            studio_type: props.filters.studio_type ?? '',
            sort: undefined,
            direction: undefined,
            page: 1,
        }),
    );
}

function toggleSort(column: string): void {
    const nextDirection: 'asc' | 'desc' =
        props.filters.sort === column && props.filters.direction === 'asc'
            ? 'desc'
            : 'asc';

    visit(
        buildQuery({
            from: props.filters.from,
            to: props.filters.to,
            cinema: props.filters.cinema ?? '',
            film: props.filters.film ?? '',
            studio_type: props.filters.studio_type ?? '',
            sort: column,
            direction: nextDirection,
            page: 1,
        }),
    );
}

function ariaSortFor(column: string): 'ascending' | 'descending' | 'none' {
    if (props.filters.sort !== column) {
        return 'none';
    }

    return props.filters.direction === 'asc' ? 'ascending' : 'descending';
}

function changeShowtimesPage(nextPage: number): void {
    visit(
        buildQuery({
            from: props.filters.from,
            to: props.filters.to,
            cinema: props.filters.cinema ?? '',
            film: props.filters.film ?? '',
            studio_type: props.filters.studio_type ?? '',
            page: nextPage,
        }),
    );
}

function retryLastVisit(): void {
    visit(
        Object.keys(lastQuery.value).length > 0
            ? lastQuery.value
            : buildQuery(),
    );
}
</script>

<template>
    <Head title="Laporan Penjualan" />

    <div class="space-y-6">
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <h1
                    class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                >
                    Laporan Penjualan
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Ringkasan penjualan, okupansi studio, dan performa film
                    untuk {{ scopeLabel }} (periode {{ filters.from }} sampai
                    {{ filters.to }} WIB).
                </p>
            </div>

            <a
                :href="exportUrl"
                download
                class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
            >
                <Download class="size-4" aria-hidden="true" />
                <span>Ekspor CSV</span>
            </a>
        </div>

        <!-- Filter Bar -->
        <form
            class="space-y-4 rounded-2xl border border-border/40 bg-[var(--surface)] p-4 sm:p-5"
            aria-label="Filter laporan penjualan"
            @submit.prevent="applyFilters"
        >
            <div
                v-if="errorMessages.length > 0"
                role="alert"
                class="rounded-xl border border-[var(--danger)]/40 bg-[var(--danger-bg)] px-4 py-3 text-sm text-[var(--danger-text)]"
            >
                <p class="font-bold">Periksa kembali filter laporan:</p>
                <ul class="mt-1 list-disc space-y-0.5 pl-5">
                    <li v-for="(message, index) in errorMessages" :key="index">
                        {{ message }}
                    </li>
                </ul>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-semibold text-muted-foreground">
                    Periode cepat:
                </span>
                <button
                    v-for="preset in [7, 30, 90]"
                    :key="preset"
                    type="button"
                    class="inline-flex min-h-11 items-center justify-center rounded-lg border border-border/60 bg-background px-3.5 text-sm font-semibold text-foreground transition-colors hover:bg-[var(--primary-soft-bg)] hover:text-[var(--primary-soft-text)]"
                    @click="applyPresetDays(preset)"
                >
                    {{ preset }} Hari
                </button>
            </div>

            <div
                :class="[
                    'grid grid-cols-1 gap-4 sm:grid-cols-2',
                    can_view_cinemas ? 'lg:grid-cols-5' : 'lg:grid-cols-4',
                ]"
            >
                <div class="space-y-1.5">
                    <label
                        for="report-from"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Tanggal mulai (WIB)
                    </label>
                    <input
                        id="report-from"
                        v-model="fromInput"
                        type="date"
                        name="from"
                        :aria-invalid="Boolean(validationErrors.from)"
                        :aria-describedby="
                            validationErrors.from
                                ? 'report-from-error'
                                : undefined
                        "
                        class="min-h-11 w-full rounded-lg border border-border bg-background px-3 text-sm text-foreground tabular-nums"
                    />
                    <p
                        v-if="validationErrors.from"
                        id="report-from-error"
                        class="text-xs font-medium text-[var(--danger-text)]"
                    >
                        {{ validationErrors.from }}
                    </p>
                </div>

                <div class="space-y-1.5">
                    <label
                        for="report-to"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Tanggal selesai (WIB)
                    </label>
                    <input
                        id="report-to"
                        v-model="toInput"
                        type="date"
                        name="to"
                        :aria-invalid="Boolean(validationErrors.to)"
                        :aria-describedby="
                            validationErrors.to ? 'report-to-error' : undefined
                        "
                        class="min-h-11 w-full rounded-lg border border-border bg-background px-3 text-sm text-foreground tabular-nums"
                    />
                    <p
                        v-if="validationErrors.to"
                        id="report-to-error"
                        class="text-xs font-medium text-[var(--danger-text)]"
                    >
                        {{ validationErrors.to }}
                    </p>
                </div>

                <div v-if="can_view_cinemas" class="space-y-1.5">
                    <label
                        for="report-cinema"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Bioskop
                    </label>
                    <select
                        id="report-cinema"
                        v-model="cinemaInput"
                        name="cinema"
                        class="min-h-11 w-full rounded-lg border border-border bg-background px-3 text-sm text-foreground"
                    >
                        <option value="">Semua bioskop</option>
                        <option
                            v-for="cinema in options.cinemas"
                            :key="cinema.slug"
                            :value="cinema.slug"
                        >
                            {{ cinema.name }}
                        </option>
                    </select>
                </div>

                <div class="space-y-1.5">
                    <label
                        for="report-film"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Film
                    </label>
                    <select
                        id="report-film"
                        v-model="filmInput"
                        name="film"
                        class="min-h-11 w-full rounded-lg border border-border bg-background px-3 text-sm text-foreground"
                    >
                        <option value="">Semua film</option>
                        <option
                            v-for="film in options.films"
                            :key="film.slug"
                            :value="film.slug"
                        >
                            {{ film.title
                            }}{{ film.is_deleted ? ' (Dihapus)' : '' }}
                        </option>
                    </select>
                </div>

                <div class="space-y-1.5">
                    <label
                        for="report-studio-type"
                        class="block text-xs font-semibold text-foreground"
                    >
                        Tipe studio
                    </label>
                    <select
                        id="report-studio-type"
                        v-model="studioTypeInput"
                        name="studio_type"
                        class="min-h-11 w-full rounded-lg border border-border bg-background px-3 text-sm text-foreground"
                    >
                        <option value="">Semua tipe</option>
                        <option
                            v-for="studioType in options.studio_types"
                            :key="studioType.value"
                            :value="studioType.value"
                        >
                            {{ studioType.label }}
                        </option>
                    </select>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-xs text-muted-foreground">
                    Rentang maksimal {{ max_days }} hari. Data ekspor CSV tanpa
                    identitas pribadi pelanggan.
                </p>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center justify-center rounded-lg border border-border/60 bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:bg-background/80"
                        @click="resetFilters"
                    >
                        Atur Ulang
                    </button>
                    <button
                        type="submit"
                        :disabled="loading"
                        class="inline-flex min-h-11 items-center justify-center rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)] disabled:opacity-50"
                    >
                        Terapkan Filter
                    </button>
                </div>
            </div>
        </form>

        <!-- Time Base Note (OD-49) -->
        <aside
            class="flex items-start gap-2.5 rounded-xl border border-border/40 bg-[var(--info-bg)] px-4 py-3 text-xs leading-relaxed text-[var(--info-text)]"
        >
            <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <p>
                <strong>Catatan dasar waktu (WIB):</strong> omzet, tiket
                terjual, dan jumlah pesanan dihitung dari
                <strong>tanggal pembayaran</strong>. Okupansi dan tingkat
                kehadiran dihitung dari <strong>tanggal mulai jadwal</strong>.
                Konversi pembayaran dihitung dari tanggal pembuatan pesanan.
                Karena dasar waktunya berbeda, keduanya bisa selisih pada batas
                periode.
            </p>
        </aside>

        <!-- View Tabs -->
        <nav
            aria-label="Tampilan laporan penjualan"
            class="flex flex-wrap gap-2 border-b border-border/30 pb-3"
        >
            <button
                v-for="tab in tabs"
                :key="tab.key"
                type="button"
                :aria-pressed="view === tab.key"
                :class="[
                    'inline-flex min-h-11 items-center justify-center rounded-lg border-b-2 px-4 text-sm transition-colors',
                    view === tab.key
                        ? 'border-primary bg-[var(--primary-soft-bg)] font-bold text-[var(--primary-soft-text)]'
                        : 'border-transparent bg-background font-medium text-foreground hover:bg-[var(--surface)]',
                ]"
                @click="switchTab(tab.key)"
            >
                {{ tab.label }}
            </button>
        </nav>

        <ErrorState
            v-if="hasError"
            title="Laporan gagal dimuat"
            description="Terjadi gangguan saat mengambil data laporan. Coba muat ulang."
            @retry="retryLastVisit"
        />

        <SkeletonBlock v-else-if="loading" variant="showtime-list" :count="2" />

        <!-- SUMMARY VIEW -->
        <div v-else-if="view === 'summary' && summary" class="space-y-6">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <KpiCard
                    class="sm:col-span-2"
                    label="Omzet"
                    :value="formatRupiah(summary.revenue)"
                    hint="Pesanan lunas berdasarkan tanggal pembayaran (WIB)."
                    emphasis="primary"
                />
                <KpiCard
                    label="Tiket Terjual"
                    :value="String(summary.tickets_sold)"
                    hint="Total kursi pada pesanan lunas."
                />
                <KpiCard
                    label="Jumlah Pesanan"
                    :value="String(summary.paid_orders)"
                    hint="Pesanan berstatus lunas."
                />
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <KpiCard
                    label="Rata-rata Nilai Pesanan"
                    :value="formatRupiah(summary.average_order_value)"
                    hint="Omzet dibagi jumlah pesanan lunas."
                />
                <KpiCard
                    label="Okupansi Periode"
                    :value="`${summary.occupancy_percent}%`"
                    :hint="`${summary.total_sold_showtimes} dari ${summary.total_capacity} kursi aktif berdasarkan tanggal jadwal.`"
                />
                <KpiCard
                    label="Konversi Pembayaran"
                    :value="
                        summary.payment_conversion_percent === null
                            ? 'Belum ada data'
                            : `${summary.payment_conversion_percent}%`
                    "
                    :hint="`${summary.conversion_paid_count} lunas dari ${summary.conversion_finalized_count} pesanan selesai (lunas, kedaluwarsa, dibatalkan).`"
                />
                <KpiCard
                    label="Tingkat Kehadiran"
                    :value="
                        summary.attendance_rate_percent === null
                            ? 'Belum ada data'
                            : `${summary.attendance_rate_percent}%`
                    "
                    :hint="`${summary.used_tickets} tiket dipakai dari ${summary.issued_tickets} tiket pada jadwal yang sudah selesai.`"
                />
            </div>

            <EmptyState
                v-if="isSummaryCompletelyEmpty"
                title="Belum ada jadwal atau penjualan pada periode ini"
                description="Perluas rentang tanggal untuk meninjau data historis dari hari lain."
                action-label="Perluas ke 90 Hari"
                @action="applyPresetDays(90)"
            />

            <template v-else>
                <div
                    v-if="summary.paid_orders === 0"
                    class="flex flex-col gap-3 rounded-2xl border border-border/40 bg-[var(--surface)] p-4 sm:flex-row sm:items-center sm:justify-between"
                >
                    <p class="text-sm text-foreground">
                        Tidak ada penjualan lunas pada periode ini. Kartu omzet
                        bernilai Rp 0 dan grafik tampil datar.
                    </p>
                    <button
                        type="button"
                        class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-lg border border-border/60 bg-background px-4 text-sm font-semibold text-foreground hover:bg-[var(--primary-soft-bg)] hover:text-[var(--primary-soft-text)]"
                        @click="applyPresetDays(90)"
                    >
                        Perluas ke 90 Hari
                    </button>
                </div>

                <ChartLine
                    title="Bagaimana pergerakan omzet harian pada periode ini?"
                    subtitle="Hari tanpa penjualan lunas ditampilkan bernilai Rp 0 (WIB)."
                    :points="daily_series"
                />
            </template>
        </div>

        <!-- FILMS VIEW -->
        <div v-else-if="view === 'films'" class="space-y-6">
            <EmptyState
                v-if="films_report.length === 0"
                title="Belum ada performa film pada periode ini"
                description="Tidak ditemukan penjualan maupun jadwal film yang cocok dengan filter saat ini."
                action-label="Perluas ke 90 Hari"
                @action="applyPresetDays(90)"
            />

            <template v-else>
                <ChartBar
                    title="Film mana yang menghasilkan omzet tertinggi?"
                    subtitle="Menampilkan maksimal 10 film teratas berdasarkan omzet (WIB)."
                    :items="top_films"
                />

                <!-- Mobile Film Cards -->
                <div class="space-y-3 md:hidden">
                    <article
                        v-for="row in films_report"
                        :key="row.slug"
                        class="space-y-2 rounded-2xl border border-border/40 bg-background p-4"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <h3 class="text-base font-bold text-foreground">
                                {{ row.title }}
                            </h3>
                            <span
                                v-if="row.is_deleted"
                                class="inline-flex shrink-0 items-center rounded border border-border/50 bg-[var(--neutral-bg)] px-2 py-0.5 text-xs font-semibold text-[var(--neutral-text)]"
                            >
                                Dihapus
                            </span>
                        </div>
                        <dl class="grid grid-cols-2 gap-2 text-xs tabular-nums">
                            <div>
                                <dt class="text-muted-foreground">Omzet</dt>
                                <dd class="font-bold text-foreground">
                                    {{ formatRupiah(row.revenue) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    Tiket terjual
                                </dt>
                                <dd class="font-semibold text-foreground">
                                    {{ row.tickets }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    Jumlah jadwal
                                </dt>
                                <dd class="font-semibold text-foreground">
                                    {{ row.showtimes_count }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">Okupansi</dt>
                                <dd class="font-semibold text-foreground">
                                    {{ row.occupancy_percent }}%
                                </dd>
                            </div>
                        </dl>
                    </article>
                </div>

                <!-- Desktop Film Table -->
                <div
                    class="hidden overflow-x-auto rounded-2xl border border-border/40 bg-background md:block"
                >
                    <table class="w-full border-collapse text-left text-sm">
                        <caption class="sr-only">
                            Laporan penjualan dan okupansi per film
                        </caption>
                        <thead class="bg-[var(--surface)]">
                            <tr
                                class="border-b border-border/40 text-xs font-semibold text-muted-foreground"
                            >
                                <th
                                    scope="col"
                                    :aria-sort="ariaSortFor('title')"
                                    class="px-4 py-3"
                                >
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 font-semibold hover:text-foreground"
                                        @click="toggleSort('title')"
                                    >
                                        <span>Film</span>
                                        <ArrowDownUp
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </th>
                                <th
                                    scope="col"
                                    :aria-sort="ariaSortFor('showtimes_count')"
                                    class="px-4 py-3 text-right"
                                >
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 font-semibold hover:text-foreground"
                                        @click="toggleSort('showtimes_count')"
                                    >
                                        <span>Jadwal</span>
                                        <ArrowDownUp
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </th>
                                <th
                                    scope="col"
                                    :aria-sort="ariaSortFor('tickets')"
                                    class="px-4 py-3 text-right"
                                >
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 font-semibold hover:text-foreground"
                                        @click="toggleSort('tickets')"
                                    >
                                        <span>Tiket</span>
                                        <ArrowDownUp
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </th>
                                <th
                                    scope="col"
                                    :aria-sort="ariaSortFor('revenue')"
                                    class="px-4 py-3 text-right"
                                >
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 font-semibold hover:text-foreground"
                                        @click="toggleSort('revenue')"
                                    >
                                        <span>Omzet</span>
                                        <ArrowDownUp
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </th>
                                <th
                                    scope="col"
                                    :aria-sort="
                                        ariaSortFor('occupancy_percent')
                                    "
                                    class="px-4 py-3 text-right"
                                >
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 font-semibold hover:text-foreground"
                                        @click="toggleSort('occupancy_percent')"
                                    >
                                        <span>Okupansi</span>
                                        <ArrowDownUp
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in films_report"
                                :key="row.slug"
                                class="border-b border-border/20 last:border-b-0"
                            >
                                <th
                                    scope="row"
                                    class="px-4 py-3 font-semibold text-foreground"
                                >
                                    <span>{{ row.title }}</span>
                                    <span
                                        v-if="row.is_deleted"
                                        class="ml-2 inline-flex items-center rounded border border-border/50 bg-[var(--neutral-bg)] px-1.5 py-0.5 text-xs font-semibold text-[var(--neutral-text)]"
                                    >
                                        Dihapus
                                    </span>
                                </th>
                                <td
                                    class="px-4 py-3 text-right text-foreground tabular-nums"
                                >
                                    {{ row.showtimes_count }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right text-foreground tabular-nums"
                                >
                                    {{ row.tickets }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right font-bold whitespace-nowrap text-foreground tabular-nums"
                                >
                                    {{ formatRupiah(row.revenue) }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right whitespace-nowrap text-foreground tabular-nums"
                                >
                                    {{ row.occupancy_percent }}%
                                    <span
                                        class="block text-xs text-muted-foreground"
                                    >
                                        {{ row.sold_showtimes }}/{{
                                            row.capacity
                                        }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </div>

        <!-- CINEMAS VIEW (Super Admin Only) -->
        <div
            v-else-if="view === 'cinemas' && can_view_cinemas"
            class="space-y-4"
        >
            <EmptyState
                v-if="cinemas_report.length === 0"
                title="Belum ada data bioskop"
                description="Coba atur ulang filter untuk melihat perbandingan seluruh bioskop."
                action-label="Atur Ulang Filter"
                @action="resetFilters"
            />

            <template v-else>
                <!-- Mobile Cinema Cards -->
                <div class="space-y-3 md:hidden">
                    <article
                        v-for="row in cinemas_report"
                        :key="row.slug"
                        class="space-y-2 rounded-2xl border border-border/40 bg-background p-4"
                    >
                        <h3 class="text-base font-bold text-foreground">
                            {{ row.name }}
                        </h3>
                        <dl class="grid grid-cols-2 gap-2 text-xs tabular-nums">
                            <div>
                                <dt class="text-muted-foreground">Omzet</dt>
                                <dd class="font-bold text-foreground">
                                    {{ formatRupiah(row.revenue) }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    Tiket terjual
                                </dt>
                                <dd class="font-semibold text-foreground">
                                    {{ row.tickets }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">
                                    Jumlah jadwal
                                </dt>
                                <dd class="font-semibold text-foreground">
                                    {{ row.showtimes_count }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">Okupansi</dt>
                                <dd class="font-semibold text-foreground">
                                    {{ row.occupancy_percent }}%
                                </dd>
                            </div>
                        </dl>
                    </article>
                </div>

                <!-- Desktop Cinema Table -->
                <div
                    class="hidden overflow-x-auto rounded-2xl border border-border/40 bg-background md:block"
                >
                    <table class="w-full border-collapse text-left text-sm">
                        <caption class="sr-only">
                            Perbandingan penjualan dan okupansi seluruh bioskop
                        </caption>
                        <thead class="bg-[var(--surface)]">
                            <tr
                                class="border-b border-border/40 text-xs font-semibold text-muted-foreground"
                            >
                                <th
                                    scope="col"
                                    :aria-sort="ariaSortFor('name')"
                                    class="px-4 py-3"
                                >
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 font-semibold hover:text-foreground"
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
                                    :aria-sort="ariaSortFor('showtimes_count')"
                                    class="px-4 py-3 text-right"
                                >
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 font-semibold hover:text-foreground"
                                        @click="toggleSort('showtimes_count')"
                                    >
                                        <span>Jadwal</span>
                                        <ArrowDownUp
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </th>
                                <th
                                    scope="col"
                                    :aria-sort="ariaSortFor('tickets')"
                                    class="px-4 py-3 text-right"
                                >
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 font-semibold hover:text-foreground"
                                        @click="toggleSort('tickets')"
                                    >
                                        <span>Tiket</span>
                                        <ArrowDownUp
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </th>
                                <th
                                    scope="col"
                                    :aria-sort="ariaSortFor('revenue')"
                                    class="px-4 py-3 text-right"
                                >
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 font-semibold hover:text-foreground"
                                        @click="toggleSort('revenue')"
                                    >
                                        <span>Omzet</span>
                                        <ArrowDownUp
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </th>
                                <th
                                    scope="col"
                                    :aria-sort="
                                        ariaSortFor('occupancy_percent')
                                    "
                                    class="px-4 py-3 text-right"
                                >
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 font-semibold hover:text-foreground"
                                        @click="toggleSort('occupancy_percent')"
                                    >
                                        <span>Okupansi</span>
                                        <ArrowDownUp
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in cinemas_report"
                                :key="row.slug"
                                class="border-b border-border/20 last:border-b-0"
                            >
                                <th
                                    scope="row"
                                    class="px-4 py-3 font-semibold text-foreground"
                                >
                                    {{ row.name }}
                                </th>
                                <td
                                    class="px-4 py-3 text-right text-foreground tabular-nums"
                                >
                                    {{ row.showtimes_count }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right text-foreground tabular-nums"
                                >
                                    {{ row.tickets }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right font-bold whitespace-nowrap text-foreground tabular-nums"
                                >
                                    {{ formatRupiah(row.revenue) }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right whitespace-nowrap text-foreground tabular-nums"
                                >
                                    {{ row.occupancy_percent }}%
                                    <span
                                        class="block text-xs text-muted-foreground"
                                    >
                                        {{ row.sold_showtimes }}/{{
                                            row.capacity
                                        }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </div>

        <!-- SHOWTIMES VIEW -->
        <div
            v-else-if="view === 'showtimes' && showtimes_report"
            class="space-y-4"
        >
            <EmptyState
                v-if="showtimes_report.data.length === 0"
                title="Belum ada jadwal pada periode ini"
                description="Perluas rentang tanggal atau ubah filter film dan tipe studio."
                action-label="Perluas ke 90 Hari"
                @action="applyPresetDays(90)"
            />

            <template v-else>
                <!-- Mobile Showtime Cards -->
                <div class="space-y-3 md:hidden">
                    <article
                        v-for="row in showtimes_report.data"
                        :key="row.ulid"
                        class="space-y-2 rounded-2xl border border-border/40 bg-background p-4"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p
                                    class="text-xs font-bold text-primary tabular-nums"
                                >
                                    {{ formatDateTimeWib(row.starts_at) }}
                                </p>
                                <h3
                                    class="mt-0.5 text-base font-bold text-foreground"
                                >
                                    {{ row.film_title }}
                                </h3>
                                <p class="text-xs text-muted-foreground">
                                    {{ row.studio_name }} ({{
                                        formatStudioType(row.studio_type)
                                    }})<template v-if="can_view_cinemas"
                                        >, {{ row.cinema_name }}</template
                                    >
                                </p>
                            </div>
                            <span
                                v-if="
                                    row.film_is_deleted ||
                                    row.showtime_is_deleted
                                "
                                class="inline-flex shrink-0 items-center rounded border border-border/50 bg-[var(--neutral-bg)] px-2 py-0.5 text-xs font-semibold text-[var(--neutral-text)]"
                            >
                                Dihapus
                            </span>
                        </div>
                        <dl class="grid grid-cols-3 gap-2 text-xs tabular-nums">
                            <div>
                                <dt class="text-muted-foreground">Terjual</dt>
                                <dd class="font-semibold text-foreground">
                                    {{ row.sold }}/{{ row.capacity }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">Okupansi</dt>
                                <dd class="font-semibold text-foreground">
                                    {{ row.occupancy_percent }}%
                                </dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">Omzet</dt>
                                <dd class="font-bold text-foreground">
                                    {{ formatRupiah(row.revenue) }}
                                </dd>
                            </div>
                        </dl>
                    </article>
                </div>

                <!-- Desktop Showtime Table -->
                <div
                    class="hidden overflow-x-auto rounded-2xl border border-border/40 bg-background md:block"
                >
                    <table class="w-full border-collapse text-left text-sm">
                        <caption class="sr-only">
                            Laporan penjualan dan okupansi per jadwal tayang
                        </caption>
                        <thead class="bg-[var(--surface)]">
                            <tr
                                class="border-b border-border/40 text-xs font-semibold text-muted-foreground"
                            >
                                <th
                                    scope="col"
                                    :aria-sort="ariaSortFor('starts_at')"
                                    class="px-4 py-3"
                                >
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 font-semibold hover:text-foreground"
                                        @click="toggleSort('starts_at')"
                                    >
                                        <span>Jadwal (WIB)</span>
                                        <ArrowDownUp
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </th>
                                <th
                                    scope="col"
                                    :aria-sort="ariaSortFor('film_title')"
                                    class="px-4 py-3"
                                >
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 font-semibold hover:text-foreground"
                                        @click="toggleSort('film_title')"
                                    >
                                        <span>Film</span>
                                        <ArrowDownUp
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </th>
                                <th scope="col" class="px-4 py-3">Studio</th>
                                <th scope="col" class="px-4 py-3 text-right">
                                    Kapasitas
                                </th>
                                <th
                                    scope="col"
                                    :aria-sort="ariaSortFor('sold')"
                                    class="px-4 py-3 text-right"
                                >
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 font-semibold hover:text-foreground"
                                        @click="toggleSort('sold')"
                                    >
                                        <span>Terjual</span>
                                        <ArrowDownUp
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </th>
                                <th
                                    scope="col"
                                    :aria-sort="ariaSortFor('occupancy')"
                                    class="px-4 py-3 text-right"
                                >
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 font-semibold hover:text-foreground"
                                        @click="toggleSort('occupancy')"
                                    >
                                        <span>Okupansi</span>
                                        <ArrowDownUp
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </th>
                                <th
                                    scope="col"
                                    :aria-sort="ariaSortFor('revenue')"
                                    class="px-4 py-3 text-right"
                                >
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 font-semibold hover:text-foreground"
                                        @click="toggleSort('revenue')"
                                    >
                                        <span>Omzet</span>
                                        <ArrowDownUp
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in showtimes_report.data"
                                :key="row.ulid"
                                class="border-b border-border/20 last:border-b-0"
                            >
                                <td
                                    class="px-4 py-3 whitespace-nowrap text-foreground tabular-nums"
                                >
                                    <span>{{
                                        formatDateTimeWib(row.starts_at)
                                    }}</span>
                                    <span
                                        v-if="row.showtime_is_deleted"
                                        class="ml-2 inline-flex items-center rounded border border-border/50 bg-[var(--neutral-bg)] px-1.5 py-0.5 text-xs font-semibold text-[var(--neutral-text)]"
                                    >
                                        Dihapus
                                    </span>
                                </td>
                                <th
                                    scope="row"
                                    class="px-4 py-3 font-semibold text-foreground"
                                >
                                    <span>{{ row.film_title }}</span>
                                    <span
                                        v-if="row.film_is_deleted"
                                        class="ml-2 inline-flex items-center rounded border border-border/50 bg-[var(--neutral-bg)] px-1.5 py-0.5 text-xs font-semibold text-[var(--neutral-text)]"
                                    >
                                        Dihapus
                                    </span>
                                </th>
                                <td class="px-4 py-3 text-foreground">
                                    <span class="font-medium">{{
                                        row.studio_name
                                    }}</span>
                                    <span
                                        class="block text-xs text-muted-foreground"
                                    >
                                        {{ formatStudioType(row.studio_type)
                                        }}<template v-if="can_view_cinemas">
                                            , {{ row.cinema_name }}</template
                                        >
                                    </span>
                                </td>
                                <td
                                    class="px-4 py-3 text-right text-foreground tabular-nums"
                                >
                                    {{ row.capacity }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right text-foreground tabular-nums"
                                >
                                    {{ row.sold }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right whitespace-nowrap text-foreground tabular-nums"
                                >
                                    {{ row.occupancy_percent }}%
                                </td>
                                <td
                                    class="px-4 py-3 text-right font-bold whitespace-nowrap text-foreground tabular-nums"
                                >
                                    {{ formatRupiah(row.revenue) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <PaginationBar
                    :meta="showtimes_report.meta"
                    item-label="jadwal"
                    @change="changeShowtimesPage"
                />
            </template>
        </div>
    </div>
</template>
