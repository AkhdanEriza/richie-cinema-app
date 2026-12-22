<script setup lang="ts">
import { CheckCircle2, Clock, XCircle } from '@lucide/vue';
import { computed } from 'vue';
import type { TicketValidationOutcome } from '@/types/validator';

const props = defineProps<{
    outcome: TicketValidationOutcome;
    label?: string;
}>();

const badgeMeta = computed(() => {
    switch (props.outcome) {
        case 'accepted':
            return {
                text: props.label ?? 'Tiket valid',
                icon: CheckCircle2,
                classes:
                    'border-[var(--success)]/35 bg-[var(--success-bg)] text-[var(--success-text)]',
            };
        case 'rejected_already_used':
            return {
                text: props.label ?? 'Tiket sudah dipakai',
                icon: XCircle,
                classes:
                    'border-[var(--danger)]/35 bg-[var(--danger-bg)] text-[var(--danger-text)]',
            };
        case 'rejected_outside_window':
            return {
                text: props.label ?? 'Belum waktunya atau sudah berakhir',
                icon: Clock,
                classes:
                    'border-[var(--warning-text)]/35 bg-[var(--warning-bg)] text-[var(--warning-text)]',
            };
        default:
            return {
                text: props.label ?? 'Tidak ditemukan atau tidak berlaku',
                icon: XCircle,
                classes:
                    'border-[var(--danger)]/35 bg-[var(--danger-bg)] text-[var(--danger-text)]',
            };
    }
});
</script>

<template>
    <span
        :class="[
            'inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs font-semibold',
            badgeMeta.classes,
        ]"
    >
        <component
            :is="badgeMeta.icon"
            class="size-3.5 shrink-0"
            aria-hidden="true"
        />
        <span>{{ badgeMeta.text }}</span>
    </span>
</template>
