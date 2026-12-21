<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CheckCircle2,
    Clock,
    Hourglass,
    Info,
    Loader2,
    XCircle,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import FlashMessages from '@/components/admin/FlashMessages.vue';
import CountdownTimer from '@/components/booking/CountdownTimer.vue';
import DateTimeWib from '@/components/DateTimeWib.vue';
import MoneyText from '@/components/MoneyText.vue';
import {
    formatPaymentMethod,
    formatStudioType,
} from '@/composables/useFormatters';
import { show as bookingsShow } from '@/routes/bookings';
import { store as gatewaySimulatedStore } from '@/routes/gateway/simulated';
import type { CustomerBooking, CustomerPaymentAttempt } from '@/types/booking';

type SimulationOutcome = 'succeeded' | 'failed' | 'expired';

const props = defineProps<{
    payment: CustomerPaymentAttempt;
    booking: CustomerBooking;
    can_simulate: boolean;
    server_now: string;
}>();

const timerExpired = ref(false);
const selectedOutcome = ref<SimulationOutcome | null>(null);
const outcomeForm = useForm<{ outcome: SimulationOutcome }>({
    outcome: 'succeeded',
});

const formattedCode = computed(() =>
    props.booking.code.replace(/^(.{4})(.+)$/, '$1 $2'),
);

const isActionable = computed(() => props.can_simulate && !timerExpired.value);

function submitOutcome(outcome: SimulationOutcome): void {
    if (!isActionable.value || outcomeForm.processing) {
        return;
    }

    selectedOutcome.value = outcome;
    outcomeForm.outcome = outcome;
    outcomeForm.submit(gatewaySimulatedStore(props.payment.ulid), {
        preserveScroll: true,
        onFinish: () => {
            selectedOutcome.value = null;
        },
    });
}

const statusMeta = computed(() => {
    switch (props.payment.status) {
        case 'succeeded':
            return {
                label: 'Berhasil',
                icon: CheckCircle2,
                classes:
                    'border-[var(--success)]/30 bg-[var(--success-bg)] text-[var(--success-text)]',
            };
        case 'failed':
            return {
                label: 'Gagal',
                icon: XCircle,
                classes:
                    'border-[var(--danger)]/30 bg-[var(--danger-bg)] text-[var(--danger-text)]',
            };
        case 'expired':
            return {
                label: 'Kedaluwarsa',
                icon: Hourglass,
                classes:
                    'border-border/40 bg-[var(--neutral-bg)] text-[var(--neutral-text)]',
            };
        default:
            return {
                label: 'Diproses',
                icon: Clock,
                classes:
                    'border-[var(--info-text)]/30 bg-[var(--info-bg)] text-[var(--info-text)]',
            };
    }
});

const studioTypeLabel = computed(() =>
    formatStudioType(props.booking.showtime.studio.type),
);
</script>

<template>
    <Head title="Gateway Pembayaran Simulasi">
        <meta
            head-key="description"
            name="description"
            content="Halaman simulasi pembayaran untuk pesanan tiket Richie Cinema."
        />
    </Head>

    <div
        class="mx-auto w-full max-w-2xl space-y-5 px-4 pt-6 pb-24 sm:px-6 sm:pb-10"
    >
        <FlashMessages />

        <div
            role="note"
            class="flex items-start gap-2.5 rounded-xl border border-[var(--info-text)]/30 bg-[var(--info-bg)] px-4 py-3 text-sm font-medium text-[var(--info-text)]"
        >
            <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <p>Simulasi pembayaran: tidak ada transaksi uang nyata.</p>
        </div>

        <section
            aria-labelledby="gateway-heading"
            class="space-y-5 rounded-2xl border border-border/40 bg-background p-4 sm:p-6"
        >
            <div
                class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
            >
                <div class="space-y-2">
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

                    <h1
                        id="gateway-heading"
                        class="text-2xl font-bold tracking-tight text-foreground"
                    >
                        Gateway Pembayaran Simulasi
                    </h1>
                </div>

                <div
                    class="shrink-0 rounded-xl border border-border/40 bg-[var(--surface)] px-3.5 py-2.5 text-left sm:text-right"
                >
                    <p class="text-xs font-medium text-muted-foreground">
                        Referensi
                    </p>
                    <p class="text-sm font-bold text-foreground tabular-nums">
                        {{ payment.gateway_reference ?? 'Menunggu' }}
                    </p>
                </div>
            </div>

            <CountdownTimer
                v-if="isActionable"
                :expires-at="payment.expires_at"
                :server-now="server_now"
                label="Batas waktu percobaan pembayaran"
                @expired="timerExpired = true"
            />

            <dl
                class="space-y-3 border-y border-border/30 py-4 text-sm tabular-nums"
            >
                <div class="flex flex-wrap justify-between gap-2">
                    <dt class="text-muted-foreground">Kode booking</dt>
                    <dd class="font-bold text-primary">{{ formattedCode }}</dd>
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

            <div v-if="isActionable" class="space-y-3">
                <h2 class="text-base font-bold text-foreground">
                    Pilih hasil simulasi
                </h2>

                <div class="grid gap-2.5 sm:grid-cols-3">
                    <button
                        type="button"
                        data-outcome="succeeded"
                        :disabled="outcomeForm.processing"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-xl border border-[var(--success)]/50 bg-[var(--success-bg)] px-4 text-sm font-semibold text-[var(--success-text)] transition-colors hover:bg-[var(--success-bg)]/80 disabled:cursor-not-allowed disabled:opacity-60"
                        @click="submitOutcome('succeeded')"
                    >
                        <Loader2
                            v-if="
                                outcomeForm.processing &&
                                selectedOutcome === 'succeeded'
                            "
                            class="size-4 shrink-0 motion-safe:animate-spin"
                            aria-hidden="true"
                        />
                        <CheckCircle2
                            v-else
                            class="size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span>Pembayaran berhasil</span>
                    </button>
                    <button
                        type="button"
                        data-outcome="failed"
                        :disabled="outcomeForm.processing"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-xl border border-[var(--danger)]/50 bg-[var(--danger-bg)] px-4 text-sm font-semibold text-[var(--danger-text)] transition-colors hover:bg-[var(--danger-bg)]/80 disabled:cursor-not-allowed disabled:opacity-60"
                        @click="submitOutcome('failed')"
                    >
                        <Loader2
                            v-if="
                                outcomeForm.processing &&
                                selectedOutcome === 'failed'
                            "
                            class="size-4 shrink-0 motion-safe:animate-spin"
                            aria-hidden="true"
                        />
                        <XCircle
                            v-else
                            class="size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span>Pembayaran ditolak</span>
                    </button>
                    <button
                        type="button"
                        data-outcome="expired"
                        :disabled="outcomeForm.processing"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-xl border border-border/60 bg-[var(--neutral-bg)] px-4 text-sm font-semibold text-[var(--neutral-text)] transition-colors hover:bg-[var(--neutral-bg)]/80 disabled:cursor-not-allowed disabled:opacity-60"
                        @click="submitOutcome('expired')"
                    >
                        <Loader2
                            v-if="
                                outcomeForm.processing &&
                                selectedOutcome === 'expired'
                            "
                            class="size-4 shrink-0 motion-safe:animate-spin"
                            aria-hidden="true"
                        />
                        <Hourglass
                            v-else
                            class="size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span>Biarkan kedaluwarsa</span>
                    </button>
                </div>

                <p
                    v-if="outcomeForm.errors.outcome"
                    role="alert"
                    class="rounded-xl border border-[var(--danger)]/40 bg-[var(--danger-bg)] px-3.5 py-2.5 text-xs font-medium text-[var(--danger-text)]"
                >
                    {{ outcomeForm.errors.outcome }}
                </p>
            </div>

            <div
                v-else
                class="rounded-xl border border-border/40 bg-[var(--surface)] p-4 text-sm leading-relaxed text-muted-foreground"
            >
                <template v-if="payment.status === 'succeeded'">
                    Pembayaran ini sudah selesai dan berhasil dikonfirmasi.
                </template>
                <template v-else-if="payment.status === 'failed'">
                    Percobaan pembayaran ini gagal. Kembali ke halaman pesanan
                    untuk mencoba lagi selama kursi masih dikunci.
                </template>
                <template v-else>
                    Waktu percobaan pembayaran ini sudah habis. Kembali ke
                    halaman pesanan untuk memeriksa status terbaru.
                </template>
            </div>

            <div class="pt-1">
                <Link
                    :href="bookingsShow(booking.ulid)"
                    class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-border/60 bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:bg-muted sm:w-auto"
                >
                    <ArrowLeft class="size-4 shrink-0" aria-hidden="true" />
                    <span>Kembali ke Halaman Pesanan</span>
                </Link>
            </div>
        </section>
    </div>
</template>
