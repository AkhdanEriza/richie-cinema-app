<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import type { PaginationMeta } from '@/types/catalog';

const props = withDefaults(
    defineProps<{
        meta: PaginationMeta;
        itemLabel?: string;
    }>(),
    {
        itemLabel: 'film',
    },
);

const emit = defineEmits<{
    change: [page: number];
}>();

const visiblePages = computed<number[]>(() => {
    const total = props.meta.last_page;
    const current = props.meta.page;

    if (total <= 7) {
        return Array.from({ length: total }, (_, idx) => idx + 1);
    }

    const pages = new Set<number>([1, total, current]);
    if (current > 1) {
        pages.add(current - 1);
    }
    if (current < total) {
        pages.add(current + 1);
    }

    return Array.from(pages).sort((a, b) => a - b);
});
</script>

<template>
    <nav
        v-if="meta.last_page > 1"
        aria-label="Navigasi halaman"
        class="flex flex-wrap items-center justify-between gap-3 border-t border-border/30 pt-6"
    >
        <p class="text-sm text-muted-foreground tabular-nums">
            Halaman {{ meta.page }} dari {{ meta.last_page }} ({{ meta.total }}
            {{ itemLabel }})
        </p>

        <div class="flex flex-wrap items-center gap-1.5">
            <button
                type="button"
                :disabled="meta.page <= 1"
                aria-label="Halaman sebelumnya"
                class="inline-flex min-h-11 min-w-11 items-center justify-center gap-1 rounded-lg border border-border/60 bg-background px-3 text-sm font-medium text-foreground transition-colors hover:bg-[var(--surface)] disabled:opacity-45"
                @click="emit('change', meta.page - 1)"
            >
                <ChevronLeft class="size-4" aria-hidden="true" />
                <span class="hidden sm:inline">Sebelumnya</span>
            </button>

            <template
                v-for="(pageNumber, index) in visiblePages"
                :key="pageNumber"
            >
                <span
                    v-if="index > 0 && pageNumber - visiblePages[index - 1] > 1"
                    class="px-1.5 text-sm text-muted-foreground"
                    aria-hidden="true"
                >
                    ...
                </span>
                <button
                    type="button"
                    :aria-current="
                        pageNumber === meta.page ? 'page' : undefined
                    "
                    :aria-label="`Halaman ${pageNumber}`"
                    :class="
                        pageNumber === meta.page
                            ? 'inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg bg-primary px-3.5 text-sm font-bold text-primary-foreground tabular-nums'
                            : 'inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg border border-border/60 bg-background px-3.5 text-sm font-medium text-foreground tabular-nums transition-colors hover:bg-[var(--surface)]'
                    "
                    @click="emit('change', pageNumber)"
                >
                    {{ pageNumber }}
                </button>
            </template>

            <button
                type="button"
                :disabled="meta.page >= meta.last_page"
                aria-label="Halaman berikutnya"
                class="inline-flex min-h-11 min-w-11 items-center justify-center gap-1 rounded-lg border border-border/60 bg-background px-3 text-sm font-medium text-foreground transition-colors hover:bg-[var(--surface)] disabled:opacity-45"
                @click="emit('change', meta.page + 1)"
            >
                <span class="hidden sm:inline">Berikutnya</span>
                <ChevronRight class="size-4" aria-hidden="true" />
            </button>
        </div>
    </nav>
</template>
