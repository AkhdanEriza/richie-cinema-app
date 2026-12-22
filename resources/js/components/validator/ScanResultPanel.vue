<script setup lang="ts">
import {
    CheckCircle2,
    Clock,
    Pause,
    Play,
    RotateCcw,
    ScanLine,
    ShieldAlert,
    XCircle,
} from '@lucide/vue';
import { computed, onUnmounted, ref, watch } from 'vue';
import DateTimeWib from '@/components/DateTimeWib.vue';
import { formatStudioType } from '@/composables/useFormatters';
import type { TicketValidationResult } from '@/types/validator';

const props = withDefaults(
    defineProps<{
        result: TicketValidationResult | null;
        autoResetSeconds?: number;
    }>(),
    {
        autoResetSeconds: 6,
    },
);

const emit = defineEmits<{
    dismiss: [];
}>();

const paused = ref(false);
let resetTimer: ReturnType<typeof setTimeout> | null = null;

function clearResetTimer(): void {
    if (resetTimer !== null) {
        clearTimeout(resetTimer);
        resetTimer = null;
    }
}

function scheduleReset(): void {
    clearResetTimer();

    if (props.result === null || paused.value || props.autoResetSeconds <= 0) {
        return;
    }

    resetTimer = setTimeout(() => {
        emit('dismiss');
    }, props.autoResetSeconds * 1000);
}

watch(
    () => props.result,
    (nextResult) => {
        paused.value = false;
        if (nextResult !== null) {
            scheduleReset();
        } else {
            clearResetTimer();
        }
    },
    { immediate: true },
);

function togglePause(): void {
    paused.value = !paused.value;
    if (paused.value) {
        clearResetTimer();
    } else {
        scheduleReset();
    }
}

function handleDismiss(): void {
    clearResetTimer();
    emit('dismiss');
}

onUnmounted(() => {
    clearResetTimer();
});

const panelStyle = computed(() => {
    if (props.result === null) {
        return {
            container:
                'border-dashed border-border/60 bg-[var(--surface)] text-foreground',
            iconWrap: 'bg-[var(--primary-soft-bg)] text-primary',
            icon: ScanLine,
            heading: 'Siap memindai tiket berikutnya',
        };
    }

    switch (props.result.outcome) {
        case 'accepted':
            return {
                container:
                    'border-2 border-[var(--success)] bg-[var(--success-bg)] text-[var(--success-text)]',
                iconWrap: 'bg-[var(--success)] text-white',
                icon: CheckCircle2,
                heading: props.result.message,
            };
        case 'rejected_outside_window':
            return {
                container:
                    'border-2 border-[var(--warning-text)] bg-[var(--warning-bg)] text-[var(--warning-text)]',
                iconWrap: 'bg-[var(--warning-text)] text-white',
                icon: Clock,
                heading: props.result.message,
            };
        case 'rejected_already_used':
            return {
                container:
                    'border-2 border-[var(--danger)] bg-[var(--danger-bg)] text-[var(--danger-text)]',
                iconWrap: 'bg-[var(--danger)] text-white',
                icon: XCircle,
                heading: props.result.message,
            };
        default:
            return {
                container:
                    'border-2 border-[var(--danger)] bg-[var(--danger-bg)] text-[var(--danger-text)]',
                iconWrap: 'bg-[var(--danger)] text-white',
                icon: ShieldAlert,
                heading: props.result.message,
            };
    }
});
</script>

<template>
    <section
        aria-label="Hasil validasi tiket"
        aria-live="assertive"
        aria-atomic="true"
        :class="['rounded-2xl border p-5 sm:p-7', panelStyle.container]"
    >
        <div
            v-if="result === null"
            class="flex flex-col items-center gap-3 py-4 text-center sm:flex-row sm:text-left"
        >
            <span
                :class="[
                    'flex size-14 shrink-0 items-center justify-center rounded-2xl',
                    panelStyle.iconWrap,
                ]"
                aria-hidden="true"
            >
                <component :is="panelStyle.icon" class="size-7" />
            </span>
            <div class="space-y-1">
                <h2 class="text-lg font-bold sm:text-xl">
                    {{ panelStyle.heading }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    Pindai kode QR atau masukkan kode tiket 10 karakter pada
                    kolom di atas.
                </p>
            </div>
        </div>

        <div v-else class="space-y-5">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start">
                <span
                    :class="[
                        'flex size-16 shrink-0 items-center justify-center rounded-2xl',
                        panelStyle.iconWrap,
                    ]"
                    aria-hidden="true"
                >
                    <component :is="panelStyle.icon" class="size-9" />
                </span>

                <div class="min-w-0 flex-1 space-y-2">
                    <h2
                        class="text-2xl leading-tight font-extrabold sm:text-3xl"
                    >
                        {{ panelStyle.heading }}
                    </h2>

                    <div
                        v-if="result.outcome === 'accepted' && result.details"
                        class="grid gap-3 pt-2 sm:grid-cols-2"
                    >
                        <div
                            class="rounded-xl bg-white/80 p-3.5 text-foreground"
                        >
                            <p
                                class="text-xs font-semibold text-muted-foreground"
                            >
                                Film
                            </p>
                            <p class="mt-0.5 text-base font-bold sm:text-lg">
                                {{ result.details.film_title }}
                            </p>
                        </div>

                        <div
                            class="rounded-xl bg-white/80 p-3.5 text-foreground"
                        >
                            <p
                                class="text-xs font-semibold text-muted-foreground"
                            >
                                Kursi
                            </p>
                            <p
                                class="mt-0.5 text-2xl font-extrabold text-[var(--success-text)] tabular-nums"
                            >
                                {{ result.details.seat_label }}
                            </p>
                        </div>

                        <div
                            class="rounded-xl bg-white/80 p-3.5 text-foreground"
                        >
                            <p
                                class="text-xs font-semibold text-muted-foreground"
                            >
                                Studio
                            </p>
                            <p class="mt-0.5 text-base font-bold">
                                {{ result.details.studio_name }}
                                <span
                                    v-if="result.details.studio_type"
                                    class="font-medium text-muted-foreground"
                                >
                                    ({{
                                        formatStudioType(
                                            result.details.studio_type,
                                        )
                                    }})
                                </span>
                            </p>
                        </div>

                        <div
                            v-if="result.details.starts_at"
                            class="rounded-xl bg-white/80 p-3.5 text-foreground"
                        >
                            <p
                                class="text-xs font-semibold text-muted-foreground"
                            >
                                Jadwal Tayang
                            </p>
                            <p class="mt-0.5 text-base font-bold tabular-nums">
                                <DateTimeWib
                                    :value="result.details.starts_at"
                                    format="time"
                                />
                                <template v-if="result.details.ends_at">
                                    s.d.
                                    <DateTimeWib
                                        :value="result.details.ends_at"
                                        format="time"
                                    />
                                </template>
                            </p>
                        </div>
                    </div>

                    <p
                        v-else-if="
                            result.outcome === 'rejected_already_used' &&
                            result.details?.used_at
                        "
                        class="text-base font-semibold"
                    >
                        Waktu pemakaian:
                        <DateTimeWib
                            :value="result.details.used_at"
                            format="datetime"
                        />
                    </p>

                    <p
                        v-else-if="
                            result.outcome === 'rejected_outside_window' &&
                            result.details?.starts_at
                        "
                        class="text-base font-semibold"
                    >
                        Jadwal film:
                        <DateTimeWib
                            :value="result.details.starts_at"
                            format="datetime"
                        />
                        <template v-if="result.details.ends_at">
                            s.d.
                            <DateTimeWib
                                :value="result.details.ends_at"
                                format="time"
                            />
                        </template>
                    </p>
                </div>
            </div>

            <div
                class="flex flex-wrap items-center justify-between gap-3 border-t border-current/15 pt-4"
            >
                <p class="text-xs font-medium sm:text-sm">
                    <template v-if="paused">
                        Tampilan ditahan agar mudah dibaca.
                    </template>
                    <template v-else>
                        Kembali siap memindai otomatis dalam
                        {{ autoResetSeconds }} detik.
                    </template>
                </p>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        :aria-pressed="paused"
                        class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-current/30 bg-white/80 px-4 text-sm font-semibold text-foreground transition-colors hover:bg-white"
                        @click="togglePause"
                    >
                        <Play
                            v-if="paused"
                            class="size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <Pause
                            v-else
                            class="size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span>{{
                            paused ? 'Lanjutkan Otomatis' : 'Tahan Tampilan'
                        }}</span>
                    </button>

                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-foreground px-4 text-sm font-semibold text-background transition-opacity hover:opacity-90"
                        @click="handleDismiss"
                    >
                        <RotateCcw class="size-4 shrink-0" aria-hidden="true" />
                        <span>Pindai Berikutnya</span>
                    </button>
                </div>
            </div>
        </div>
    </section>
</template>
