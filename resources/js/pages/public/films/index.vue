<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import FilmGrid from '@/components/catalog/FilmGrid.vue';
import FilterBar from '@/components/catalog/FilterBar.vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SkeletonBlock from '@/components/SkeletonBlock.vue';
import { index as filmsIndex } from '@/routes/films';
import type {
    FilmCardItem,
    FilmIndexFilters,
    GenreItem,
    Paginated,
} from '@/types/catalog';

const props = defineProps<{
    films: Paginated<FilmCardItem>;
    genres: GenreItem[];
    filters: FilmIndexFilters;
}>();

const loading = ref(false);
const hasError = ref(false);
const lastParams = ref<Record<string, string | number>>({});

function visitWithParams(params: Record<string, string | number>): void {
    lastParams.value = params;
    hasError.value = false;

    router.get(filmsIndex({ query: params }), undefined, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onStart: () => {
            loading.value = true;
        },
        onFinish: () => {
            loading.value = false;
        },
        onError: () => {
            hasError.value = true;
        },
        onHttpException: () => {
            hasError.value = true;

            return false;
        },
        onNetworkError: () => {
            hasError.value = true;

            return false;
        },
    });
}

function buildFilterQuery(
    nextFilters: FilmIndexFilters,
    page = 1,
): Record<string, string | number> {
    const query: Record<string, string | number> = {};

    if (nextFilters.q) {
        query.q = nextFilters.q;
    }
    if (nextFilters.genre) {
        query.genre = nextFilters.genre;
    }
    if (nextFilters.status) {
        query.status = nextFilters.status;
    }
    if (nextFilters.sort !== 'release_date') {
        query.sort = nextFilters.sort;
    }
    if (page > 1) {
        query.page = page;
    }

    return query;
}

function handleApplyFilters(nextFilters: FilmIndexFilters): void {
    visitWithParams(buildFilterQuery(nextFilters, 1));
}

function handlePageChange(page: number): void {
    visitWithParams(buildFilterQuery(props.filters, page));
}

function resetFilters(): void {
    visitWithParams({});
}
</script>

<template>
    <Head title="Daftar Film">
        <meta
            head-key="description"
            name="description"
            content="Cari dan saring film yang sedang tayang maupun akan tayang di bioskop Cikarang."
        />
    </Head>

    <div class="mx-auto w-full max-w-[1200px] space-y-6 px-4 py-8 sm:px-6">
        <div class="flex flex-wrap items-end justify-between gap-2">
            <div>
                <h1
                    class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                >
                    Daftar Film
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Temukan film yang sedang tayang atau segera rilis di Richie
                    Cinema.
                </p>
            </div>

            <p class="text-sm font-semibold text-muted-foreground tabular-nums">
                {{ films.meta.total }} film ditemukan
            </p>
        </div>

        <FilterBar
            :filters="filters"
            :genres="genres"
            :loading="loading"
            @apply="handleApplyFilters"
            @reset="resetFilters"
        />

        <SkeletonBlock v-if="loading" variant="film-grid" :count="8" />

        <ErrorState
            v-else-if="hasError"
            title="Gagal memuat daftar film"
            description="Permintaan pencarian belum berhasil diproses. Coba muat ulang sekarang."
            @retry="visitWithParams(lastParams)"
        />

        <template v-else-if="films.data.length > 0">
            <FilmGrid :films="films.data" :eager-count="4" />
            <PaginationBar :meta="films.meta" @change="handlePageChange" />
        </template>

        <EmptyState
            v-else
            title="Tidak ada film yang cocok"
            description="Belum ada film yang sesuai dengan kata kunci atau filter yang kamu pilih."
            action-label="Hapus Semua Filter"
            @action="resetFilters"
        />
    </div>
</template>
