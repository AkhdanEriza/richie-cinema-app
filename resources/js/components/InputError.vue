<script setup lang="ts">
import { AlertCircle } from '@lucide/vue';

defineProps<{
    message?: string;
}>();
</script>

<template>
    <div
        v-show="message"
        role="alert"
        class="flex items-start gap-1.5 text-sm font-medium text-[var(--danger)]"
    >
        <AlertCircle class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
        <span>{{ message }}</span>
    </div>
</template>
