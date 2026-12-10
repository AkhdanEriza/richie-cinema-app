<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ErrorLayout from '@/layouts/ErrorLayout.vue';

withDefaults(
    defineProps<{
        retryAfter?: number | null;
        reloadUrl?: string | null;
    }>(),
    {
        retryAfter: null,
        reloadUrl: null,
    },
);
</script>

<template>
    <Head title="Terlalu banyak permintaan" />

    <ErrorLayout
        :status="429"
        title="Terlalu banyak permintaan"
        description="Tunggu sebentar sebelum mencoba lagi."
        badge-label="Batas permintaan"
        tone="warning"
        :retry-after="retryAfter"
        :reload-url="reloadUrl"
        show-reload-secondary
    />
</template>
