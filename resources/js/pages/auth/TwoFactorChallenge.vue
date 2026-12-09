<script setup lang="ts">
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import { computed, ref, watchEffect } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/two-factor/login';
import type { TwoFactorConfigContent } from '@/types';

const showRecoveryInput = ref<boolean>(false);
const code = ref<string>('');

const authConfigContent = computed<TwoFactorConfigContent>(() => {
    if (showRecoveryInput.value) {
        return {
            title: 'Kode pemulihan',
            description:
                'Masukkan salah satu kode pemulihan darurat untuk mengakses akun kamu.',
            buttonText: 'Gunakan kode autentikator',
        };
    }

    return {
        title: 'Kode autentikator',
        description:
            'Masukkan kode 6 digit dari aplikasi autentikator di ponsel kamu.',
        buttonText: 'Gunakan kode pemulihan',
    };
});

watchEffect(() => {
    setLayoutProps({
        title: authConfigContent.value.title,
        description: authConfigContent.value.description,
    });
});

const toggleRecoveryMode = (clearErrors: () => void): void => {
    showRecoveryInput.value = !showRecoveryInput.value;
    clearErrors();
    code.value = '';
};
</script>

<template>
    <Head title="Verifikasi Dua Faktor" />

    <div class="space-y-5">
        <template v-if="!showRecoveryInput">
            <Form
                v-bind="store.form()"
                class="space-y-5"
                reset-on-error
                @error="code = ''"
                #default="{ errors, processing, clearErrors }"
            >
                <input type="hidden" name="code" :value="code" />
                <div
                    class="flex flex-col items-center justify-center space-y-3 text-center"
                >
                    <Label for="otp" class="sr-only">Kode 6 digit</Label>
                    <div class="flex w-full items-center justify-center">
                        <InputOTP
                            id="otp"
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
                    </div>
                    <InputError :message="errors.code" />
                </div>

                <Button
                    type="submit"
                    class="min-h-11 w-full bg-primary text-primary-foreground hover:bg-[var(--primary-hover)]"
                    :disabled="processing"
                >
                    <Spinner v-if="processing" />
                    <span>Verifikasi dan Masuk</span>
                </Button>

                <div class="text-center text-sm text-muted-foreground">
                    <span>Atau </span>
                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center px-2 font-medium text-primary underline decoration-primary/40 underline-offset-4 transition-colors hover:text-[var(--primary-hover)] hover:decoration-current"
                        @click="() => toggleRecoveryMode(clearErrors)"
                    >
                        {{ authConfigContent.buttonText }}
                    </button>
                </div>
            </Form>
        </template>

        <template v-else>
            <Form
                v-bind="store.form()"
                class="space-y-5"
                reset-on-error
                #default="{ errors, processing, clearErrors }"
            >
                <div class="grid gap-2">
                    <Label for="recovery_code">Kode pemulihan</Label>
                    <Input
                        id="recovery_code"
                        name="recovery_code"
                        type="text"
                        placeholder="Masukkan kode pemulihan"
                        class="min-h-11 font-mono tabular-nums"
                        v-focus
                        required
                        :aria-invalid="Boolean(errors.recovery_code)"
                    />
                    <InputError :message="errors.recovery_code" />
                </div>

                <Button
                    type="submit"
                    class="min-h-11 w-full bg-primary text-primary-foreground hover:bg-[var(--primary-hover)]"
                    :disabled="processing"
                >
                    <Spinner v-if="processing" />
                    <span>Verifikasi dan Masuk</span>
                </Button>

                <div class="text-center text-sm text-muted-foreground">
                    <span>Atau </span>
                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center px-2 font-medium text-primary underline decoration-primary/40 underline-offset-4 transition-colors hover:text-[var(--primary-hover)] hover:decoration-current"
                        @click="() => toggleRecoveryMode(clearErrors)"
                    >
                        {{ authConfigContent.buttonText }}
                    </button>
                </div>
            </Form>
        </template>
    </div>
</template>
