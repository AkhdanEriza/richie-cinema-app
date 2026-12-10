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
    <Head title="Sesi berakhir" />

    <ErrorLayout
        :status="419"
        title="Sesi berakhir"
        description="Sesi kamu sudah berakhir. Muat ulang halaman lalu coba lagi."
        badge-label="Perlu muat ulang"
        tone="warning"
        :reload-url="reloadUrl"
        show-reload-primary
        use-full-navigation-home
    />
</template>
