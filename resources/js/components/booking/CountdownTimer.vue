<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { AlertTriangle, Clock, Hourglass } from '@lucide/vue';
import { computed } from 'vue';
import { useCountdown } from '@/composables/useCountdown';

const props = withDefaults(
    defineProps<{
        expiresAt: string;
        serverNow: string;
        label?: string;
        autoReload?: boolean;
    }>(),
    {
        label: 'Selesaikan pembayaran dalam',
        autoReload: true,
    },
);

const emit = defineEmits<{
    expired: [];
}>();

const { formatted, isExpired, isWarning, isCritical, announcement } =
    useCountdown(
        () => props.expiresAt,
        () => props.serverNow,
        {
            onExpire: () => {
                emit('expired');

                if (props.autoReload) {
                    router.reload();
                }
            },
        },
    );

const visualState = computed(() => {
    if (isExpired.value) {
        return {
            container:
                'border-border/50 bg-[var(--neutral-bg)] text-[var(--neutral-text)]',
            icon: Hourglass,
            badge: 'Waktu habis',
        };
    }

    if (isCritical.value) {
        return {
            container:
                'border-[var(--danger)] bg-[var(--danger-bg)] text-[var(--danger-text)]',
            icon: AlertTriangle,
            badge: 'Segera berakhir',
        };
    }

    if (isWarning.value) {
        return {
            container:
                'border-[var(--warning-text)]/50 bg-[var(--warning-bg)] text-[var(--warning-text)]',
            icon: AlertTriangle,
            badge: 'Hampir habis',
        };
    }

    return {
        container:
            'border-[var(--warning-text)]/35 bg-[var(--warning-bg)] text-[var(--warning-text)]',
        icon: Clock,
        badge: null,
    };
});
</script>

<template>
    <div
        role="timer"
        aria-live="off"
        :class="[
            'flex items-center justify-between gap-3 rounded-xl border px-3.5 py-3',
            visualState.container,
        ]"
    >
        <div class="flex min-w-0 items-center gap-2.5">
            <component
                :is="visualState.icon"
                class="size-4 shrink-0"
                aria-hidden="true"
            />
            <div class="min-w-0">
                <p class="text-xs font-medium">{{ label }}</p>
                <p v-if="visualState.badge" class="text-xs font-semibold">
                    {{ visualState.badge }}
                </p>
            </div>
        </div>
        <span class="shrink-0 text-xl font-bold tracking-wide tabular-nums">
            {{ formatted }}
        </span>
        <span class="sr-only" aria-live="polite">{{ announcement }}</span>
    </div>
</template>
