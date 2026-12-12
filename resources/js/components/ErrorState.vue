<script setup lang="ts">
import { AlertTriangle, RefreshCw } from '@lucide/vue';

withDefaults(
    defineProps<{
        title?: string;
        description?: string;
        retryLabel?: string;
    }>(),
    {
        title: 'Gagal memuat data',
        description:
            'Terjadi kendala saat mengambil data. Coba lagi sebentar lagi.',
        retryLabel: 'Coba Lagi',
    },
);

const emit = defineEmits<{
    retry: [];
}>();
</script>

<template>
    <div
        role="alert"
        class="flex flex-col items-center justify-center rounded-2xl border border-[var(--danger)]/30 bg-[var(--danger-bg)] px-6 py-8 text-center text-[var(--danger-text)]"
    >
        <AlertTriangle class="mb-3 size-6 shrink-0" aria-hidden="true" />
        <h3 class="text-base font-bold sm:text-lg">{{ title }}</h3>
        <p class="mt-1 max-w-md text-sm leading-relaxed">
            {{ description }}
        </p>

        <button
            type="button"
            class="mt-4 inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-[var(--danger)] px-5 py-2.5 text-sm font-semibold text-white transition-opacity hover:opacity-90"
            @click="emit('retry')"
        >
            <RefreshCw class="size-4 shrink-0" aria-hidden="true" />
            <span>{{ retryLabel }}</span>
        </button>
    </div>
</template>
