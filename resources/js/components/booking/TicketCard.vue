<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    AlertCircle,
    Building2,
    Calendar,
    CheckCheck,
    Clock,
    RefreshCw,
    Ticket as TicketIcon,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import DateTimeWib from '@/components/DateTimeWib.vue';
import { formatAgeRating, formatStudioType } from '@/composables/useFormatters';
import { qr as ticketsQr, show as ticketsShow } from '@/routes/tickets';
import type { TicketStatus } from '@/types/booking';
import type { AgeRating, StudioType } from '@/types/catalog';

const props = withDefaults(
    defineProps<{
        ulid: string;
        code: string;
        seatLabel: string;
        status: TicketStatus;
        usedAt: string | null;
        filmTitle: string;
        ageRating?: AgeRating;
        cinemaName: string;
        studioName: string;
        studioType: StudioType;
        startsAt: string;
        endsAt?: string;
        bookingCode?: string;
        validationWindowBeforeMinutes?: number;
        validationWindowStartsAt?: string;
        showDetailLink?: boolean;
        headingLevel?: 'h2' | 'h3' | 'h4';
    }>(),
    {
        ageRating: undefined,
        endsAt: undefined,
        bookingCode: undefined,
        validationWindowBeforeMinutes: 60,
        validationWindowStartsAt: undefined,
        showDetailLink: false,
        headingLevel: 'h2',
    },
);

const qrRetryCount = ref(0);
const qrLoadState = ref<'loading' | 'loaded' | 'error'>('loading');

const qrSrc = computed(() =>
    qrRetryCount.value > 0
        ? ticketsQr.url(props.ulid, { query: { r: qrRetryCount.value } })
        : ticketsQr.url(props.ulid),
);

const formattedTicketCode = computed(() =>
    props.code.replace(/^(.{5})(.+)$/, '$1 $2'),
);

const formattedBookingCode = computed(() =>
    props.bookingCode
        ? props.bookingCode.replace(/^(.{4})(.+)$/, '$1 $2')
        : null,
);

const studioTypeLabel = computed(() => formatStudioType(props.studioType));

const isUsed = computed(() => props.status === 'used');

watch(
    () => props.ulid,
    () => {
        qrRetryCount.value = 0;
        qrLoadState.value = 'loading';
    },
);

function handleQrLoad(): void {
    qrLoadState.value = 'loaded';
}

function handleQrError(): void {
    qrLoadState.value = 'error';
}

function retryQrLoad(): void {
    qrLoadState.value = 'loading';
    qrRetryCount.value += 1;
}
</script>

<template>
    <article
        class="overflow-hidden rounded-2xl border border-border/50 bg-background"
    >
        <div class="space-y-4 bg-[var(--surface)] p-4 sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        :class="[
                            'inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs font-semibold',
                            isUsed
                                ? 'border-border/50 bg-[var(--neutral-bg)] text-[var(--neutral-text)]'
                                : 'border-[var(--success)]/30 bg-[var(--success-bg)] text-[var(--success-text)]',
                        ]"
                    >
                        <CheckCheck
                            v-if="isUsed"
                            class="size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        <TicketIcon
                            v-else
                            class="size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        <span>{{ isUsed ? 'Sudah dipakai' : 'Berlaku' }}</span>
                    </span>

                    <span
                        v-if="ageRating"
                        class="rounded-md bg-background px-2.5 py-1 text-xs font-semibold text-foreground"
                    >
                        {{ formatAgeRating(ageRating) }}
                    </span>
                </div>

                <span
                    class="inline-flex items-center rounded-lg bg-[var(--accent)] px-3 py-1 text-sm font-bold text-[var(--on-accent)] tabular-nums"
                >
                    Kursi {{ seatLabel }}
                </span>
            </div>

            <div class="space-y-1">
                <component
                    :is="headingLevel"
                    class="text-lg font-bold tracking-tight text-foreground sm:text-xl"
                >
                    {{ filmTitle }}
                </component>
                <p
                    v-if="formattedBookingCode"
                    class="text-xs text-muted-foreground tabular-nums"
                >
                    Kode booking:
                    <span class="font-semibold text-foreground">{{
                        formattedBookingCode
                    }}</span>
                </p>
            </div>

            <div class="grid gap-3 text-sm sm:grid-cols-2">
                <div class="space-y-0.5">
                    <p class="text-xs font-medium text-muted-foreground">
                        Bioskop dan studio
                    </p>
                    <p
                        class="flex items-start gap-1.5 font-semibold text-foreground"
                    >
                        <Building2
                            class="mt-0.5 size-4 shrink-0 text-primary"
                            aria-hidden="true"
                        />
                        <span>{{ cinemaName }}</span>
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ studioName }} ({{ studioTypeLabel }})
                    </p>
                </div>

                <div class="space-y-0.5">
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
                        <DateTimeWib :value="startsAt" format="date" />
                    </p>
                    <p
                        class="flex items-center gap-1.5 text-xs text-muted-foreground tabular-nums"
                    >
                        <Clock class="size-3.5 shrink-0" aria-hidden="true" />
                        <DateTimeWib :value="startsAt" format="time" />
                        <template v-if="endsAt">
                            <span>sampai</span>
                            <DateTimeWib :value="endsAt" format="time" />
                        </template>
                    </p>
                </div>
            </div>
        </div>

        <div
            class="border-t-2 border-dashed border-border/50 bg-background p-5 sm:p-6"
        >
            <div class="flex flex-col items-center gap-4 text-center">
                <div
                    class="relative flex aspect-square w-full max-w-[240px] items-center justify-center rounded-xl border border-border/50 bg-white p-3"
                >
                    <div
                        v-if="qrLoadState === 'error'"
                        role="alert"
                        class="flex flex-col items-center gap-3 px-3 text-center"
                    >
                        <AlertCircle
                            class="size-7 text-[var(--danger)]"
                            aria-hidden="true"
                        />
                        <p
                            class="text-xs font-semibold text-[var(--danger-text)]"
                        >
                            Kode QR gagal dimuat.
                        </p>
                        <button
                            type="button"
                            class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-border/60 bg-background px-3.5 text-xs font-semibold text-foreground transition-colors hover:bg-[var(--surface)]"
                            @click="retryQrLoad"
                        >
                            <RefreshCw
                                class="size-3.5 shrink-0"
                                aria-hidden="true"
                            />
                            <span>Muat Ulang QR</span>
                        </button>
                    </div>

                    <template v-else>
                        <div
                            v-if="qrLoadState === 'loading'"
                            aria-hidden="true"
                            class="absolute inset-3 rounded-lg bg-[var(--neutral-bg)]/70"
                        />
                        <img
                            :src="qrSrc"
                            :alt="`Kode QR tiket kursi ${seatLabel}`"
                            width="240"
                            height="240"
                            :class="[
                                'size-full object-contain',
                                isUsed ? 'opacity-65' : 'opacity-100',
                            ]"
                            @load="handleQrLoad"
                            @error="handleQrError"
                        />
                    </template>
                </div>

                <div class="space-y-1">
                    <p class="text-xs font-medium text-muted-foreground">
                        Kode tiket
                    </p>
                    <p
                        class="text-xl font-bold tracking-widest text-primary tabular-nums"
                    >
                        {{ formattedTicketCode }}
                    </p>
                </div>

                <div
                    v-if="isUsed && usedAt"
                    class="w-full rounded-xl border border-border/40 bg-[var(--neutral-bg)] px-3.5 py-2.5 text-xs text-[var(--neutral-text)]"
                >
                    Tiket ini sudah dipindai pada
                    <span class="font-semibold tabular-nums">
                        <DateTimeWib :value="usedAt" format="datetime" /> </span
                    >.
                </div>

                <p
                    class="w-full rounded-xl border border-border/30 bg-[var(--surface)] px-3.5 py-2.5 text-xs leading-relaxed text-muted-foreground"
                >
                    Dapat dipindai mulai
                    {{ validationWindowBeforeMinutes }} menit sebelum film
                    dimulai<template v-if="validationWindowStartsAt">
                        (mulai
                        <span
                            class="font-semibold text-foreground tabular-nums"
                        >
                            <DateTimeWib
                                :value="validationWindowStartsAt"
                                format="time"
                            /> </span
                        >)</template
                    >.
                </p>

                <Link
                    v-if="showDetailLink"
                    :href="ticketsShow(ulid)"
                    class="inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-primary bg-background px-4 text-sm font-semibold text-primary transition-colors hover:bg-[var(--primary-soft-bg)]"
                >
                    Buka E-Tiket Kursi {{ seatLabel }}
                </Link>
            </div>
        </div>
    </article>
</template>
