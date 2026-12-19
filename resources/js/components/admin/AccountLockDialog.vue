<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import FormField from '@/components/admin/FormField.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

const { open, mode, accountName, submitUrl } = defineProps<{
    open: boolean;
    mode: 'lock' | 'unlock';
    accountName: string;
    submitUrl: { url: string; method: 'post' };
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const form = useForm({
    reason: '',
});

watch(
    () => open,
    (isOpen) => {
        if (isOpen) {
            form.reset();
            form.clearErrors();
        }
    },
);

function submit(): void {
    form.submit(submitUrl, {
        preserveScroll: true,
        onSuccess: () => {
            emit('update:open', false);
            form.reset();
        },
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>
                    {{ mode === 'lock' ? 'Kunci Akun?' : 'Buka Kunci Akun?' }}
                </DialogTitle>
                <DialogDescription>
                    <template v-if="mode === 'lock'">
                        Akun <strong>{{ accountName }}</strong> akan langsung
                        dikeluarkan dari seluruh sesi aktif. Masukkan alasan
                        penguncian (5 sampai 200 karakter).
                    </template>
                    <template v-else>
                        Akun <strong>{{ accountName }}</strong> dapat masuk
                        kembali setelah kunci dibuka. Masukkan alasan pembukaan
                        kunci (5 sampai 200 karakter).
                    </template>
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-4" @submit.prevent="submit">
                <FormField
                    id="account-lock-reason"
                    label="Alasan"
                    required
                    :error="form.errors.reason"
                    :hint="`${form.reason.length}/200 karakter`"
                >
                    <textarea
                        id="account-lock-reason"
                        v-model="form.reason"
                        rows="3"
                        minlength="5"
                        maxlength="200"
                        required
                        placeholder="Tuliskan alasan perubahan status akun..."
                        :aria-invalid="Boolean(form.errors.reason)"
                        class="w-full rounded-lg border border-border/60 bg-background px-3 py-2.5 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary"
                    />
                </FormField>

                <DialogFooter class="gap-2 sm:gap-2">
                    <button
                        type="button"
                        :disabled="form.processing"
                        class="inline-flex min-h-11 items-center justify-center rounded-lg border border-border/60 bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:bg-[var(--surface)] disabled:opacity-50"
                        @click="emit('update:open', false)"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        :class="
                            mode === 'lock'
                                ? 'inline-flex min-h-11 items-center justify-center rounded-lg bg-[var(--danger)] px-4 text-sm font-semibold text-white transition-opacity hover:opacity-90 disabled:opacity-50'
                                : 'inline-flex min-h-11 items-center justify-center rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)] disabled:opacity-50'
                        "
                    >
                        {{
                            form.processing
                                ? 'Memproses...'
                                : mode === 'lock'
                                  ? 'Kunci Akun'
                                  : 'Buka Kunci Akun'
                        }}
                    </button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
