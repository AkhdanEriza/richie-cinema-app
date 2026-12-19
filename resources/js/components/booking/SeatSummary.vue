<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Clock, Loader2, X } from '@lucide/vue';
import { computed, useId } from 'vue';
import MoneyText from '@/components/MoneyText.vue';

const props = withDefaults(
    defineProps<{
        selected: string[];
        pricePerSeat: number;
        max: number;
        isBookable: boolean;
        seatHoldMinutes?: number;
        bookingCloseMinutesBefore?: number;
        submitLabel?: string;
        submitHref?: string | { url: string } | null;
        submitDisabled?: boolean;
        submitHint?: string | null;
        processing?: boolean;
    }>(),
    {
        seatHoldMinutes: 10,
        bookingCloseMinutesBefore: 10,
        submitLabel: 'Lanjut',
        submitHref: null,
        submitDisabled: false,
        submitHint: null,
        processing: false,
    },
);

const emit = defineEmits<{
    submit: [];
    removeSeat: [label: string];
    clearAll: [];
}>();

const hintId = useId();

const sortedSelected = computed(() =>
    [...props.selected].sort((a, b) =>
        a.localeCompare(b, 'en', { numeric: true }),
    ),
);

const estimatedTotal = computed(
    () => props.selected.length * props.pricePerSeat,
);

const resolvedHref = computed(() => {
    if (!props.submitHref) {
        return null;
    }

    return typeof props.submitHref === 'string'
        ? props.submitHref
        : props.submitHref.url;
});

const canNavigateLink = computed(
    () => props.isBookable && resolvedHref.value !== null && !props.processing,
);

const isButtonDisabled = computed(
    () => !props.isBookable || props.submitDisabled || props.processing,
);
</script>

<template>
    <aside
        data-mobile-sticky-bar
        aria-label="Ringkasan pilihan kursi"
        class="fixed inset-x-0 bottom-[calc(57px+env(safe-area-inset-bottom))] z-30 border-t border-border/50 bg-background px-4 py-3 shadow-[0_-4px_16px_rgb(15_23_42/0.08)] md:static md:inset-auto md:bottom-auto md:z-auto md:rounded-2xl md:border md:border-border/40 md:bg-[var(--surface)] md:p-5 md:shadow-none lg:sticky lg:top-24"
    >
        <!-- Mobile compact sticky bar -->
        <div class="flex items-center justify-between gap-3 md:hidden">
            <div class="min-w-0">
                <p class="truncate text-xs font-semibold text-foreground">
                    <template v-if="sortedSelected.length > 0">
                        {{ sortedSelected.join(', ') }}
                        <span class="font-normal text-muted-foreground">
                            ({{ sortedSelected.length }}/{{ max }})
                        </span>
                    </template>
                    <template v-else>Belum ada kursi dipilih</template>
                </p>
                <p class="text-base font-bold text-foreground tabular-nums">
                    <MoneyText :value="estimatedTotal" />
                </p>
            </div>

            <Link
                v-if="canNavigateLink && resolvedHref"
                :href="resolvedHref"
                class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
            >
                {{ submitLabel }}
            </Link>
            <button
                v-else
                type="button"
                :disabled="isButtonDisabled"
                :aria-describedby="submitHint ? hintId : undefined"
                class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)] disabled:bg-[var(--neutral-bg)] disabled:text-[var(--neutral-text)]"
                @click="emit('submit')"
            >
                <Loader2
                    v-if="processing"
                    class="size-4 animate-spin"
                    aria-hidden="true"
                />
                <span>{{ submitLabel }}</span>
            </button>
        </div>

        <!-- Tablet & Desktop summary card -->
        <div class="hidden space-y-5 md:block">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-base font-bold text-foreground">
                    Ringkasan Kursi
                </h2>
                <span
                    class="rounded-md bg-background px-2.5 py-1 text-xs font-semibold text-foreground tabular-nums"
                >
                    {{ sortedSelected.length }} / {{ max }}
                </span>
            </div>

            <div class="space-y-2.5">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-xs font-semibold text-muted-foreground">
                        Kursi dipilih
                    </p>
                    <button
                        v-if="sortedSelected.length > 0 && isBookable"
                        type="button"
                        class="inline-flex min-h-11 items-center rounded-lg px-2 text-xs font-semibold text-primary hover:bg-[var(--primary-soft-bg)]"
                        @click="emit('clearAll')"
                    >
                        Kosongkan
                    </button>
                </div>

                <div
                    v-if="sortedSelected.length > 0"
                    class="flex flex-wrap gap-2"
                >
                    <button
                        v-for="label in sortedSelected"
                        :key="label"
                        type="button"
                        :aria-label="`Hapus pilihan kursi ${label}`"
                        class="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-primary/40 bg-background px-3 text-xs font-bold text-foreground tabular-nums transition-colors hover:border-[var(--danger)] hover:text-[var(--danger-text)]"
                        @click="emit('removeSeat', label)"
                    >
                        <span>{{ label }}</span>
                        <X class="size-3.5" aria-hidden="true" />
                    </button>
                </div>
                <p
                    v-else
                    class="rounded-xl border border-dashed border-border/50 bg-background px-3.5 py-3 text-sm text-muted-foreground"
                >
                    Pilih kursi pada denah di samping.
                </p>
            </div>

            <div
                class="space-y-1.5 border-t border-border/30 pt-4 text-sm tabular-nums"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-muted-foreground">Harga per kursi</span>
                    <span class="font-medium text-foreground">
                        <MoneyText :value="pricePerSeat" />
                    </span>
                </div>
                <div
                    class="flex items-center justify-between gap-2 pt-1 text-base"
                >
                    <span class="font-bold text-foreground"
                        >Taksiran total</span
                    >
                    <span class="font-bold text-primary">
                        <MoneyText :value="estimatedTotal" />
                    </span>
                </div>
                <p class="text-xs text-muted-foreground">
                    Taksiran total, nominal akhir dihitung di server.
                </p>
            </div>

            <div
                class="flex items-start gap-2 rounded-xl border border-border/30 bg-background p-3 text-xs text-muted-foreground"
            >
                <Clock
                    class="mt-0.5 size-4 shrink-0 text-primary"
                    aria-hidden="true"
                />
                <p v-if="isBookable">
                    Setelah lanjut, kursi dikunci {{ seatHoldMinutes }} menit
                    untuk menyelesaikan pembayaran.
                </p>
                <p v-else>
                    Pemesanan ditutup ({{ bookingCloseMinutesBefore }} menit
                    sebelum film dimulai).
                </p>
            </div>

            <div class="space-y-2">
                <Link
                    v-if="canNavigateLink && resolvedHref"
                    :href="resolvedHref"
                    class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
                >
                    {{ submitLabel }}
                </Link>
                <button
                    v-else
                    type="button"
                    :disabled="isButtonDisabled"
                    :aria-describedby="submitHint ? hintId : undefined"
                    class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)] disabled:bg-[var(--neutral-bg)] disabled:text-[var(--neutral-text)]"
                    @click="emit('submit')"
                >
                    <Loader2
                        v-if="processing"
                        class="size-4 animate-spin"
                        aria-hidden="true"
                    />
                    <span>{{ submitLabel }}</span>
                </button>

                <p
                    v-if="submitHint"
                    :id="hintId"
                    class="text-xs leading-relaxed text-muted-foreground"
                >
                    {{ submitHint }}
                </p>
            </div>
        </div>
    </aside>
</template>
