<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Clock, Ticket } from '@lucide/vue';
import { computed, useId } from 'vue';
import DateTimeWib from '@/components/DateTimeWib.vue';
import MoneyText from '@/components/MoneyText.vue';
import {
    formatRupiah,
    formatStudioType,
    formatTimeWib,
} from '@/composables/useFormatters';
import type { ShowtimeItem } from '@/types/catalog';

const props = withDefaults(
    defineProps<{
        showtime: ShowtimeItem;
        href?: string | null;
    }>(),
    {
        href: null,
    },
);

const reasonId = useId();

const studioTypeLabel = computed(() =>
    formatStudioType(props.showtime.studio.type),
);

const isSoldOut = computed(() => props.showtime.available_seats <= 0);
const isClosed = computed(() => !props.showtime.is_bookable);
const isSelectable = computed(
    () => props.showtime.is_bookable && !isSoldOut.value && props.href !== null,
);

const availabilityText = computed(() => {
    if (isClosed.value) {
        return 'Pemesanan ditutup';
    }

    if (isSoldOut.value) {
        return 'Kursi penuh';
    }

    if (props.showtime.is_almost_full) {
        return `Hampir penuh (${props.showtime.available_seats} kursi)`;
    }

    return `${props.showtime.available_seats} kursi tersisa`;
});

const accessibleLabel = computed(() => {
    const time = formatTimeWib(props.showtime.starts_at);
    const price = formatRupiah(props.showtime.price_per_seat);

    return `${time}, ${props.showtime.studio.name} ${studioTypeLabel.value}, ${price}, ${availabilityText.value}`;
});
</script>

<template>
    <Link
        v-if="isSelectable && href"
        :href="href"
        :aria-label="accessibleLabel"
        class="group flex min-h-[84px] flex-col justify-between rounded-xl border border-border/60 bg-background p-3.5 text-left transition-colors hover:border-primary hover:bg-[var(--surface)]"
    >
        <div class="flex items-start justify-between gap-2">
            <span
                class="text-base font-bold text-foreground group-hover:text-primary"
            >
                <DateTimeWib :value="showtime.starts_at" format="time" />
            </span>

            <span
                :class="
                    showtime.studio.type === 'premier'
                        ? 'rounded-md bg-[var(--accent)] px-2 py-0.5 text-[11px] font-semibold text-[var(--on-accent)]'
                        : 'rounded-md bg-[var(--neutral-bg)] px-2 py-0.5 text-[11px] font-semibold text-[var(--neutral-text)]'
                "
            >
                {{ studioTypeLabel }}
            </span>
        </div>

        <div class="mt-2 space-y-1">
            <div
                class="flex items-center justify-between gap-2 text-xs text-muted-foreground"
            >
                <span class="truncate">{{ showtime.studio.name }}</span>
                <span class="font-semibold text-foreground">
                    <MoneyText :value="showtime.price_per_seat" />
                </span>
            </div>

            <p
                class="flex items-center gap-1 text-xs font-medium"
                :class="
                    showtime.is_almost_full
                        ? 'text-[var(--warning-text)]'
                        : 'text-[var(--success-text)]'
                "
            >
                <Ticket class="size-3.5 shrink-0" aria-hidden="true" />
                <span>{{ availabilityText }}</span>
            </p>
        </div>
    </Link>

    <button
        v-else
        type="button"
        disabled
        :aria-label="accessibleLabel"
        :aria-describedby="isClosed ? reasonId : undefined"
        class="flex min-h-[84px] flex-col justify-between rounded-xl border border-border/40 bg-[var(--neutral-bg)]/55 p-3.5 text-left text-muted-foreground"
    >
        <div class="flex items-start justify-between gap-2">
            <span class="text-base font-bold text-foreground/75">
                <DateTimeWib :value="showtime.starts_at" format="time" />
            </span>

            <span
                class="rounded-md bg-[var(--neutral-bg)] px-2 py-0.5 text-[11px] font-semibold text-[var(--neutral-text)]"
            >
                {{ studioTypeLabel }}
            </span>
        </div>

        <div class="mt-2 space-y-1">
            <div class="flex items-center justify-between gap-2 text-xs">
                <span class="truncate">{{ showtime.studio.name }}</span>
                <span class="font-semibold">
                    <MoneyText :value="showtime.price_per_seat" />
                </span>
            </div>

            <p
                v-if="isClosed"
                :id="reasonId"
                class="flex items-center gap-1 text-xs font-medium text-[var(--neutral-text)]"
            >
                <Clock class="size-3.5 shrink-0" aria-hidden="true" />
                <span>Pemesanan ditutup (10 menit sebelum film dimulai).</span>
            </p>
            <p
                v-else-if="isSoldOut"
                class="text-xs font-medium text-[var(--danger-text)]"
            >
                Kursi penuh
            </p>
            <!-- TODO(C1): hubungkan ke route showtimes.show lewat Wayfinder -->
            <p v-else class="text-xs font-medium text-[var(--neutral-text)]">
                Pilih kursi segera hadir
            </p>
        </div>
    </button>
</template>
