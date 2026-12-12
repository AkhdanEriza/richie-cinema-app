<script setup lang="ts">
import { RotateCcw } from '@lucide/vue';
import { computed } from 'vue';
import {
    formatShortDateTabWib,
    toWibDateString,
} from '@/composables/useFormatters';
import type { CinemaOption, StudioType } from '@/types/catalog';

const props = withDefaults(
    defineProps<{
        dates: string[];
        selectedDate: string;
        serverNow: string;
        cinemas?: CinemaOption[];
        selectedCinema?: string | null;
        selectedStudioType?: StudioType | null;
        showCinemaFilters?: boolean;
    }>(),
    {
        cinemas: () => [],
        selectedCinema: null,
        selectedStudioType: null,
        showCinemaFilters: false,
    },
);

const emit = defineEmits<{
    selectDate: [date: string];
    updateCinema: [slug: string | null];
    updateStudioType: [studioType: StudioType | null];
    resetFilters: [];
}>();

const todayWib = computed(() => toWibDateString(props.serverNow));

const dateOptions = computed(() => {
    const merged = new Set<string>(props.dates);
    if (props.selectedDate) {
        merged.add(props.selectedDate);
    }

    return Array.from(merged)
        .sort()
        .map((ymd) => ({
            ymd,
            hasShowtimes: props.dates.includes(ymd),
            ...formatShortDateTabWib(ymd, todayWib.value),
        }));
});

const hasSecondaryFilter = computed(
    () => props.selectedCinema !== null || props.selectedStudioType !== null,
);

function onCinemaChange(event: Event): void {
    const value = (event.target as HTMLSelectElement).value;
    emit('updateCinema', value !== '' ? value : null);
}

function onStudioTypeChange(event: Event): void {
    const value = (event.target as HTMLSelectElement).value as StudioType | '';
    emit('updateStudioType', value !== '' ? value : null);
}
</script>

<template>
    <div
        class="min-w-0 space-y-4 rounded-2xl border border-border/40 bg-[var(--surface)] p-4 sm:p-5"
    >
        <div class="space-y-2">
            <p class="text-xs font-semibold text-foreground">
                Pilih tanggal tayang (WIB)
            </p>
            <div
                role="group"
                aria-label="Pemilih tanggal tayang"
                class="flex gap-2 overflow-x-auto pb-1"
            >
                <button
                    v-for="option in dateOptions"
                    :key="option.ymd"
                    type="button"
                    :aria-pressed="option.ymd === selectedDate"
                    :aria-label="option.fullLabel"
                    :class="
                        option.ymd === selectedDate
                            ? 'flex min-h-11 shrink-0 flex-col items-start justify-center rounded-xl bg-primary px-4 py-2 text-left text-primary-foreground'
                            : 'flex min-h-11 shrink-0 flex-col items-start justify-center rounded-xl border border-border/60 bg-background px-4 py-2 text-left text-foreground transition-colors hover:border-primary hover:bg-card'
                    "
                    @click="emit('selectDate', option.ymd)"
                >
                    <span class="text-[11px] font-medium opacity-90">
                        {{ option.weekday }}
                    </span>
                    <span class="text-sm font-bold tabular-nums">
                        {{ option.dayMonth }}
                    </span>
                </button>
            </div>
        </div>

        <div
            v-if="showCinemaFilters"
            class="grid gap-3 border-t border-border/25 pt-4 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_auto] lg:items-end"
        >
            <div class="flex flex-col gap-1.5">
                <label
                    for="showtime-cinema-filter"
                    class="text-xs font-semibold text-foreground"
                >
                    Bioskop
                </label>
                <select
                    id="showtime-cinema-filter"
                    :value="selectedCinema ?? ''"
                    class="min-h-11 rounded-lg border border-border/70 bg-background px-3 text-sm text-foreground focus:border-primary"
                    @change="onCinemaChange"
                >
                    <option value="">Semua bioskop</option>
                    <option
                        v-for="cinema in cinemas"
                        :key="cinema.slug"
                        :value="cinema.slug"
                    >
                        {{ cinema.name }}
                    </option>
                </select>
            </div>

            <div class="flex flex-col gap-1.5">
                <label
                    for="showtime-studio-type-filter"
                    class="text-xs font-semibold text-foreground"
                >
                    Tipe studio
                </label>
                <select
                    id="showtime-studio-type-filter"
                    :value="selectedStudioType ?? ''"
                    class="min-h-11 rounded-lg border border-border/70 bg-background px-3 text-sm text-foreground focus:border-primary"
                    @change="onStudioTypeChange"
                >
                    <option value="">Semua tipe studio</option>
                    <option value="regular">Reguler</option>
                    <option value="premier">Premier</option>
                    <option value="large_screen">Layar Lebar</option>
                </select>
            </div>

            <div v-if="hasSecondaryFilter">
                <button
                    type="button"
                    class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-lg border border-border/70 bg-background px-4 text-xs font-semibold text-foreground transition-colors hover:bg-card lg:w-auto"
                    @click="emit('resetFilters')"
                >
                    <RotateCcw class="size-3.5" aria-hidden="true" />
                    <span>Hapus Filter</span>
                </button>
            </div>
        </div>
    </div>
</template>
