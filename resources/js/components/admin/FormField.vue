<script setup lang="ts">
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';

const {
    id,
    label,
    error,
    hint,
    required = false,
} = defineProps<{
    id: string;
    label: string;
    error?: string;
    hint?: string;
    required?: boolean;
}>();

const hintId = computed(() => `${id}-hint`);
const errorId = computed(() => `${id}-error`);

const describedBy = computed(() => {
    const ids: string[] = [];

    if (hint) {
        ids.push(hintId.value);
    }

    if (error) {
        ids.push(errorId.value);
    }

    return ids.length > 0 ? ids.join(' ') : undefined;
});
</script>

<template>
    <div class="space-y-1.5">
        <label :for="id" class="block text-sm font-semibold text-foreground">
            <span>{{ label }}</span>
            <span
                v-if="required"
                aria-hidden="true"
                class="ml-0.5 text-[var(--danger)]"
            >
                *
            </span>
            <span v-if="required" class="sr-only"> (wajib)</span>
        </label>

        <slot :described-by="describedBy" :invalid="Boolean(error)" />

        <p
            v-if="hint"
            :id="hintId"
            class="text-xs leading-relaxed text-muted-foreground"
        >
            {{ hint }}
        </p>

        <InputError :id="errorId" :message="error" />
    </div>
</template>
