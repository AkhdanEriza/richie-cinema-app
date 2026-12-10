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
    <Head title="Layanan belum tersedia" />

    <ErrorLayout
        :status="503"
        title="Layanan belum tersedia"
        description="Layanan sedang tidak tersedia. Kembali lagi sebentar lagi, ya."
        badge-label="Sedang tidak tersedia"
        tone="warning"
        :retry-after="retryAfter"
        :reload-url="reloadUrl"
        show-reload-primary
        use-full-navigation-home
    />
</template>
