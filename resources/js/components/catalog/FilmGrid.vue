<script setup lang="ts">
import FilmCard from '@/components/catalog/FilmCard.vue';
import type { FilmCardItem } from '@/types/catalog';

withDefaults(
    defineProps<{
        films: FilmCardItem[];
        eagerCount?: number;
        showReleaseDate?: boolean;
    }>(),
    {
        eagerCount: 0,
        showReleaseDate: false,
    },
);
</script>

<template>
    <div
        class="grid grid-cols-2 gap-4 sm:gap-5 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5"
    >
        <FilmCard
            v-for="(film, index) in films"
            :key="film.slug"
            :film="film"
            :eager="index < eagerCount"
            :show-release-date="showReleaseDate"
        />
    </div>
</template>
