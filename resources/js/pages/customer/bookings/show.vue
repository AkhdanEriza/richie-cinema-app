<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    Building2,
    Calendar,
    CheckCheck,
    CheckCircle2,
    ChevronRight,
    Clock,
    Hourglass,
    Loader2,
    Ticket as TicketIcon,
    XCircle,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ConfirmDialog from '@/components/admin/ConfirmDialog.vue';
import FlashMessages from '@/components/admin/FlashMessages.vue';
import CountdownTimer from '@/components/booking/CountdownTimer.vue';
import PaymentMethodPicker from '@/components/booking/PaymentMethodPicker.vue';
import DateTimeWib from '@/components/DateTimeWib.vue';
import MoneyText from '@/components/MoneyText.vue';
import {
    formatAgeRating,
    formatPaymentMethod,
    formatStudioType,
} from '@/composables/useFormatters';
import { useIdempotencyKey } from '@/composables/useIdempotencyKey';
import { home } from '@/routes';
import { cancel as bookingsCancel } from '@/routes/bookings';
import { store as paymentsStore } from '@/routes/bookings/payments';
import { index as filmsIndex, show as filmShow } from '@/routes/films';
import { show as showtimeShow } from '@/routes/showtimes';
import type {
    CustomerBooking,
    CustomerPaymentAttempt,
    CustomerTicketSummary,
    PaymentMethod,
} from '@/types/booking';

const props = withDefaults(
    defineProps<{
        booking: CustomerBooking;
        seat_hold_minutes: number;
        server_now: string;
        active_payment?: CustomerPaymentAttempt | null;
        payment_methods?: PaymentMethod[];
        tickets?: CustomerTicketSummary[];
    }>(),
    {
        active_payment: null,
        payment_methods: () => ['qris', 'ewallet', 'virtual_account'],
        tickets: () => [],
    },
);

const page = usePage();
const cancelDialogOpen = ref(false);
const isCountdownExpired = ref(false);
const cancelForm = useForm({});
const { key: idempotencyKey, refresh: refreshIdempotencyKey } =
    useIdempotencyKey();

const initialMethod = computed<PaymentMethod>(() => {
    if (props.active_payment?.is_actionable) {
        return props.active_payment.method;
    }

    return props.payment_methods[0] ?? 'qris';
});

const payForm = useForm<{
    method: PaymentMethod;
    idempotency_key: string;
}>({
    method: initialMethod.value,
    idempotency_key: idempotencyKey.value,
});

const paymentSimulationEnabled = computed(() =>
    Boolean(page.props.app?.payment_simulation),
);

const canStartPayment = computed(
    () =>
        props.booking.status === 'pending_payment' &&
        paymentSimulationEnabled.value &&
        !isCountdownExpired.value &&
        !payForm.processing &&
        !cancelForm.processing,
);

const hasActionableAttempt = computed(() =>
    Boolean(props.active_payment?.is_actionable),
);

const paymentError = computed(
    () => payForm.errors.method ?? payForm.errors.idempotency_key ?? null,
);

const formattedCode = computed(() =>
    props.booking.code.replace(/^(.{4})(.+)$/, '$1 $2'),
);

const statusMeta = computed(() => {
    switch (props.booking.status) {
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
});

const studioTypeLabel = computed(() =>
    formatStudioType(props.booking.showtime.studio.type),
);

const rebookHref = computed(() =>
    props.booking.showtime.is_bookable && props.booking.showtime.ulid
        ? showtimeShow(props.booking.showtime.ulid)
        : filmsIndex(),
);

const rebookLabel = computed(() =>
    props.booking.showtime.is_bookable && props.booking.showtime.ulid
        ? 'Pilih Kursi Lagi'
        : 'Jelajahi Film Lain',
);

watch(
    () => props.active_payment?.ulid,
    () => {
        if (props.active_payment?.is_actionable) {
            payForm.method = props.active_payment.method;
        }
    },
);

watch(
    () => props.booking.expires_at,
    () => {
        isCountdownExpired.value = false;
    },
);

function formatTicketCode(code: string): string {
    return code.replace(/^(.{5})(.+)$/, '$1 $2');
}

function rotateIdempotencyKey(): void {
    payForm.idempotency_key = refreshIdempotencyKey();
}

function submitPayment(): void {
    if (!canStartPayment.value) {
        return;
    }

    payForm.idempotency_key = idempotencyKey.value;
    payForm.submit(paymentsStore(props.booking.ulid), {
        preserveScroll: true,
        onError: () => {
            rotateIdempotencyKey();
        },
        onSuccess: () => {
            if (page.props.flash?.error) {
                rotateIdempotencyKey();
            }
        },
    });
}

function submitCancel(): void {
    if (cancelForm.processing) {
        return;
    }

    cancelForm.submit(bookingsCancel(props.booking.ulid), {
        preserveScroll: true,
        onFinish: () => {
            cancelDialogOpen.value = false;
        },
    });
}
</script>

<template>
    <Head :title="`Pesanan ${formattedCode}`">
        <meta
            head-key="description"
            name="description"
            :content="`Ringkasan pesanan tiket ${booking.showtime.film.title} di ${booking.showtime.cinema.name}.`"
        />
    </Head>

    <div
        class="mx-auto w-full max-w-[1200px] space-y-6 px-4 pt-6 pb-24 sm:px-6 sm:pb-10"
    >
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
            <template v-if="booking.showtime.film.slug">
                <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
                <Link
                    :href="filmShow(booking.showtime.film.slug)"
                    class="inline-flex min-h-11 items-center hover:text-primary"
                >
                    {{ booking.showtime.film.title }}
                </Link>
            </template>
            <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
            <span class="font-semibold text-foreground">Pesanan</span>
        </nav>

        <FlashMessages />

        <section
            aria-labelledby="booking-heading"
            class="rounded-2xl border border-border/40 bg-[var(--surface)] p-4 sm:p-6"
        >
            <div
                class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
            >
                <div class="min-w-0 space-y-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            :class="[
                                'inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs font-semibold',
                                statusMeta.classes,
                            ]"
                        >
                            <component
                                :is="statusMeta.icon"
                                class="size-3.5 shrink-0"
                                aria-hidden="true"
                            />
                            <span>{{ statusMeta.label }}</span>
                        </span>
                        <span
                            class="rounded-md bg-background px-2.5 py-1 text-xs font-semibold text-foreground"
                        >
                            {{
                                formatAgeRating(
                                    booking.showtime.film.age_rating,
                                )
                            }}
                        </span>
                    </div>

                    <h1
                        id="booking-heading"
                        class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                    >
                        {{ booking.showtime.film.title }}
                    </h1>
                </div>

                <div
                    class="shrink-0 rounded-xl border border-border/40 bg-background px-4 py-3 text-left sm:text-right"
                >
                    <p class="text-xs font-medium text-muted-foreground">
                        Kode booking
                    </p>
                    <p
                        class="text-xl font-bold tracking-wider text-primary tabular-nums"
                    >
                        {{ formattedCode }}
                    </p>
                </div>
            </div>
        </section>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_380px]">
            <section
                aria-labelledby="booking-details-heading"
                class="space-y-5 rounded-2xl border border-border/40 bg-background p-4 sm:p-6"
            >
                <h2
                    id="booking-details-heading"
                    class="text-lg font-bold text-foreground"
                >
                    Detail Jadwal dan Kursi
                </h2>

                <div class="grid gap-4 text-sm sm:grid-cols-2">
                    <div class="space-y-1">
                        <p class="text-xs font-medium text-muted-foreground">
                            Bioskop dan studio
                        </p>
                        <p
                            class="flex items-center gap-1.5 font-semibold text-foreground"
                        >
                            <Building2
                                class="size-4 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                            <span>{{ booking.showtime.cinema.name }}</span>
                        </p>
                        <p class="text-muted-foreground">
                            {{ booking.showtime.studio.name }} ({{
                                studioTypeLabel
                            }})
                        </p>
                    </div>

                    <div class="space-y-1">
                        <p class="text-xs font-medium text-muted-foreground">
                            Jadwal tayang
                        </p>
                        <p
                            class="flex items-center gap-1.5 font-semibold text-foreground"
                        >
                            <Calendar
                                class="size-4 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                            <DateTimeWib
                                :value="booking.showtime.starts_at"
                                format="date"
                            />
                        </p>
                        <p
                            class="flex items-center gap-1.5 text-muted-foreground tabular-nums"
                        >
                            <Clock class="size-4 shrink-0" aria-hidden="true" />
                            <DateTimeWib
                                :value="booking.showtime.starts_at"
                                format="time"
                            />
                        </p>
                    </div>
                </div>

                <div class="space-y-2 border-t border-border/30 pt-4">
                    <p class="text-xs font-medium text-muted-foreground">
                        Kursi ({{ booking.seat_count }})
                    </p>
                    <ul class="flex flex-wrap gap-2" aria-label="Daftar kursi">
                        <li
                            v-for="label in booking.seats"
                            :key="label"
                            class="rounded-lg border border-primary/40 bg-[var(--surface)] px-3 py-1.5 text-sm font-bold text-foreground tabular-nums"
                        >
                            {{ label }}
                        </li>
                    </ul>
                </div>

                <dl
                    class="space-y-2 border-t border-border/30 pt-4 text-sm tabular-nums"
                >
                    <div class="flex items-center justify-between gap-2">
                        <dt class="text-muted-foreground">
                            Harga per kursi ({{ booking.seat_count }} kursi)
                        </dt>
                        <dd class="font-medium text-foreground">
                            <MoneyText :value="booking.unit_price" />
                        </dd>
                    </div>
                    <div
                        class="flex items-center justify-between gap-2 border-t border-border/30 pt-2 text-base"
                    >
                        <dt class="font-bold text-foreground">Total bayar</dt>
                        <dd class="font-bold text-primary">
                            <MoneyText :value="booking.total_amount" />
                        </dd>
                    </div>
                </dl>

                <div
                    v-if="booking.status === 'paid' && tickets.length > 0"
                    class="space-y-3 border-t border-border/30 pt-4"
                >
                    <h3 class="text-base font-bold text-foreground">
                        E-Tiket ({{ tickets.length }})
                    </h3>
                    <ul
                        class="grid gap-3 sm:grid-cols-2"
                        aria-label="Daftar tiket"
                    >
                        <li
                            v-for="ticket in tickets"
                            :key="ticket.ulid"
                            class="space-y-2 rounded-xl border border-border/40 bg-[var(--surface)] p-4"
                        >
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <span
                                    class="text-sm font-bold text-foreground tabular-nums"
                                >
                                    Kursi {{ ticket.seat_label }}
                                </span>
                                <span
                                    :class="[
                                        'inline-flex items-center gap-1 rounded-md border px-2 py-0.5 text-xs font-semibold',
                                        ticket.status === 'used'
                                            ? 'border-border/40 bg-[var(--neutral-bg)] text-[var(--neutral-text)]'
                                            : 'border-[var(--success)]/30 bg-[var(--success-bg)] text-[var(--success-text)]',
                                    ]"
                                >
                                    <CheckCheck
                                        v-if="ticket.status === 'used'"
                                        class="size-3.5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <TicketIcon
                                        v-else
                                        class="size-3.5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span>{{
                                        ticket.status === 'used'
                                            ? 'Sudah dipakai'
                                            : 'Berlaku'
                                    }}</span>
                                </span>
                            </div>
                            <p
                                class="text-xs font-medium text-muted-foreground"
                            >
                                Kode tiket
                            </p>
                            <p
                                class="text-base font-bold tracking-wider text-primary tabular-nums"
                            >
                                {{ formatTicketCode(ticket.code) }}
                            </p>
                        </li>
                    </ul>
                </div>
            </section>

            <aside
                aria-label="Pembayaran dan tindakan pesanan"
                class="space-y-4 rounded-2xl border border-border/40 bg-[var(--surface)] p-4 sm:p-6"
            >
                <template v-if="booking.status === 'pending_payment'">
                    <CountdownTimer
                        :expires-at="booking.expires_at"
                        :server-now="server_now"
                        @expired="isCountdownExpired = true"
                    />

                    <p class="text-xs leading-relaxed text-muted-foreground">
                        Kursi kamu dikunci selama {{ seat_hold_minutes }} menit.
                        Batas waktu berakhir pada
                        <span
                            class="font-semibold text-foreground tabular-nums"
                        >
                            <DateTimeWib
                                :value="booking.expires_at"
                                format="datetime"
                            /> </span
                        >.
                    </p>

                    <div
                        v-if="hasActionableAttempt && active_payment"
                        class="rounded-xl border border-border/40 bg-background p-3.5 text-xs leading-relaxed text-foreground"
                    >
                        <p class="font-semibold">
                            Ada pembayaran yang sedang berjalan
                        </p>
                        <p class="mt-1 text-muted-foreground">
                            Metode
                            {{ formatPaymentMethod(active_payment.method) }}
                            <span v-if="active_payment.gateway_reference">
                                (ref:
                                <span
                                    class="font-medium text-foreground tabular-nums"
                                >
                                    {{
                                        active_payment.gateway_reference
                                    }} </span
                                >)
                            </span>
                            masih menunggu penyelesaian. Kamu akan diarahkan ke
                            halaman pembayaran yang sama.
                        </p>
                    </div>

                    <div
                        v-if="!paymentSimulationEnabled"
                        role="alert"
                        class="rounded-xl border border-[var(--danger)]/40 bg-[var(--danger-bg)] p-3.5 text-xs font-medium text-[var(--danger-text)]"
                    >
                        Pembayaran belum tersedia saat ini.
                    </div>

                    <form class="space-y-4" @submit.prevent="submitPayment">
                        <PaymentMethodPicker
                            v-model="payForm.method"
                            :methods="payment_methods"
                            :disabled="
                                payForm.processing ||
                                isCountdownExpired ||
                                !paymentSimulationEnabled
                            "
                            :error="paymentError"
                        />

                        <button
                            type="submit"
                            :disabled="!canStartPayment"
                            class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)] disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            <Loader2
                                v-if="payForm.processing"
                                class="size-4 animate-spin"
                                aria-hidden="true"
                            />
                            <span>
                                {{
                                    payForm.processing
                                        ? 'Memproses pembayaran...'
                                        : hasActionableAttempt
                                          ? 'Lanjutkan ke Pembayaran'
                                          : 'Bayar Sekarang'
                                }}
                            </span>
                        </button>
                    </form>

                    <div class="space-y-2.5 border-t border-border/30 pt-3">
                        <Link
                            v-if="
                                booking.showtime.is_bookable &&
                                booking.showtime.ulid
                            "
                            :href="showtimeShow(booking.showtime.ulid)"
                            class="inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-border/60 bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:bg-muted"
                        >
                            Lihat Denah Kursi
                        </Link>
                        <button
                            type="button"
                            :disabled="
                                cancelForm.processing || payForm.processing
                            "
                            class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center rounded-xl border border-[var(--danger)] bg-background px-4 text-sm font-semibold text-[var(--danger-text)] transition-colors hover:bg-[var(--danger-bg)] disabled:cursor-not-allowed disabled:opacity-60"
                            @click="cancelDialogOpen = true"
                        >
                            Batalkan Pesanan
                        </button>
                    </div>
                </template>

                <template v-else-if="booking.status === 'expired'">
                    <h2 class="text-base font-bold text-foreground">
                        Waktu Pembayaran Habis
                    </h2>
                    <p class="text-sm leading-relaxed text-muted-foreground">
                        Waktu pembayaran habis. Kursi kamu sudah dilepas lagi
                        dan bisa dipilih ulang jika jadwal masih dibuka.
                    </p>
                    <Link
                        :href="rebookHref"
                        class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
                    >
                        {{ rebookLabel }}
                    </Link>
                </template>

                <template v-else-if="booking.status === 'cancelled'">
                    <h2 class="text-base font-bold text-foreground">
                        Pesanan Dibatalkan
                    </h2>
                    <p class="text-sm leading-relaxed text-muted-foreground">
                        Pesanan ini sudah dibatalkan dan kursi sudah dilepas.
                    </p>
                    <Link
                        :href="rebookHref"
                        class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
                    >
                        {{ rebookLabel }}
                    </Link>
                </template>

                <template v-else>
                    <h2 class="text-base font-bold text-foreground">
                        Pesanan Lunas
                    </h2>
                    <p class="text-sm leading-relaxed text-muted-foreground">
                        Pesanan kamu sudah lunas. Pesanan yang sudah dibayar
                        tidak bisa dibatalkan.
                    </p>
                    <Link
                        :href="filmsIndex()"
                        class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
                    >
                        Jelajahi Film
                    </Link>
                </template>
            </aside>
        </div>

        <ConfirmDialog
            :open="cancelDialogOpen"
            title="Batalkan pesanan ini?"
            description="Batalkan pesanan ini? Kursi akan langsung dilepas."
            confirm-label="Batalkan Pesanan"
            cancel-label="Kembali"
            :danger="true"
            :processing="cancelForm.processing"
            @update:open="cancelDialogOpen = $event"
            @confirm="submitCancel"
        />
    </div>
</template>
