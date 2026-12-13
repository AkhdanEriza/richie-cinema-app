<script setup lang="ts">
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

const {
    open,
    title,
    description,
    confirmLabel,
    cancelLabel = 'Batal',
    danger = false,
    processing = false,
} = defineProps<{
    open: boolean;
    title: string;
    description: string;
    confirmLabel: string;
    cancelLabel?: string;
    danger?: boolean;
    processing?: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    confirm: [];
}>();
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>{{ title }}</DialogTitle>
                <DialogDescription>{{ description }}</DialogDescription>
            </DialogHeader>

            <DialogFooter class="gap-2 sm:gap-2">
                <button
                    type="button"
                    :disabled="processing"
                    class="inline-flex min-h-11 items-center justify-center rounded-lg border border-border/60 bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:bg-[var(--surface)] disabled:opacity-50"
                    @click="emit('update:open', false)"
                >
                    {{ cancelLabel }}
                </button>
                <button
                    type="button"
                    :disabled="processing"
                    :class="
                        danger
                            ? 'inline-flex min-h-11 items-center justify-center rounded-lg bg-[var(--danger)] px-4 text-sm font-semibold text-white transition-opacity hover:opacity-90 disabled:opacity-50'
                            : 'inline-flex min-h-11 items-center justify-center rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)] disabled:opacity-50'
                    "
                    @click="emit('confirm')"
                >
                    {{ processing ? 'Memproses...' : confirmLabel }}
                </button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
