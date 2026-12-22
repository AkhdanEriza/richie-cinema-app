<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';

withDefaults(
    defineProps<{
        variant: 'film-grid' | 'showtime-list' | 'cinema-list' | 'booking-list';
        count?: number;
    }>(),
    {
        count: 4,
    },
);
</script>

<template>
    <div role="status" aria-live="polite" class="space-y-4">
        <span class="sr-only">Memuat data...</span>

        <div
            v-if="variant === 'film-grid'"
            class="grid grid-cols-2 gap-4 sm:gap-5 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5"
        >
            <div
                v-for="item in count"
                :key="item"
                class="overflow-hidden rounded-xl border border-border/30 bg-card p-3"
            >
                <Skeleton
                    class="aspect-[2/3] w-full rounded-lg bg-[var(--neutral-bg)]"
                />
                <Skeleton class="mt-3 h-4 w-4/5 bg-[var(--neutral-bg)]" />
                <Skeleton class="mt-2 h-3.5 w-3/5 bg-[var(--neutral-bg)]" />
            </div>
        </div>

        <div
            v-else-if="variant === 'cinema-list'"
            class="grid gap-4 md:grid-cols-2 lg:grid-cols-3"
        >
            <div
                v-for="item in count"
                :key="item"
                class="rounded-2xl border border-border/30 bg-card p-5"
            >
                <Skeleton class="h-5 w-2/3 bg-[var(--neutral-bg)]" />
                <Skeleton class="mt-2 h-4 w-1/3 bg-[var(--neutral-bg)]" />
                <Skeleton class="mt-4 h-4 w-full bg-[var(--neutral-bg)]" />
                <Skeleton
                    class="mt-4 h-11 w-36 rounded-lg bg-[var(--neutral-bg)]"
                />
            </div>
        </div>

        <div v-else-if="variant === 'booking-list'" class="space-y-4">
            <div
                v-for="item in count"
                :key="item"
                class="flex flex-col gap-4 rounded-2xl border border-border/30 bg-card p-4 sm:flex-row sm:p-5"
            >
                <Skeleton
                    class="h-28 w-20 shrink-0 rounded-lg bg-[var(--neutral-bg)]"
                />
                <div class="min-w-0 flex-1 space-y-2.5">
                    <div class="flex flex-wrap gap-2">
                        <Skeleton
                            class="h-6 w-32 rounded-md bg-[var(--neutral-bg)]"
                        />
                        <Skeleton
                            class="h-6 w-20 rounded-md bg-[var(--neutral-bg)]"
                        />
                    </div>
                    <Skeleton class="h-5 w-3/5 bg-[var(--neutral-bg)]" />
                    <Skeleton class="h-4 w-2/5 bg-[var(--neutral-bg)]" />
                    <Skeleton class="h-4 w-1/2 bg-[var(--neutral-bg)]" />
                </div>
                <div class="flex flex-col justify-between gap-3 sm:items-end">
                    <Skeleton class="h-5 w-24 bg-[var(--neutral-bg)]" />
                    <Skeleton
                        class="h-11 w-40 rounded-xl bg-[var(--neutral-bg)]"
                    />
                </div>
            </div>
        </div>

        <div v-else class="space-y-4">
            <div
                v-for="item in count"
                :key="item"
                class="rounded-2xl border border-border/30 bg-card p-5"
            >
                <Skeleton class="h-5 w-48 bg-[var(--neutral-bg)]" />
                <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <Skeleton class="h-20 rounded-xl bg-[var(--neutral-bg)]" />
                    <Skeleton class="h-20 rounded-xl bg-[var(--neutral-bg)]" />
                    <Skeleton class="h-20 rounded-xl bg-[var(--neutral-bg)]" />
                    <Skeleton class="h-20 rounded-xl bg-[var(--neutral-bg)]" />
                </div>
            </div>
        </div>
    </div>
</template>
