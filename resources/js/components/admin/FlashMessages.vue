<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { AlertCircle, CheckCircle2, Info } from '@lucide/vue';
import { computed } from 'vue';

const page = usePage();

const successMessage = computed(() => page.props.flash?.success ?? null);
const errorMessage = computed(() => page.props.flash?.error ?? null);
const infoMessage = computed(() => page.props.flash?.info ?? null);
</script>

<template>
    <div class="space-y-3">
        <div
            v-if="successMessage"
            role="status"
            aria-live="polite"
            class="flex items-start gap-2.5 rounded-xl border border-[var(--success)]/30 bg-[var(--success-bg)] px-4 py-3 text-sm font-medium text-[var(--success-text)]"
        >
            <CheckCircle2 class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span>{{ successMessage }}</span>
        </div>

        <div
            v-if="infoMessage"
            role="status"
            aria-live="polite"
            class="flex items-start gap-2.5 rounded-xl border border-[var(--info-text)]/25 bg-[var(--info-bg)] px-4 py-3 text-sm font-medium text-[var(--info-text)]"
        >
            <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span>{{ infoMessage }}</span>
        </div>

        <div
            v-if="errorMessage"
            role="alert"
            aria-live="assertive"
            class="flex items-start gap-2.5 rounded-xl border border-[var(--danger)]/30 bg-[var(--danger-bg)] px-4 py-3 text-sm font-medium text-[var(--danger-text)]"
        >
            <AlertCircle class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span>{{ errorMessage }}</span>
        </div>
    </div>
</template>
