<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ErrorLayout from '@/layouts/ErrorLayout.vue';

withDefaults(
    defineProps<{
        reloadUrl?: string | null;
    }>(),
    {
        reloadUrl: null,
    },
);
</script>

<template>
    <Head title="Terjadi kesalahan" />

    <ErrorLayout
        :status="500"
        title="Terjadi kesalahan"
        description="Maaf, ada gangguan di sisi kami. Coba lagi sebentar lagi."
        badge-label="Gangguan sistem"
        tone="danger"
        :reload-url="reloadUrl"
        show-reload-secondary
        use-full-navigation-home
    />
</template>
