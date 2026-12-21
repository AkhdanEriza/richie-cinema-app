<script setup lang="ts">
import { Building2, Check, QrCode, Wallet } from '@lucide/vue';
import { computed } from 'vue';
import type { PaymentMethod } from '@/types/booking';

const props = withDefaults(
    defineProps<{
        modelValue: PaymentMethod;
        methods?: PaymentMethod[];
        disabled?: boolean;
        error?: string | null;
    }>(),
    {
        methods: () => ['qris', 'ewallet', 'virtual_account'],
        disabled: false,
        error: null,
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: PaymentMethod];
}>();

const METHOD_META: Record<
    PaymentMethod,
    { label: string; description: string; icon: typeof QrCode }
> = {
    qris: {
        label: 'QRIS',
        description: 'Pindai kode QR dari aplikasi bank atau dompet digital.',
        icon: QrCode,
    },
    ewallet: {
        label: 'E-Wallet',
        description: 'Bayar cepat lewat dompet digital simulasi.',
        icon: Wallet,
    },
    virtual_account: {
        label: 'Virtual Account',
        description: 'Transfer ke nomor rekening virtual simulasi.',
        icon: Building2,
    },
};

const options = computed(() =>
    props.methods.map((value) => ({
        value,
        ...METHOD_META[value],
    })),
);

function selectMethod(method: PaymentMethod): void {
    if (props.disabled) {
        return;
    }

    emit('update:modelValue', method);
}
</script>

<template>
    <fieldset
        class="space-y-2.5"
        :disabled="disabled"
        :aria-describedby="error ? 'payment-method-error' : undefined"
    >
        <legend class="text-sm font-bold text-foreground">
            Pilih metode pembayaran
        </legend>

        <div class="space-y-2">
            <label
                v-for="option in options"
                :key="option.value"
                :class="[
                    'flex min-h-14 items-center gap-3 rounded-xl border px-3.5 py-2.5 transition-colors has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-[var(--focus)]',
                    disabled
                        ? 'cursor-not-allowed opacity-60'
                        : 'cursor-pointer',
                    modelValue === option.value
                        ? 'border-primary bg-[var(--primary-soft-bg)]/55 text-foreground'
                        : 'border-border/50 bg-background text-foreground hover:bg-muted/50',
                ]"
            >
                <input
                    type="radio"
                    name="payment_method"
                    class="sr-only"
                    :value="option.value"
                    :checked="modelValue === option.value"
                    :disabled="disabled"
                    @change="selectMethod(option.value)"
                />

                <span
                    :class="[
                        'flex size-9 shrink-0 items-center justify-center rounded-lg border',
                        modelValue === option.value
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'border-border/40 bg-[var(--surface)] text-foreground',
                    ]"
                    aria-hidden="true"
                >
                    <component :is="option.icon" class="size-4" />
                </span>

                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-semibold">
                        {{ option.label }}
                    </span>
                    <span class="block text-xs text-muted-foreground">
                        {{ option.description }}
                    </span>
                </span>

                <span
                    :class="[
                        'flex size-5 shrink-0 items-center justify-center rounded-full border',
                        modelValue === option.value
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'border-border/70 bg-background',
                    ]"
                    aria-hidden="true"
                >
                    <Check
                        v-if="modelValue === option.value"
                        class="size-3.5"
                    />
                </span>
            </label>
        </div>

        <p
            v-if="error"
            id="payment-method-error"
            role="alert"
            class="text-xs font-medium text-[var(--danger-text)]"
        >
            {{ error }}
        </p>
    </fieldset>
</template>
