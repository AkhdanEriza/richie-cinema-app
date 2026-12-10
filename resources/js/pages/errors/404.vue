<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ErrorLayout from '@/layouts/ErrorLayout.vue';
</script>

<template>
    <Head title="Halaman tidak ditemukan" />

    <ErrorLayout
        :status="404"
        title="Halaman tidak ditemukan"
        description="Halaman yang kamu cari tidak ada atau sudah dipindahkan."
        badge-label="Tidak ditemukan"
        tone="primary"
    />
</template>
