<script setup lang="ts">
import { CheckCircle2, PauseCircle, Trash2 } from '@lucide/vue';
import { computed } from 'vue';

const { variant, label } = defineProps<{
    variant: 'active' | 'inactive' | 'deleted';
    label: string;
}>();

const styleConfig = computed(() => {
    switch (variant) {
        case 'active':
            return {
                classes:
                    'border-[var(--success)]/30 bg-[var(--success-bg)] text-[var(--success-text)]',
                icon: CheckCircle2,
            };
        case 'deleted':
            return {
                classes:
                    'border-[var(--danger)]/30 bg-[var(--danger-bg)] text-[var(--danger-text)]',
                icon: Trash2,
            };
        default:
            return {
                classes:
                    'border-border/40 bg-[var(--neutral-bg)] text-[var(--neutral-text)]',
                icon: PauseCircle,
            };
    }
});
</script>

<template>
    <span
        :class="[
            'inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs font-semibold',
            styleConfig.classes,
        ]"
    >
        <component
            :is="styleConfig.icon"
            class="size-3.5 shrink-0"
            aria-hidden="true"
        />
        <span>{{ label }}</span>
    </span>
</template>
