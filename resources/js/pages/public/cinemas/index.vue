<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Building2, MapPin, Phone } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import { formatStudioType } from '@/composables/useFormatters';
import { show as cinemaShow } from '@/routes/cinemas';
import { index as filmsIndex } from '@/routes/films';
import type { CinemaItem } from '@/types/catalog';

defineProps<{
    cinemas: CinemaItem[];
}>();
</script>

<template>
    <Head title="Daftar Bioskop">
        <meta
            head-key="description"
            name="description"
            content="Daftar lokasi bioskop, rincian studio, dan jumlah kursi di Richie Cinema Cikarang."
        />
    </Head>

    <div class="mx-auto w-full max-w-[1200px] space-y-6 px-4 py-8 sm:px-6">
        <div>
            <h1
                class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
            >
                Daftar Bioskop
            </h1>
            <p class="mt-1 text-sm text-muted-foreground">
                Pilih lokasi bioskop di Cikarang untuk melihat film dan jam
                tayang yang tersedia.
            </p>
        </div>

        <div
            v-if="cinemas.length > 0"
            class="grid gap-5 md:grid-cols-2 lg:grid-cols-3"
        >
            <article
                v-for="cinema in cinemas"
                :key="cinema.slug"
                class="flex min-w-0 flex-col justify-between rounded-2xl border border-border/40 bg-card p-6"
            >
                <div class="space-y-3">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="text-lg font-bold text-foreground">
                                {{ cinema.name }}
                            </h2>
                            <p
                                class="mt-0.5 flex items-center gap-1.5 text-xs font-medium text-muted-foreground"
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

                    <p class="text-sm leading-relaxed text-muted-foreground">
                        {{ cinema.address }}
                    </p>

                    <p
                        v-if="cinema.phone"
                        class="flex items-center gap-1.5 text-xs font-medium text-foreground tabular-nums"
                    >
                        <Phone
                            class="size-3.5 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <span>{{ cinema.phone }}</span>
                    </p>

                    <div class="space-y-1.5 border-t border-border/25 pt-3">
                        <p class="text-xs font-semibold text-foreground">
                            Studio tersedia
                        </p>
                        <ul class="space-y-1">
                            <li
                                v-for="studio in cinema.studios"
                                :key="studio.name"
                                class="flex items-center justify-between text-xs text-muted-foreground tabular-nums"
                            >
                                <span>
                                    {{ studio.name }} ({{
                                        formatStudioType(studio.type)
                                    }})
                                </span>
                                <span class="font-semibold text-foreground">
                                    {{ studio.seat_count }} kursi
                                </span>
                            </li>
                        </ul>
                    </div>
                </div>

                <div class="mt-6">
                    <Link
                        :href="cinemaShow(cinema.slug)"
                        class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
                    >
                        Lihat Jadwal Tayang
                    </Link>
                </div>
            </article>
        </div>

        <EmptyState
            v-else
            title="Belum ada bioskop aktif"
            description="Saat ini belum ada data bioskop yang tersedia untuk ditampilkan."
            action-label="Lihat Daftar Film"
            :action-href="filmsIndex()"
        />
    </div>
</template>
