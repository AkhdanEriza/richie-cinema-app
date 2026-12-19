<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Building2,
    Calendar,
    ChevronRight,
    Clock,
    Info,
    RefreshCw,
} from '@lucide/vue';
import { computed, onMounted, onUnmounted, watch } from 'vue';
import FlashMessages from '@/components/admin/FlashMessages.vue';
import SeatLegend from '@/components/booking/SeatLegend.vue';
import SeatMap from '@/components/booking/SeatMap.vue';
import SeatSummary from '@/components/booking/SeatSummary.vue';
import DateTimeWib from '@/components/DateTimeWib.vue';
import EmptyState from '@/components/EmptyState.vue';
import MoneyText from '@/components/MoneyText.vue';
import { formatAgeRating, formatStudioType } from '@/composables/useFormatters';
import { usePolling } from '@/composables/usePolling';
import { useSeatSelection } from '@/composables/useSeatSelection';
import { home, login } from '@/routes';
import {
    show as bookingsShow,
    store as bookingsStore,
} from '@/routes/bookings';
import { show as cinemaShow } from '@/routes/cinemas';
import { index as filmsIndex, show as filmShow } from '@/routes/films';
import { notice as verificationNotice } from '@/routes/verification';
import type {
    PendingBookingRef,
    SeatState,
    ShowtimeSeatMapShowtime,
    ShowtimeSeatMapStudio,
} from '@/types/booking';

const props = defineProps<{
    showtime: ShowtimeSeatMapShowtime;
    studio: ShowtimeSeatMapStudio;
    seats: SeatState[];
    max_seats: number;
    price_per_seat: number;
    is_bookable: boolean;
    seat_hold_minutes: number;
    booking_close_minutes_before: number;
    poll_interval_seconds: number;
    pending_booking: PendingBookingRef | null;
    server_now: string;
}>();

const page = usePage();
const authUser = computed(() => page.props.auth?.user ?? null);
const flashConflicts = computed(() => {
    const conflicts = page.props.flash?.conflicts;

    return Array.isArray(conflicts)
        ? conflicts.filter((item): item is string => typeof item === 'string')
        : [];
});

const selection = useSeatSelection(
    () => props.max_seats,
    () => props.seats,
);

const holdForm = useForm({
    seats: [] as string[],
});

const polling = usePolling({
    only: ['seats'],
    intervalSeconds: () => props.poll_interval_seconds,
    stopWhen: () => !props.is_bookable,
});

watch(
    flashConflicts,
    (conflicts) => {
        if (conflicts.length > 0) {
            selection.applyServerConflicts(conflicts);
        }
    },
    { immediate: true },
);

function handlePageShow(event: PageTransitionEvent): void {
    if (event.persisted && props.is_bookable) {
        polling.triggerNow();
    }
}

onMounted(() => {
    window.addEventListener('pageshow', handlePageShow);
});

onUnmounted(() => {
    window.removeEventListener('pageshow', handlePageShow);
});

const isSelectionDisabled = computed(
    () =>
        !props.is_bookable ||
        props.seats.length === 0 ||
        props.pending_booking !== null,
);

const studioTypeLabel = computed(() => formatStudioType(props.studio.type));

const availableSeatCount = computed(
    () => props.seats.filter((seat) => seat.state === 'available').length,
);

const ctaConfig = computed<{
    label: string;
    href: string | { url: string } | null;
    disabled: boolean;
    hint: string | null;
}>(() => {
    if (!props.is_bookable) {
        return {
            label: 'Pemesanan Ditutup',
            href: null,
            disabled: true,
            hint: `Pemesanan ditutup (${props.booking_close_minutes_before} menit sebelum film dimulai).`,
        };
    }

    if (!authUser.value) {
        return {
            label: 'Masuk untuk Lanjut',
            href: login(),
            disabled: false,
            hint: 'Masuk dulu untuk mengunci kursi pilihanmu.',
        };
    }

    if (authUser.value.role !== 'customer') {
        return {
            label: 'Khusus Akun Pelanggan',
            href: null,
            disabled: true,
            hint: 'Akun staf tidak dapat memesan kursi.',
        };
    }

    if (!authUser.value.email_verified) {
        return {
            label: 'Verifikasi Email untuk Lanjut',
            href: verificationNotice(),
            disabled: false,
            hint: 'Verifikasi email kamu dulu sebelum mengunci kursi.',
        };
    }

    if (props.pending_booking !== null) {
        return {
            label: 'Lanjut ke Pesanan',
            href: bookingsShow(props.pending_booking.ulid),
            disabled: false,
            hint: 'Kamu sudah punya pesanan menunggu pembayaran untuk jadwal ini.',
        };
    }

    if (selection.selected.value.length === 0) {
        return {
            label: 'Pilih Kursi Dulu',
            href: null,
            disabled: true,
            hint: 'Pilih minimal 1 kursi tersedia pada denah.',
        };
    }

    return {
        label: 'Lanjut',
        href: null,
        disabled: false,
        hint: 'Kursi dikunci saat kamu menekan Lanjut.',
    };
});

function submitHoldSeats(): void {
    if (
        ctaConfig.value.disabled ||
        ctaConfig.value.href !== null ||
        holdForm.processing
    ) {
        return;
    }

    holdForm
        .transform(() => ({
            seats: [...selection.selected.value],
        }))
        .submit(bookingsStore(props.showtime.ulid), {
            preserveScroll: true,
        });
}

function handleModelUpdate(nextLabels: string[]): void {
    const previous = new Set(selection.selected.value);
    const next = new Set(nextLabels);

    for (const label of previous) {
        if (!next.has(label)) {
            selection.remove(label);
        }
    }

    for (const label of next) {
        if (!previous.has(label)) {
            selection.toggle(label);
        }
    }
}
</script>

<template>
    <Head :title="`Pilih Kursi - ${showtime.film.title}`">
        <meta
            head-key="description"
            name="description"
            :content="`Pilih kursi untuk ${showtime.film.title} di ${showtime.cinema.name}, ${studio.name}.`"
        />
    </Head>

    <div class="mx-auto w-full max-w-[1200px] space-y-6 px-4 pt-6 pb-8 sm:px-6">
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
            <Link
                :href="filmShow(showtime.film.slug)"
                class="inline-flex min-h-11 items-center hover:text-primary"
            >
                {{ showtime.film.title }}
            </Link>
            <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
            <span class="font-semibold text-foreground">Pilih Kursi</span>
        </nav>

        <section
            aria-labelledby="showtime-seatmap-heading"
            class="rounded-2xl border border-border/40 bg-[var(--surface)] p-4 sm:p-6"
        >
            <div
                class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
            >
                <div class="min-w-0 space-y-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            :class="
                                studio.type === 'premier'
                                    ? 'rounded-md bg-[var(--accent)] px-2.5 py-1 text-xs font-semibold text-[var(--on-accent)]'
                                    : 'rounded-md bg-[var(--neutral-bg)] px-2.5 py-1 text-xs font-semibold text-[var(--neutral-text)]'
                            "
                        >
                            {{ studio.name }} · {{ studioTypeLabel }}
                        </span>
                        <span
                            class="rounded-md bg-background px-2.5 py-1 text-xs font-semibold text-foreground"
                        >
                            {{ formatAgeRating(showtime.film.age_rating) }}
                        </span>
                    </div>

                    <h1
                        id="showtime-seatmap-heading"
                        class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                    >
                        {{ showtime.film.title }}
                    </h1>

                    <div
                        class="flex flex-wrap items-center gap-x-4 gap-y-1.5 text-sm text-muted-foreground"
                    >
                        <Link
                            :href="cinemaShow(showtime.cinema.slug)"
                            class="inline-flex min-h-11 items-center gap-1.5 font-medium text-foreground hover:text-primary"
                        >
                            <Building2
                                class="size-4 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                            <span>{{ showtime.cinema.name }}</span>
                        </Link>
                        <span class="inline-flex items-center gap-1.5">
                            <Calendar
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <DateTimeWib
                                :value="showtime.starts_at"
                                format="date"
                            />
                        </span>
                        <span
                            class="inline-flex items-center gap-1.5 tabular-nums"
                        >
                            <Clock class="size-4 shrink-0" aria-hidden="true" />
                            <DateTimeWib
                                :value="showtime.starts_at"
                                format="time"
                            />
                        </span>
                    </div>
                </div>

                <div
                    class="shrink-0 rounded-xl border border-border/40 bg-background px-4 py-3 text-left tabular-nums sm:text-right"
                >
                    <p class="text-xs font-medium text-muted-foreground">
                        Harga per kursi
                    </p>
                    <p class="text-xl font-bold text-primary">
                        <MoneyText :value="price_per_seat" />
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ availableSeatCount }} kursi tersedia
                    </p>
                </div>
            </div>
        </section>

        <div
            v-if="!is_bookable"
            role="status"
            class="flex items-start gap-3 rounded-xl border border-border/50 bg-[var(--neutral-bg)] px-4 py-3 text-sm text-[var(--neutral-text)]"
        >
            <Clock class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <p>
                Pemesanan ditutup ({{ booking_close_minutes_before }} menit
                sebelum film dimulai). Denah kursi hanya dapat dilihat.
            </p>
        </div>

        <div
            v-if="pending_booking"
            role="status"
            class="flex items-start gap-3 rounded-xl border border-[var(--info-text)]/30 bg-[var(--info-bg)] px-4 py-3 text-sm text-[var(--info-text)]"
        >
            <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <p>
                Kamu sudah memiliki pesanan yang menunggu pembayaran untuk
                jadwal ini. Kursi kamu ditandai pada denah.
            </p>
        </div>

        <FlashMessages
            v-if="
                selection.conflictHighlights.value.length === 0 &&
                !holdForm.errors.seats
            "
        />

        <div
            v-if="selection.conflictHighlights.value.length > 0"
            role="alert"
            class="flex items-start gap-3 rounded-xl border border-[var(--danger)]/40 bg-[var(--danger-bg)] px-4 py-3 text-sm text-[var(--danger-text)]"
        >
            <AlertTriangle class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <p>
                Kursi {{ selection.conflictHighlights.value.join(', ') }} baru
                saja diambil orang lain. Pilih kursi lain, ya.
            </p>
        </div>

        <div
            v-else-if="holdForm.errors.seats"
            role="alert"
            class="flex items-start gap-3 rounded-xl border border-[var(--danger)]/40 bg-[var(--danger-bg)] px-4 py-3 text-sm text-[var(--danger-text)]"
        >
            <AlertTriangle class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <p>{{ holdForm.errors.seats }}</p>
        </div>

        <div
            v-if="polling.hasError.value"
            role="alert"
            class="flex flex-col gap-3 rounded-xl border border-[var(--danger)]/40 bg-[var(--danger-bg)] px-4 py-3 text-sm text-[var(--danger-text)] sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="flex items-start gap-2.5">
                <AlertTriangle
                    class="mt-0.5 size-4 shrink-0"
                    aria-hidden="true"
                />
                <p>
                    Koneksi terputus. Coba lagi untuk memperbarui denah kursi.
                </p>
            </div>
            <button
                type="button"
                class="inline-flex min-h-11 shrink-0 items-center justify-center gap-1.5 rounded-lg border border-[var(--danger)] bg-background px-3.5 text-xs font-semibold text-[var(--danger-text)] hover:bg-[var(--surface)]"
                @click="polling.triggerNow()"
            >
                <RefreshCw class="size-3.5" aria-hidden="true" />
                <span>Muat Ulang Status</span>
            </button>
        </div>

        <EmptyState
            v-if="seats.length === 0"
            title="Denah kursi belum tersedia"
            description="Studio ini belum memiliki tata letak kursi yang bisa dipilih. Silakan kembali ke halaman film."
            action-label="Kembali ke Detail Film"
            :action-href="filmShow(showtime.film.slug)"
        />

        <div
            v-else
            class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]"
        >
            <section
                aria-labelledby="seat-grid-heading"
                class="min-w-0 space-y-4"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2
                            id="seat-grid-heading"
                            class="text-lg font-bold text-foreground"
                        >
                            Denah Kursi
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Status diperbarui otomatis tiap
                            {{ poll_interval_seconds }} detik. Gunakan tombol
                            panah dan Spasi untuk memilih dengan keyboard.
                        </p>
                    </div>

                    <button
                        v-if="is_bookable"
                        type="button"
                        :disabled="polling.isLoading.value"
                        class="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-border/60 bg-background px-3.5 text-xs font-semibold text-foreground transition-colors hover:bg-[var(--surface)] disabled:opacity-60"
                        @click="polling.triggerNow()"
                    >
                        <RefreshCw
                            :class="[
                                'size-3.5 shrink-0',
                                polling.isLoading.value ? 'animate-spin' : '',
                            ]"
                            aria-hidden="true"
                        />
                        <span>{{
                            polling.isLoading.value
                                ? 'Memperbarui...'
                                : 'Segarkan'
                        }}</span>
                    </button>
                </div>

                <SeatLegend />

                <SeatMap
                    :seats="seats"
                    :rows="studio.grid_rows"
                    :cols="studio.grid_cols"
                    :max="max_seats"
                    :row-labels="studio.row_labels"
                    :model-value="selection.selected.value"
                    :disabled="isSelectionDisabled"
                    :conflict-labels="selection.conflictHighlights.value"
                    :announcement="selection.announcement.value"
                    @update:model-value="handleModelUpdate"
                />
            </section>

            <SeatSummary
                :selected="selection.selected.value"
                :price-per-seat="price_per_seat"
                :max="max_seats"
                :is-bookable="is_bookable"
                :seat-hold-minutes="seat_hold_minutes"
                :booking-close-minutes-before="booking_close_minutes_before"
                :submit-label="ctaConfig.label"
                :submit-href="ctaConfig.href"
                :submit-disabled="ctaConfig.disabled"
                :submit-hint="ctaConfig.hint"
                :processing="holdForm.processing"
                @submit="submitHoldSeats"
                @remove-seat="selection.remove"
                @clear-all="selection.clear"
            />
        </div>
    </div>
</template>
