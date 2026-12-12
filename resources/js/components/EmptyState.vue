<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Film } from '@lucide/vue';
import type { RouteDefinition } from '@/wayfinder';

defineProps<{
    title: string;
    description: string;
    actionLabel?: string;
    actionHref?: string | RouteDefinition<'get'>;
}>();

const emit = defineEmits<{
    action: [];
}>();
</script>

<template>
    <div
        class="flex flex-col items-center justify-center rounded-2xl border border-dashed border-border/50 bg-[var(--surface)] px-6 py-10 text-center"
    >
        <span
            class="mb-3 flex size-12 items-center justify-center rounded-xl bg-[var(--primary-soft-bg)] text-primary"
            aria-hidden="true"
        >
            <Film class="size-6" />
        </span>

        <h3 class="text-base font-bold text-foreground sm:text-lg">
            {{ title }}
        </h3>
        <p
            class="mt-1.5 max-w-md text-sm leading-relaxed text-muted-foreground"
        >
            {{ description }}
        </p>

        <div v-if="actionLabel" class="mt-5">
            <Link
                v-if="actionHref"
                :href="actionHref"
                class="inline-flex min-h-11 items-center justify-center rounded-lg bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
            >
                {{ actionLabel }}
            </Link>
            <button
                v-else
                type="button"
                class="inline-flex min-h-11 items-center justify-center rounded-lg bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
                @click="emit('action')"
            >
                {{ actionLabel }}
            </button>
        </div>
    </div>
</template>
