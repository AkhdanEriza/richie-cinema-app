<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { AlertCircle, ArrowLeft, Clock, Loader2, RefreshCw } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import DateTimeWib from '@/components/DateTimeWib.vue';
import MoneyText from '@/components/MoneyText.vue';
import {
    formatPaymentMethod,
    formatStudioType,
} from '@/composables/useFormatters';
import { usePolling } from '@/composables/usePolling';
import {
    index as bookingsIndex,
    show as bookingsShow,
} from '@/routes/bookings';
import type { CustomerBooking, CustomerPaymentAttempt } from '@/types/booking';

const props = withDefaults(
    defineProps<{
        payment: CustomerPaymentAttempt;
        booking: CustomerBooking;
        server_now: string;
        poll_interval_seconds?: number;
        max_poll_seconds?: number;
    }>(),
    {
        poll_interval_seconds: 2,
        max_poll_seconds: 60,
    },
);

const isTimedOut = ref(false);
let timeoutTimer: ReturnType<typeof setTimeout> | null = null;

const isTerminal = computed(() => props.payment.status !== 'initiated');

const formattedCode = computed(() =>
    props.booking.code.replace(/^(.{4})(.+)$/, '$1 $2'),
);

const studioTypeLabel = computed(() =>
    formatStudioType(props.booking.showtime.studio.type),
);

const polling = usePolling({
    only: ['payment', 'booking', 'server_now'],
    intervalSeconds: () => props.poll_interval_seconds,
    stopWhen: () => isTerminal.value || isTimedOut.value,
});

function clearWaitTimeout(): void {
    if (timeoutTimer !== null) {
        clearTimeout(timeoutTimer);
        timeoutTimer = null;
    }
}

function startWaitTimeout(): void {
    clearWaitTimeout();
    timeoutTimer = setTimeout(() => {
        timeoutTimer = null;
        if (!isTerminal.value) {
            isTimedOut.value = true;
            polling.stop();
        }
    }, props.max_poll_seconds * 1000);
}

function checkStatusAgain(): void {
    isTimedOut.value = false;
    startWaitTimeout();
    polling.start();
    polling.triggerNow();
}

watch(
    () => props.payment.status,
    (nextStatus) => {
        if (nextStatus !== 'initiated') {
            clearWaitTimeout();
            polling.stop();
            router.visit(bookingsShow(props.booking.ulid), {
                replace: true,
            });
        }
    },
);

onMounted(() => {
    if (isTerminal.value) {
        router.visit(bookingsShow(props.booking.ulid), {
            replace: true,
        });
        return;
    }

    startWaitTimeout();
});

onBeforeUnmount(() => {
    clearWaitTimeout();
    polling.stop();
});
</script>

<template>
    <Head title="Menunggu Konfirmasi Pembayaran">
        <meta
            head-key="description"
            name="description"
            content="Status konfirmasi pembayaran untuk pesanan tiket Richie Cinema."
        />
    </Head>

    <div
        class="mx-auto w-full max-w-2xl space-y-5 px-4 pt-6 pb-24 sm:px-6 sm:pb-10"
    >
        <section
            aria-labelledby="payment-status-heading"
            class="space-y-5 rounded-2xl border border-border/40 bg-background p-4 sm:p-6"
        >
            <div class="space-y-3" aria-live="polite">
                <span
                    v-if="!isTimedOut"
                    class="inline-flex items-center gap-1.5 rounded-md border border-[var(--info-text)]/30 bg-[var(--info-bg)] px-2.5 py-1 text-xs font-semibold text-[var(--info-text)]"
                >
                    <Loader2
                        class="size-3.5 shrink-0 motion-safe:animate-spin"
                        aria-hidden="true"
                    />
                    <span>Diproses</span>
                </span>
                <span
                    v-else
                    class="inline-flex items-center gap-1.5 rounded-md border border-[var(--warning-text)]/30 bg-[var(--warning-bg)] px-2.5 py-1 text-xs font-semibold text-[var(--warning-text)]"
                >
                    <Clock class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>Belum terkonfirmasi</span>
                </span>

                <h1
                    id="payment-status-heading"
                    class="text-2xl font-bold tracking-tight text-foreground"
                >
                    {{
                        isTimedOut
                            ? 'Pembayaran Belum Terkonfirmasi'
                            : 'Menunggu konfirmasi pembayaran'
                    }}
                </h1>

                <p class="text-sm leading-relaxed text-muted-foreground">
                    {{
                        isTimedOut
                            ? 'Pembayaran kamu belum terkonfirmasi. Coba cek di Pesanan Saya, ya.'
                            : 'Menunggu konfirmasi pembayaran. Tunggu sebentar, ya.'
                    }}
                </p>
            </div>

            <div
                v-if="polling.hasError.value && !isTimedOut"
                role="alert"
                class="flex flex-col gap-3 rounded-xl border border-[var(--danger)]/40 bg-[var(--danger-bg)] p-4 text-sm text-[var(--danger-text)] sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-start gap-2.5">
                    <AlertCircle
                        class="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    <p class="font-medium">Koneksi terputus. Coba lagi</p>
                </div>
                <button
                    type="button"
                    class="inline-flex min-h-11 shrink-0 cursor-pointer items-center justify-center gap-2 rounded-xl border border-[var(--danger)] bg-background px-4 text-sm font-semibold text-[var(--danger-text)] transition-colors hover:bg-[var(--danger-bg)]"
                    @click="polling.triggerNow()"
                >
                    <RefreshCw class="size-4 shrink-0" aria-hidden="true" />
                    <span>Periksa Status Sekarang</span>
                </button>
            </div>

            <dl
                class="space-y-3 border-y border-border/30 py-4 text-sm tabular-nums"
            >
                <div class="flex flex-wrap justify-between gap-2">
                    <dt class="text-muted-foreground">Kode booking</dt>
                    <dd class="font-bold text-primary">{{ formattedCode }}</dd>
                </div>
                <div class="flex flex-wrap justify-between gap-2">
                    <dt class="text-muted-foreground">Referensi pembayaran</dt>
                    <dd class="font-semibold text-foreground">
                        {{ payment.gateway_reference ?? 'Menunggu' }}
                    </dd>
                </div>
                <div class="flex flex-wrap justify-between gap-2">
                    <dt class="text-muted-foreground">Film</dt>
                    <dd class="text-right font-semibold text-foreground">
                        {{ booking.showtime.film.title }}
                    </dd>
                </div>
                <div class="flex flex-wrap justify-between gap-2">
                    <dt class="text-muted-foreground">Bioskop</dt>
                    <dd class="text-right font-medium text-foreground">
                        {{ booking.showtime.cinema.name }},
                        {{ booking.showtime.studio.name }} ({{
                            studioTypeLabel
                        }})
                    </dd>
                </div>
                <div class="flex flex-wrap justify-between gap-2">
                    <dt class="text-muted-foreground">Jadwal</dt>
                    <dd class="text-right font-medium text-foreground">
                        <DateTimeWib
                            :value="booking.showtime.starts_at"
                            format="datetime"
                        />
                    </dd>
                </div>
                <div class="flex flex-wrap justify-between gap-2">
                    <dt class="text-muted-foreground">Kursi</dt>
                    <dd class="font-semibold text-foreground">
                        {{ booking.seats.join(', ') }}
                    </dd>
                </div>
                <div class="flex flex-wrap justify-between gap-2">
                    <dt class="text-muted-foreground">Metode</dt>
                    <dd class="font-semibold text-foreground">
                        {{ formatPaymentMethod(payment.method) }}
                    </dd>
                </div>
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-t border-border/30 pt-3 text-base"
                >
                    <dt class="font-bold text-foreground">Total pembayaran</dt>
                    <dd class="text-xl font-bold text-primary">
                        <MoneyText :value="payment.amount" />
                    </dd>
                </div>
            </dl>

            <div class="flex flex-col gap-2.5 sm:flex-row">
                <button
                    v-if="isTimedOut"
                    type="button"
                    class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)] sm:w-auto"
                    @click="checkStatusAgain"
                >
                    <RefreshCw class="size-4 shrink-0" aria-hidden="true" />
                    <span>Periksa Status Lagi</span>
                </button>

                <Link
                    :href="bookingsShow(booking.ulid)"
                    class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-border/60 bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:bg-muted sm:w-auto"
                >
                    <ArrowLeft class="size-4 shrink-0" aria-hidden="true" />
                    <span>Lihat Detail Pesanan</span>
                </Link>

                <Link
                    v-if="isTimedOut"
                    :href="bookingsIndex()"
                    class="inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-border/60 bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:bg-[var(--surface)] sm:w-auto"
                >
                    Buka Pesanan Saya
                </Link>
            </div>
        </section>
    </div>
</template>
