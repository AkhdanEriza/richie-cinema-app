<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { useClipboard } from '@vueuse/core';
import { Check, Copy, ScanLine } from '@lucide/vue';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import AlertError from '@/components/AlertError.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { confirm } from '@/routes/two-factor';
import type { TwoFactorConfigContent } from '@/types';

type Props = {
    requiresConfirmation: boolean;
    twoFactorEnabled: boolean;
};

const props = defineProps<Props>();
const isOpen = defineModel<boolean>('isOpen');

const { copy, copied } = useClipboard();
const { qrCodeSvg, manualSetupKey, clearSetupData, fetchSetupData, errors } =
    useTwoFactorAuth();

const showVerificationStep = ref(false);
const code = ref<string>('');

const pinInputContainerRef = useTemplateRef('pinInputContainerRef');

const qrCodeDataUri = computed<string | null>(() => {
    if (!qrCodeSvg.value) {
        return null;
    }

    return `data:image/svg+xml;charset=utf-8,${encodeURIComponent(qrCodeSvg.value)}`;
});

const modalConfig = computed<TwoFactorConfigContent>(() => {
    if (props.twoFactorEnabled) {
        return {
            title: 'Autentikasi dua faktor aktif',
            description:
                'Autentikasi dua faktor sekarang aktif. Pindai kode QR atau salin kunci penyiapan di aplikasi autentikator kamu.',
            buttonText: 'Tutup',
        };
    }

    if (showVerificationStep.value) {
        return {
            title: 'Verifikasi kode autentikator',
            description:
                'Masukkan kode 6 digit dari aplikasi autentikator kamu.',
            buttonText: 'Lanjutkan',
        };
    }

    return {
        title: 'Aktifkan autentikasi dua faktor',
        description:
            'Pindai kode QR di bawah memakai aplikasi autentikator atau masukkan kunci penyiapan secara manual.',
        buttonText: 'Lanjutkan',
    };
});

const handleModalNextStep = () => {
    if (props.requiresConfirmation) {
        showVerificationStep.value = true;

        nextTick(() => {
            pinInputContainerRef.value?.querySelector('input')?.focus();
        });

        return;
    }

    clearSetupData();
    isOpen.value = false;
};

const resetModalState = () => {
    if (props.twoFactorEnabled) {
        clearSetupData();
    }

    showVerificationStep.value = false;
    code.value = '';
};

watch(
    () => isOpen.value,
    async (open) => {
        if (!open) {
            resetModalState();

            return;
        }

        if (!qrCodeSvg.value) {
            await fetchSetupData();
        }
    },
);
</script>

<template>
    <Dialog :open="isOpen" @update:open="isOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader class="flex items-center justify-center">
                <div
                    class="mb-2 flex size-12 items-center justify-center rounded-xl bg-[var(--primary-soft-bg)] text-primary"
                    aria-hidden="true"
                >
                    <ScanLine class="size-6" />
                </div>
                <DialogTitle>{{ modalConfig.title }}</DialogTitle>
                <DialogDescription class="text-center">
                    {{ modalConfig.description }}
                </DialogDescription>
            </DialogHeader>

            <div
                class="relative flex w-auto flex-col items-center justify-center space-y-5"
            >
                <template v-if="!showVerificationStep">
                    <AlertError v-if="errors?.length" :errors="errors" />
                    <template v-else>
                        <div
                            class="relative mx-auto flex max-w-md items-center overflow-hidden"
                        >
                            <div
                                class="relative mx-auto aspect-square w-60 overflow-hidden rounded-lg border border-border bg-white"
                            >
                                <div
                                    v-if="!qrCodeDataUri"
                                    class="absolute inset-0 z-10 flex aspect-square h-auto w-full animate-pulse items-center justify-center bg-background"
                                >
                                    <Spinner class="size-6" />
                                </div>
                                <div v-else class="relative z-10 p-4">
                                    <img
                                        :src="qrCodeDataUri"
                                        alt="Kode QR autentikasi dua faktor"
                                        width="216"
                                        height="216"
                                        class="aspect-square size-full object-contain"
                                    />
                                </div>
                            </div>
                        </div>

                        <Button
                            type="button"
                            class="min-h-11 w-full bg-primary text-primary-foreground hover:bg-[var(--primary-hover)]"
                            @click="handleModalNextStep"
                        >
                            {{ modalConfig.buttonText }}
                        </Button>

                        <div
                            class="relative flex w-full items-center justify-center"
                        >
                            <div
                                class="absolute inset-0 top-1/2 h-px w-full bg-border/40"
                            />
                            <span
                                class="relative bg-card px-2 py-1 text-xs text-muted-foreground"
                            >
                                atau masukkan kunci secara manual
                            </span>
                        </div>

                        <div
                            class="flex w-full items-stretch overflow-hidden rounded-xl border border-border"
                        >
                            <div
                                v-if="!manualSetupKey"
                                class="flex h-11 w-full items-center justify-center bg-muted p-3"
                            >
                                <Spinner />
                            </div>
                            <template v-else>
                                <Label for="manual-setup-key" class="sr-only">
                                    Kunci penyiapan manual
                                </Label>
                                <input
                                    id="manual-setup-key"
                                    type="text"
                                    readonly
                                    :value="manualSetupKey"
                                    class="h-11 w-full bg-background px-3 font-mono text-sm text-foreground tabular-nums"
                                />
                                <button
                                    type="button"
                                    @click="copy(manualSetupKey || '')"
                                    :aria-label="
                                        copied
                                            ? 'Kunci penyiapan disalin'
                                            : 'Salin kunci penyiapan'
                                    "
                                    class="flex min-h-11 min-w-11 shrink-0 items-center justify-center border-l border-border px-3 hover:bg-muted"
                                >
                                    <Check
                                        v-if="copied"
                                        class="size-4 text-[var(--success)]"
                                        aria-hidden="true"
                                    />
                                    <Copy
                                        v-else
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                </button>
                            </template>
                        </div>
                    </template>
                </template>

                <template v-else>
                    <Form
                        v-bind="confirm.form()"
                        error-bag="confirmTwoFactorAuthentication"
                        reset-on-error
                        @finish="code = ''"
                        @success="isOpen = false"
                        v-slot="{ errors, processing }"
                    >
                        <input type="hidden" name="code" :value="code" />
                        <div
                            ref="pinInputContainerRef"
                            class="relative w-full space-y-4"
                        >
                            <div
                                class="flex w-full flex-col items-center justify-center space-y-3 py-2"
                            >
                                <Label for="setup-otp" class="sr-only">
                                    Kode konfirmasi 6 digit
                                </Label>
                                <InputOTP
                                    id="setup-otp"
                                    v-model="code"
                                    :maxlength="6"
                                    :disabled="processing"
                                    autofocus
                                >
                                    <InputOTPGroup>
                                        <InputOTPSlot
                                            v-for="index in 6"
                                            :key="index"
                                            :index="index - 1"
                                            class="size-11 text-base font-medium tabular-nums"
                                        />
                                    </InputOTPGroup>
                                </InputOTP>
                                <InputError :message="errors?.code" />
                            </div>

                            <div class="flex w-full items-center gap-3">
                                <Button
                                    type="button"
                                    variant="outline"
                                    class="min-h-11 flex-1"
                                    @click="showVerificationStep = false"
                                    :disabled="processing"
                                >
                                    Kembali
                                </Button>
                                <Button
                                    type="submit"
                                    class="min-h-11 flex-1 bg-primary text-primary-foreground hover:bg-[var(--primary-hover)]"
                                    :disabled="processing || code.length < 6"
                                >
                                    Konfirmasi
                                </Button>
                            </div>
                        </div>
                    </Form>
                </template>
            </div>
        </DialogContent>
    </Dialog>
</template>
