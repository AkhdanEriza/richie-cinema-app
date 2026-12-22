<script setup lang="ts">
import { AlertCircle, ScanLine, X } from '@lucide/vue';
import { onMounted, ref } from 'vue';

const props = withDefaults(
    defineProps<{
        modelValue: string;
        processing?: boolean;
        error?: string;
    }>(),
    {
        processing: false,
        error: '',
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: string];
    submit: [];
}>();

const inputRef = ref<HTMLInputElement | null>(null);

function focus(): void {
    inputRef.value?.focus();
}

function handleInput(event: Event): void {
    const target = event.target as HTMLInputElement;
    emit('update:modelValue', target.value);
}

function handleClear(): void {
    emit('update:modelValue', '');
    focus();
}

onMounted(() => {
    focus();
});

defineExpose({ focus });
</script>

<template>
    <form class="space-y-3" novalidate @submit.prevent="emit('submit')">
        <div class="space-y-1.5">
            <label
                for="ticket-validation-input"
                class="block text-sm font-bold text-foreground"
            >
                Kode QR atau kode tiket 10 karakter
            </label>
            <p
                id="ticket-validation-hint"
                class="text-xs text-muted-foreground sm:text-sm"
            >
                Arahkan pemindai barcode atau ketik kode tiket manual (huruf
                kecil, spasi, dan tanda hubung otomatis dirapikan).
            </p>
        </div>

        <div class="flex flex-col gap-3 sm:flex-row sm:items-stretch">
            <div class="relative min-w-0 flex-1">
                <ScanLine
                    class="pointer-events-none absolute top-1/2 left-4 size-5 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <input
                    id="ticket-validation-input"
                    ref="inputRef"
                    :value="props.modelValue"
                    type="text"
                    name="value"
                    maxlength="64"
                    autocomplete="off"
                    autocapitalize="characters"
                    spellcheck="false"
                    enterkeyhint="done"
                    inputmode="text"
                    placeholder="Contoh: RC1... atau AB23C-D45EF"
                    :aria-invalid="props.error ? 'true' : undefined"
                    :aria-describedby="
                        props.error
                            ? 'ticket-validation-hint ticket-validation-error'
                            : 'ticket-validation-hint'
                    "
                    :disabled="props.processing"
                    class="min-h-14 w-full rounded-xl border-2 border-border bg-background pr-12 pl-12 text-base font-semibold tracking-wider text-foreground tabular-nums placeholder:font-normal placeholder:tracking-normal placeholder:text-muted-foreground focus:border-primary disabled:bg-[var(--neutral-bg)] disabled:text-muted-foreground sm:text-lg"
                    @input="handleInput"
                />
                <button
                    v-if="props.modelValue.length > 0 && !props.processing"
                    type="button"
                    aria-label="Hapus kode"
                    class="absolute top-1/2 right-1.5 inline-flex min-h-11 min-w-11 -translate-y-1/2 items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-[var(--surface)] hover:text-foreground"
                    @click="handleClear"
                >
                    <X class="size-5" aria-hidden="true" />
                </button>
            </div>

            <button
                type="submit"
                :disabled="props.processing || props.modelValue.trim() === ''"
                class="inline-flex min-h-14 shrink-0 items-center justify-center rounded-xl bg-primary px-6 text-base font-bold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)] disabled:opacity-60 sm:min-w-44"
            >
                <span v-if="props.processing">Memeriksa...</span>
                <span v-else>Validasi Tiket</span>
            </button>
        </div>

        <p
            v-if="props.error"
            id="ticket-validation-error"
            role="alert"
            class="flex items-start gap-2 rounded-lg border border-[var(--danger)]/35 bg-[var(--danger-bg)] px-3.5 py-2.5 text-sm font-medium text-[var(--danger-text)]"
        >
            <AlertCircle class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span>{{ props.error }}</span>
        </p>
    </form>
</template>
