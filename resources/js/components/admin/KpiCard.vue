<script setup lang="ts">
withDefaults(
    defineProps<{
        label: string;
        value: string;
        hint: string;
        emphasis?: 'primary' | 'default';
    }>(),
    {
        emphasis: 'default',
    },
);
</script>

<template>
    <article
        :class="[
            'flex flex-col justify-between gap-2 rounded-2xl border p-4 sm:p-5',
            emphasis === 'primary'
                ? 'border-primary/40 bg-[var(--surface)]'
                : 'border-border/40 bg-background',
        ]"
    >
        <p class="text-xs font-semibold text-muted-foreground">
            {{ label }}
        </p>
        <p
            :class="[
                'font-bold tracking-tight whitespace-nowrap text-foreground tabular-nums',
                emphasis === 'primary'
                    ? 'text-2xl text-primary sm:text-3xl'
                    : 'text-xl sm:text-2xl',
            ]"
        >
            {{ value }}
        </p>
        <p class="text-xs leading-relaxed text-muted-foreground">
            {{ hint }}
        </p>
    </article>
</template>
