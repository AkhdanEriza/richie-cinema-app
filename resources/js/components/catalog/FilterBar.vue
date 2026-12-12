<script setup lang="ts">
import { Filter, RotateCcw, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { useDebouncedSearch } from '@/composables/useDebouncedSearch';
import type { FilmIndexFilters, GenreItem } from '@/types/catalog';

const props = withDefaults(
    defineProps<{
        filters: FilmIndexFilters;
        genres: GenreItem[];
        loading?: boolean;
    }>(),
    {
        loading: false,
    },
);

const emit = defineEmits<{
    apply: [filters: FilmIndexFilters];
    reset: [];
}>();

const searchInput = ref(props.filters.q ?? '');
const mobileFiltersOpen = ref(false);

watch(
    () => props.filters.q,
    (nextValue) => {
        searchInput.value = nextValue ?? '';
    },
);

const hasActiveFilter = computed(
    () =>
        Boolean(props.filters.q) ||
        props.filters.genre !== null ||
        props.filters.status !== null ||
        props.filters.sort !== 'release_date',
);

const { schedule, cancel } = useDebouncedSearch((value: string) => {
    const trimmed = value.trim();
    if (trimmed.length === 1) {
        return;
    }

    emit('apply', {
        ...props.filters,
        q: trimmed.length >= 2 ? trimmed : null,
    });
}, 300);

function handleSearchInput(event: Event): void {
    const target = event.target as HTMLInputElement;
    searchInput.value = target.value;
    schedule(target.value);
}

function submitSearch(): void {
    cancel();
    const trimmed = searchInput.value.trim();
    emit('apply', {
        ...props.filters,
        q: trimmed.length >= 2 ? trimmed : null,
    });
}

function selectStatus(status: 'now' | 'soon' | null): void {
    emit('apply', {
        ...props.filters,
        status,
    });
}

function selectGenre(event: Event): void {
    const value = (event.target as HTMLSelectElement).value;
    emit('apply', {
        ...props.filters,
        genre: value !== '' ? value : null,
    });
}

function selectSort(event: Event): void {
    const value = (event.target as HTMLSelectElement).value;
    emit('apply', {
        ...props.filters,
        sort: value === 'title' ? 'title' : 'release_date',
    });
}

function handleReset(): void {
    cancel();
    searchInput.value = '';
    emit('reset');
}
</script>

<template>
    <section
        aria-label="Filter daftar film"
        class="rounded-2xl border border-border/40 bg-[var(--surface)] p-4 sm:p-5"
    >
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <form
                class="flex flex-1 flex-col gap-1.5"
                @submit.prevent="submitSearch"
            >
                <label
                    for="catalog-search-input"
                    class="text-xs font-semibold text-foreground"
                >
                    Cari judul film
                </label>
                <div class="flex gap-2">
                    <input
                        id="catalog-search-input"
                        :value="searchInput"
                        type="search"
                        maxlength="60"
                        placeholder="Minimal 2 huruf, misalnya Senja"
                        class="min-h-11 w-full rounded-lg border border-border/70 bg-background px-3.5 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary"
                        @input="handleSearchInput"
                    />
                    <button
                        type="submit"
                        :disabled="loading"
                        aria-label="Cari film"
                        class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)] disabled:opacity-60"
                    >
                        <Search class="size-4" aria-hidden="true" />
                        <span class="hidden sm:inline">Cari</span>
                    </button>
                </div>
            </form>

            <button
                type="button"
                :aria-expanded="mobileFiltersOpen"
                aria-controls="catalog-filter-controls"
                class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-border/70 bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:bg-card md:hidden"
                @click="mobileFiltersOpen = !mobileFiltersOpen"
            >
                <Filter class="size-4" aria-hidden="true" />
                <span>Filter &amp; Urutkan</span>
            </button>
        </div>

        <div
            id="catalog-filter-controls"
            :class="[
                mobileFiltersOpen ? 'mt-4 grid' : 'mt-4 hidden md:grid',
                'gap-4 border-t border-border/25 pt-4 md:grid-cols-[1fr_auto_auto_auto] md:items-end',
            ]"
        >
            <div class="space-y-1.5">
                <span class="block text-xs font-semibold text-foreground">
                    Status penayangan
                </span>
                <div
                    class="flex flex-wrap gap-2"
                    role="group"
                    aria-label="Status penayangan"
                >
                    <button
                        type="button"
                        :aria-pressed="filters.status === null"
                        :class="
                            filters.status === null
                                ? 'min-h-11 rounded-lg bg-primary px-3.5 text-xs font-bold text-primary-foreground'
                                : 'min-h-11 rounded-lg border border-border/60 bg-background px-3.5 text-xs font-semibold text-foreground hover:bg-card'
                        "
                        @click="selectStatus(null)"
                    >
                        Semua
                    </button>
                    <button
                        type="button"
                        :aria-pressed="filters.status === 'now'"
                        :class="
                            filters.status === 'now'
                                ? 'min-h-11 rounded-lg bg-primary px-3.5 text-xs font-bold text-primary-foreground'
                                : 'min-h-11 rounded-lg border border-border/60 bg-background px-3.5 text-xs font-semibold text-foreground hover:bg-card'
                        "
                        @click="selectStatus('now')"
                    >
                        Sedang Tayang
                    </button>
                    <button
                        type="button"
                        :aria-pressed="filters.status === 'soon'"
                        :class="
                            filters.status === 'soon'
                                ? 'min-h-11 rounded-lg bg-primary px-3.5 text-xs font-bold text-primary-foreground'
                                : 'min-h-11 rounded-lg border border-border/60 bg-background px-3.5 text-xs font-semibold text-foreground hover:bg-card'
                        "
                        @click="selectStatus('soon')"
                    >
                        Akan Tayang
                    </button>
                </div>
            </div>

            <div class="flex flex-col gap-1.5">
                <label
                    for="catalog-genre-select"
                    class="text-xs font-semibold text-foreground"
                >
                    Genre
                </label>
                <select
                    id="catalog-genre-select"
                    :value="filters.genre ?? ''"
                    class="min-h-11 rounded-lg border border-border/70 bg-background px-3 text-sm text-foreground focus:border-primary"
                    @change="selectGenre"
                >
                    <option value="">Semua genre</option>
                    <option
                        v-for="genre in genres"
                        :key="genre.slug"
                        :value="genre.slug"
                    >
                        {{ genre.name }}
                    </option>
                </select>
            </div>

            <div class="flex flex-col gap-1.5">
                <label
                    for="catalog-sort-select"
                    class="text-xs font-semibold text-foreground"
                >
                    Urutkan
                </label>
                <select
                    id="catalog-sort-select"
                    :value="filters.sort"
                    class="min-h-11 rounded-lg border border-border/70 bg-background px-3 text-sm text-foreground focus:border-primary"
                    @change="selectSort"
                >
                    <option value="release_date">Rilis terbaru</option>
                    <option value="title">Judul A-Z</option>
                </select>
            </div>

            <div v-if="hasActiveFilter">
                <button
                    type="button"
                    class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-lg border border-border/70 bg-background px-3.5 text-xs font-semibold text-foreground transition-colors hover:bg-card md:w-auto"
                    @click="handleReset"
                >
                    <RotateCcw class="size-3.5" aria-hidden="true" />
                    <span>Hapus Filter</span>
                </button>
            </div>
        </div>
    </section>
</template>
