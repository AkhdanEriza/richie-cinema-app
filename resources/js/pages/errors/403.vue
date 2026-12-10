<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ErrorLayout from '@/layouts/ErrorLayout.vue';
</script>

<template>
    <Head title="Akses ditolak" />

    <ErrorLayout
        :status="403"
        title="Akses ditolak"
        description="Kamu tidak punya izin untuk membuka halaman ini."
        badge-label="Izin terbatas"
        tone="danger"
    />
</template>
