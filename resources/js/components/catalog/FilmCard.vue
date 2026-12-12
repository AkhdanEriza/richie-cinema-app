<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Calendar, Clock, Film as FilmIcon } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import {
    formatAgeRating,
    formatDateWib,
    formatDuration,
} from '@/composables/useFormatters';
import { show as filmShow } from '@/routes/films';
import type { FilmCardItem } from '@/types/catalog';

const props = withDefaults(
    defineProps<{
        film: FilmCardItem;
        eager?: boolean;
        showReleaseDate?: boolean;
    }>(),
    {
        eager: false,
        showReleaseDate: false,
    },
);

const posterFailed = ref(false);

watch(
    () => props.film.poster_url,
    () => {
        posterFailed.value = false;
    },
);

const hasPoster = computed(
    () => props.film.poster_url !== null && !posterFailed.value,
);

const displayGenres = computed(() => props.film.genres.slice(0, 2));
</script>

<template>
    <Link
        :href="filmShow(film.slug)"
        class="group flex h-full flex-col overflow-hidden rounded-2xl border border-border/40 bg-card transition-colors hover:border-primary"
    >
        <div
            class="relative aspect-[2/3] w-full overflow-hidden bg-[var(--surface)]"
        >
            <img
                v-if="hasPoster"
                :src="film.poster_url ?? undefined"
                :alt="`Poster film ${film.title}`"
                width="400"
                height="600"
                :loading="eager ? 'eager' : 'lazy'"
                :fetchpriority="eager ? 'high' : 'auto'"
                class="h-full w-full object-cover transition-transform duration-200 group-hover:scale-[1.02]"
                @error="posterFailed = true"
            />
            <div
                v-else
                class="flex h-full w-full flex-col items-center justify-center gap-2 bg-[var(--primary-soft-bg)] p-4 text-center text-[var(--primary-soft-text)]"
            >
                <FilmIcon class="size-8 shrink-0" aria-hidden="true" />
                <span class="text-xs font-semibold">{{ film.title }}</span>
            </div>

            <span
                class="absolute top-2.5 left-2.5 rounded-md bg-background/95 px-2 py-0.5 text-xs font-bold text-foreground shadow-xs"
            >
                {{ formatAgeRating(film.age_rating) }}
            </span>
        </div>

        <div class="flex flex-1 flex-col justify-between gap-2.5 p-3.5">
            <div>
                <h3
                    class="line-clamp-2 text-sm leading-snug font-bold text-foreground group-hover:text-primary sm:text-base"
                >
                    {{ film.title }}
                </h3>

                <div
                    v-if="displayGenres.length > 0"
                    class="mt-1.5 flex flex-wrap gap-1"
                >
                    <span
                        v-for="genre in displayGenres"
                        :key="genre.slug"
                        class="rounded-md bg-[var(--surface)] px-2 py-0.5 text-[11px] font-medium text-muted-foreground"
                    >
                        {{ genre.name }}
                    </span>
                </div>
            </div>

            <div class="space-y-1 text-xs text-muted-foreground">
                <p class="flex items-center gap-1.5">
                    <Clock class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ formatDuration(film.duration_minutes) }}</span>
                </p>

                <p
                    v-if="showReleaseDate || film.status === 'coming_soon'"
                    class="flex items-center gap-1.5 font-medium text-[var(--primary-soft-text)]"
                >
                    <Calendar class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>Rilis {{ formatDateWib(film.release_date) }}</span>
                </p>
            </div>
        </div>
    </Link>
</template>
