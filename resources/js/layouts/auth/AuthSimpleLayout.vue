<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Clapperboard } from '@lucide/vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="flex min-h-svh flex-col items-center justify-center bg-[var(--surface)] px-4 py-8 sm:px-6 md:py-12"
    >
        <a
            href="#main-content"
            class="sr-only focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-50 focus:rounded-md focus:bg-primary focus:px-4 focus:py-2.5 focus:text-sm focus:font-medium focus:text-primary-foreground"
        >
            Lewati ke konten
        </a>

        <div class="w-full max-w-md">
            <div
                class="rounded-2xl border border-border/35 bg-card p-6 shadow-sm sm:p-8"
            >
                <div class="mb-6 flex flex-col items-center gap-4 text-center">
                    <Link
                        :href="home()"
                        class="inline-flex min-h-11 items-center gap-2.5 rounded-lg px-2 py-1 text-foreground transition-colors hover:text-primary"
                    >
                        <span
                            class="flex size-10 items-center justify-center rounded-xl bg-[var(--primary-soft-bg)] text-primary"
                            aria-hidden="true"
                        >
                            <Clapperboard class="size-5" />
                        </span>
                        <span class="text-left leading-tight">
                            <span
                                class="block text-base font-bold tracking-tight"
                                >Richie Cinema</span
                            >
                            <span class="block text-xs text-muted-foreground"
                                >Cek jadwal, pilih kursi, langsung nonton.</span
                            >
                        </span>
                    </Link>

                    <div class="space-y-1.5">
                        <h1
                            class="text-2xl font-semibold tracking-tight text-foreground"
                        >
                            {{ title }}
                        </h1>
                        <p
                            v-if="description"
                            class="text-sm leading-relaxed text-muted-foreground"
                        >
                            {{ description }}
                        </p>
                    </div>
                </div>

                <main id="main-content" tabindex="-1" class="outline-none">
                    <slot />
                </main>
            </div>
        </div>
    </div>
</template>
