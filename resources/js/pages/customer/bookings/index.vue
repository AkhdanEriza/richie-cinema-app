<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Building2,
    Calendar,
    CheckCircle2,
    Clock,
    Film as FilmIcon,
    Hourglass,
    XCircle,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import FlashMessages from '@/components/admin/FlashMessages.vue';
import DateTimeWib from '@/components/DateTimeWib.vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import MoneyText from '@/components/MoneyText.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SkeletonBlock from '@/components/SkeletonBlock.vue';
import { formatAgeRating, formatStudioType } from '@/composables/useFormatters';
import {
    index as bookingsIndex,
    show as bookingsShow,
} from '@/routes/bookings';
import { index as filmsIndex } from '@/routes/films';
import type {
    BookingStatus,
    CustomerBooking,
    CustomerBookingIndexFilters,
} from '@/types/booking';
import type { Paginated } from '@/types/catalog';

const props = defineProps<{
    bookings: Paginated<CustomerBooking>;
    filters: CustomerBookingIndexFilters;
    server_now: string;
}>();

const loading = ref(false);
const hasError = ref(false);
const lastParams = ref<Record<string, string | number>>({});

const statusOptions: Array<{ value: BookingStatus | null; label: string }> = [
    { value: null, label: 'Semua' },
    { value: 'pending_payment', label: 'Menunggu pembayaran' },
    { value: 'paid', label: 'Lunas' },
    { value: 'expired', label: 'Kedaluwarsa' },
    { value: 'cancelled', label: 'Dibatalkan' },
];

const serverNowMs = computed(() => Date.parse(props.server_now));

function formatCode(code: string): string {
    return code.replace(/^(.{4})(.+)$/, '$1 $2');
}

function getStatusMeta(status: BookingStatus) {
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

function isPendingExpired(booking: CustomerBooking): boolean {
    if (booking.status !== 'pending_payment') {
        return false;
    }

    const expiresMs = Date.parse(booking.expires_at);

    return (
        Number.isFinite(expiresMs) &&
        Number.isFinite(serverNowMs.value) &&
        expiresMs <= serverNowMs.value
    );
}

function getActionMeta(booking: CustomerBooking): {
    label: string;
    primary: boolean;
} {
    if (booking.status === 'pending_payment' && !isPendingExpired(booking)) {
        return {
            label: 'Lanjutkan Pembayaran',
            primary: true,
        };
    }

    if (booking.status === 'paid') {
        return {
            label: 'Lihat E-Tiket',
            primary: true,
        };
    }

    return {
        label: 'Lihat Detail',
        primary: false,
    };
}

function buildQuery(
    status: BookingStatus | null,
    page = 1,
): Record<string, string | number> {
    const query: Record<string, string | number> = {};

    if (status !== null) {
        query.status = status;
    }

    if (page > 1) {
        query.page = page;
    }

    return query;
}

function visitWithParams(params: Record<string, string | number>): void {
    lastParams.value = params;
    hasError.value = false;

    router.get(bookingsIndex({ query: params }), undefined, {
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

function selectStatus(status: BookingStatus | null): void {
    visitWithParams(buildQuery(status, 1));
}

function handlePageChange(page: number): void {
    visitWithParams(buildQuery(props.filters.status, page));
}
</script>

<template>
    <Head title="Pesanan Saya">
        <meta
            head-key="description"
            name="description"
            content="Daftar riwayat pesanan tiket bioskop, status pembayaran, dan akses e-tiket kamu di Richie Cinema."
        />
    </Head>

    <div
        class="mx-auto w-full max-w-[1200px] space-y-6 px-4 pt-6 pb-24 sm:px-6 sm:pb-10"
    >
        <div class="flex flex-wrap items-end justify-between gap-2">
            <div>
                <h1
                    id="bookings-heading"
                    class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                >
                    Pesanan Saya
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Lihat status pembayaran, jadwal tayang, dan e-tiket pesanan
                    kamu.
                </p>
            </div>

            <p class="text-sm font-semibold text-muted-foreground tabular-nums">
                {{ bookings.meta.total }} pesanan
            </p>
        </div>

        <FlashMessages />

        <div
            role="group"
            aria-label="Filter status pesanan"
            class="flex flex-wrap gap-2"
        >
            <button
                v-for="option in statusOptions"
                :key="option.value ?? 'all'"
                type="button"
                :aria-pressed="filters.status === option.value"
                :class="
                    filters.status === option.value
                        ? 'inline-flex min-h-11 cursor-pointer items-center justify-center rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors'
                        : 'inline-flex min-h-11 cursor-pointer items-center justify-center rounded-lg border border-border/60 bg-background px-4 text-sm font-medium text-foreground transition-colors hover:bg-[var(--surface)]'
                "
                @click="selectStatus(option.value)"
            >
                {{ option.label }}
            </button>
        </div>

        <SkeletonBlock v-if="loading" variant="booking-list" :count="4" />

        <ErrorState
            v-else-if="hasError"
            title="Gagal memuat riwayat pesanan"
            description="Daftar pesanan belum berhasil dimuat. Coba muat ulang sekarang."
            @retry="visitWithParams(lastParams)"
        />

        <template v-else-if="bookings.data.length > 0">
            <ul class="space-y-4" aria-label="Daftar pesanan">
                <li
                    v-for="booking in bookings.data"
                    :key="booking.ulid"
                    class="flex flex-col gap-4 rounded-2xl border border-border/40 bg-background p-4 sm:flex-row sm:items-stretch sm:p-5"
                >
                    <div class="flex min-w-0 flex-1 gap-4">
                        <div
                            class="h-[120px] w-[80px] shrink-0 overflow-hidden rounded-lg border border-border/30 bg-[var(--surface)]"
                        >
                            <img
                                v-if="booking.showtime.film.poster_url"
                                :src="booking.showtime.film.poster_url"
                                :alt="`Poster ${booking.showtime.film.title}`"
                                width="80"
                                height="120"
                                loading="lazy"
                                class="aspect-[2/3] h-full w-full object-cover"
                            />
                            <div
                                v-else
                                class="flex h-full w-full items-center justify-center text-muted-foreground"
                                aria-hidden="true"
                            >
                                <FilmIcon class="size-6" />
                            </div>
                        </div>

                        <div class="min-w-0 flex-1 space-y-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    :class="[
                                        'inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs font-semibold',
                                        getStatusMeta(booking.status).classes,
                                    ]"
                                >
                                    <component
                                        :is="getStatusMeta(booking.status).icon"
                                        class="size-3.5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span>{{
                                        getStatusMeta(booking.status).label
                                    }}</span>
                                </span>
                                <span
                                    class="rounded-md bg-[var(--surface)] px-2 py-0.5 text-xs font-semibold text-foreground"
                                >
                                    {{
                                        formatAgeRating(
                                            booking.showtime.film.age_rating,
                                        )
                                    }}
                                </span>
                                <span
                                    class="text-xs font-semibold tracking-wider text-muted-foreground tabular-nums"
                                >
                                    {{ formatCode(booking.code) }}
                                </span>
                            </div>

                            <h2
                                class="text-base leading-snug font-bold text-foreground sm:text-lg"
                            >
                                {{ booking.showtime.film.title }}
                            </h2>

                            <div
                                class="space-y-1 text-sm text-muted-foreground"
                            >
                                <p class="flex items-center gap-1.5">
                                    <Building2
                                        class="size-4 shrink-0 text-primary"
                                        aria-hidden="true"
                                    />
                                    <span class="min-w-0 truncate">
                                        {{ booking.showtime.cinema.name }} ·
                                        {{ booking.showtime.studio.name }} ({{
                                            formatStudioType(
                                                booking.showtime.studio.type,
                                            )
                                        }})
                                    </span>
                                </p>
                                <p
                                    class="flex flex-wrap items-center gap-1.5 tabular-nums"
                                >
                                    <Calendar
                                        class="size-4 shrink-0 text-primary"
                                        aria-hidden="true"
                                    />
                                    <DateTimeWib
                                        :value="booking.showtime.starts_at"
                                        format="datetime"
                                    />
                                </p>
                            </div>

                            <p class="text-xs text-muted-foreground sm:text-sm">
                                Kursi:
                                <span
                                    class="font-semibold text-foreground tabular-nums"
                                >
                                    {{ booking.seats.join(', ') }}
                                </span>
                                ({{ booking.seat_count }} kursi)
                            </p>

                            <p
                                v-if="booking.status === 'pending_payment'"
                                class="text-xs font-medium text-[var(--warning-text)] tabular-nums"
                            >
                                <template v-if="isPendingExpired(booking)">
                                    Batas waktu pembayaran berakhir
                                </template>
                                <template v-else>
                                    Batas bayar:
                                    <DateTimeWib
                                        :value="booking.expires_at"
                                        format="datetime"
                                    />
                                </template>
                            </p>
                        </div>
                    </div>

                    <div
                        class="flex flex-col justify-between gap-3 border-t border-border/30 pt-3 sm:min-w-[200px] sm:items-end sm:border-t-0 sm:border-l sm:pt-0 sm:pl-5"
                    >
                        <div class="sm:text-right">
                            <p class="text-xs text-muted-foreground">
                                Total bayar
                            </p>
                            <p
                                class="text-base font-bold text-primary tabular-nums sm:text-lg"
                            >
                                <MoneyText :value="booking.total_amount" />
                            </p>
                        </div>

                        <Link
                            :href="bookingsShow(booking.ulid)"
                            :class="
                                getActionMeta(booking).primary
                                    ? 'inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)] sm:w-auto'
                                    : 'inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-border/60 bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:bg-[var(--surface)] sm:w-auto'
                            "
                        >
                            {{ getActionMeta(booking).label }}
                        </Link>
                    </div>
                </li>
            </ul>

            <PaginationBar
                :meta="bookings.meta"
                item-label="pesanan"
                @change="handlePageChange"
            />
        </template>

        <EmptyState
            v-else-if="filters.status !== null"
            title="Belum ada pesanan dengan status ini"
            description="Tidak ada pesanan kamu yang cocok dengan filter status yang dipilih."
            action-label="Lihat Semua Pesanan"
            @action="selectStatus(null)"
        />

        <EmptyState
            v-else
            title="Kamu belum punya pesanan tiket"
            description="Pilih film dan kursi favorit kamu di Richie Cinema untuk mulai memesan."
            action-label="Jelajahi Film"
            :action-href="filmsIndex()"
        />
    </div>
</template>
