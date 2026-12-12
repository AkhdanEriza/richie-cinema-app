<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Building2, MapPin, Search } from '@lucide/vue';
import { ref } from 'vue';
import FilmGrid from '@/components/catalog/FilmGrid.vue';
import EmptyState from '@/components/EmptyState.vue';
import { formatStudioType } from '@/composables/useFormatters';
import { index as cinemasIndex, show as cinemaShow } from '@/routes/cinemas';
import { index as filmsIndex } from '@/routes/films';
import type { CinemaItem, FilmCardItem } from '@/types/catalog';

defineProps<{
    now_showing: FilmCardItem[];
    coming_soon: FilmCardItem[];
    cinemas: CinemaItem[];
}>();

const searchQuery = ref('');

function submitHomeSearch(): void {
    const trimmed = searchQuery.value.trim();
    router.get(
        filmsIndex(trimmed.length >= 2 ? { query: { q: trimmed } } : undefined),
    );
}
</script>

<template>
    <Head title="Beranda">
        <meta
            head-key="description"
            name="description"
            content="Cek jadwal film, bandingkan pilihan bioskop di Cikarang, dan pesan kursi bioskop di Richie Cinema."
        />
    </Head>

    <div>
        <section
            aria-labelledby="home-hero-heading"
            class="border-b border-border/25 bg-[var(--surface)]"
        >
            <div
                class="mx-auto w-full max-w-[1200px] px-4 py-8 sm:px-6 sm:py-10"
            >
                <div
                    class="grid gap-6 lg:grid-cols-[1.2fr_0.8fr] lg:items-center"
                >
                    <div class="min-w-0 space-y-3">
                        <h1
                            id="home-hero-heading"
                            class="text-2xl font-bold tracking-tight text-foreground sm:text-4xl"
                        >
                            Mau nonton apa hari ini?
                        </h1>
                        <p
                            class="max-w-xl text-sm leading-relaxed text-muted-foreground sm:text-base"
                        >
                            Cek jadwal, pilih kursi, langsung nonton. Bandingkan
                            jam tayang dari tiga bioskop di Cikarang dalam satu
                            tempat.
                        </p>

                        <form
                            role="search"
                            aria-label="Cari film di beranda"
                            class="flex flex-col gap-2.5 pt-2 sm:flex-row"
                            @submit.prevent="submitHomeSearch"
                        >
                            <div class="flex-1">
                                <label for="home-search-input" class="sr-only">
                                    Cari judul film
                                </label>
                                <input
                                    id="home-search-input"
                                    v-model="searchQuery"
                                    type="search"
                                    maxlength="60"
                                    placeholder="Cari judul film, misalnya Senja..."
                                    class="min-h-11 w-full rounded-xl border border-border/70 bg-background px-4 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary"
                                />
                            </div>
                            <button
                                type="submit"
                                class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-primary px-5 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
                            >
                                <Search
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>Cari Film</span>
                            </button>
                        </form>
                    </div>

                    <div
                        class="min-w-0 rounded-2xl border border-border/40 bg-background p-4 sm:p-5"
                    >
                        <p class="text-xs font-semibold text-muted-foreground">
                            Pilih cepat bioskop di Cikarang
                        </p>
                        <div
                            v-if="cinemas.length > 0"
                            class="mt-3 flex flex-col gap-2"
                        >
                            <Link
                                v-for="cinema in cinemas"
                                :key="cinema.slug"
                                :href="cinemaShow(cinema.slug)"
                                class="flex min-h-11 items-center justify-between gap-3 rounded-xl border border-border/40 px-3.5 py-2 text-sm font-semibold text-foreground transition-colors hover:border-primary hover:bg-[var(--surface)]"
                            >
                                <span class="truncate">{{ cinema.name }}</span>
                                <span
                                    class="shrink-0 text-xs font-medium text-muted-foreground"
                                >
                                    {{ cinema.city }}
                                </span>
                            </Link>
                        </div>
                        <p v-else class="mt-2 text-sm text-muted-foreground">
                            Belum ada bioskop aktif yang tersedia saat ini.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <section
            aria-labelledby="now-showing-heading"
            class="mx-auto w-full max-w-[1200px] px-4 py-8 sm:px-6 sm:py-10"
        >
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2
                        id="now-showing-heading"
                        class="text-xl font-bold tracking-tight text-foreground sm:text-2xl"
                    >
                        Sedang Tayang
                    </h2>
                    <p class="mt-0.5 text-sm text-muted-foreground">
                        Film dengan jadwal tayang aktif hari ini dan beberapa
                        hari ke depan.
                    </p>
                </div>

                <Link
                    :href="filmsIndex({ query: { status: 'now' } })"
                    class="inline-flex min-h-11 items-center rounded-lg border border-border/60 bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:border-primary hover:bg-[var(--surface)]"
                >
                    Lihat Semua Film
                </Link>
            </div>

            <FilmGrid
                v-if="now_showing.length > 0"
                :films="now_showing"
                :eager-count="4"
            />
            <EmptyState
                v-else
                title="Belum ada film yang sedang tayang"
                description="Jadwal penayangan belum tersedia saat ini. Kamu bisa cek daftar seluruh film atau lihat pilihan bioskop."
                action-label="Lihat Daftar Film"
                :action-href="filmsIndex()"
            />
        </section>

        <section
            aria-labelledby="coming-soon-heading"
            class="border-y border-border/25 bg-[var(--surface)]"
        >
            <div
                class="mx-auto w-full max-w-[1200px] px-4 py-8 sm:px-6 sm:py-10"
            >
                <div
                    class="mb-5 flex flex-wrap items-center justify-between gap-3"
                >
                    <div>
                        <h2
                            id="coming-soon-heading"
                            class="text-xl font-bold tracking-tight text-foreground sm:text-2xl"
                        >
                            Akan Tayang
                        </h2>
                        <p class="mt-0.5 text-sm text-muted-foreground">
                            Film yang dijadwalkan rilis segera dan belum membuka
                            jam tayang.
                        </p>
                    </div>

                    <Link
                        :href="filmsIndex({ query: { status: 'soon' } })"
                        class="inline-flex min-h-11 items-center rounded-lg border border-border/60 bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:border-primary hover:bg-card"
                    >
                        Lihat Semua
                    </Link>
                </div>

                <FilmGrid
                    v-if="coming_soon.length > 0"
                    :films="coming_soon"
                    :show-release-date="true"
                />
                <EmptyState
                    v-else
                    title="Belum ada film yang akan tayang"
                    description="Semua film terbaru sudah masuk jadwal tayang atau belum ditambahkan."
                    action-label="Jelajahi Semua Film"
                    :action-href="filmsIndex()"
                />
            </div>
        </section>

        <section
            aria-labelledby="home-cinemas-heading"
            class="mx-auto w-full max-w-[1200px] px-4 py-8 sm:px-6 sm:py-10"
        >
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2
                        id="home-cinemas-heading"
                        class="text-xl font-bold tracking-tight text-foreground sm:text-2xl"
                    >
                        Bioskop di Cikarang
                    </h2>
                    <p class="mt-0.5 text-sm text-muted-foreground">
                        Pilih lokasi bioskop untuk melihat semua film dan studio
                        yang tersedia.
                    </p>
                </div>

                <Link
                    :href="cinemasIndex()"
                    class="inline-flex min-h-11 items-center rounded-lg border border-border/60 bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:border-primary hover:bg-[var(--surface)]"
                >
                    Semua Bioskop
                </Link>
            </div>

            <div
                v-if="cinemas.length > 0"
                class="grid gap-4 md:grid-cols-2 lg:grid-cols-3"
            >
                <article
                    v-for="cinema in cinemas"
                    :key="cinema.slug"
                    class="flex min-w-0 flex-col justify-between rounded-2xl border border-border/40 bg-card p-5"
                >
                    <div class="space-y-2.5">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <h3 class="text-base font-bold text-foreground">
                                    {{ cinema.name }}
                                </h3>
                                <p
                                    class="mt-0.5 flex items-center gap-1 text-xs font-medium text-muted-foreground"
                                >
                                    <MapPin
                                        class="size-3.5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span>{{ cinema.city }}</span>
                                </p>
                            </div>
                            <Building2
                                class="size-5 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                        </div>

                        <p
                            class="text-xs leading-relaxed text-muted-foreground"
                        >
                            {{ cinema.address }}
                        </p>

                        <div class="flex flex-wrap gap-1.5 pt-1">
                            <span
                                v-for="studio in cinema.studios"
                                :key="studio.name"
                                class="rounded-md bg-[var(--surface)] px-2 py-0.5 text-[11px] font-medium text-foreground tabular-nums"
                            >
                                {{ studio.name }} ({{
                                    formatStudioType(studio.type)
                                }}, {{ studio.seat_count }} kursi)
                            </span>
                        </div>
                    </div>

                    <div class="mt-5">
                        <Link
                            :href="cinemaShow(cinema.slug)"
                            class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
                        >
                            Lihat Jadwal
                        </Link>
                    </div>
                </article>
            </div>

            <EmptyState
                v-else
                title="Belum ada bioskop aktif"
                description="Daftar bioskop belum tersedia saat ini."
            />
        </section>
    </div>
</template>
