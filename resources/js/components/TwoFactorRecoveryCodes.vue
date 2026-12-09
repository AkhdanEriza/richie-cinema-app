<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Eye, EyeOff, LockKeyhole, RefreshCw } from '@lucide/vue';
import { nextTick, ref, useTemplateRef } from 'vue';
import AlertError from '@/components/AlertError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { confirm as confirmPassword } from '@/routes/password';
import { regenerateRecoveryCodes } from '@/routes/two-factor';

const { recoveryCodesList, fetchRecoveryCodes, errors } = useTwoFactorAuth();
const isRecoveryCodesVisible = ref<boolean>(false);
const recoveryCodeSectionRef = useTemplateRef('recoveryCodeSectionRef');

const toggleRecoveryCodesVisibility = async (): Promise<void> => {
    if (!isRecoveryCodesVisible.value && !recoveryCodesList.value.length) {
        await fetchRecoveryCodes();
    }

    isRecoveryCodesVisible.value = !isRecoveryCodesVisible.value;

    if (isRecoveryCodesVisible.value) {
        await nextTick();
        recoveryCodeSectionRef.value?.scrollIntoView({ behavior: 'smooth' });
    }
};
</script>

<template>
    <Card class="w-full">
        <CardHeader>
            <CardTitle class="flex items-center gap-2.5">
                <LockKeyhole class="size-4 shrink-0" aria-hidden="true" />
                <span>Kode pemulihan 2FA</span>
            </CardTitle>
            <CardDescription>
                Kode pemulihan dipakai untuk masuk bila perangkat autentikator
                kamu hilang. Simpan di pengelola password atau tempat aman.
            </CardDescription>
        </CardHeader>
        <CardContent>
            <div
                class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <Button
                    type="button"
                    class="min-h-11 w-fit bg-primary text-primary-foreground hover:bg-[var(--primary-hover)]"
                    :aria-expanded="isRecoveryCodesVisible"
                    @click="toggleRecoveryCodesVisibility"
                >
                    <component
                        :is="isRecoveryCodesVisible ? EyeOff : Eye"
                        class="size-4"
                        aria-hidden="true"
                    />
                    <span>{{
                        isRecoveryCodesVisible
                            ? 'Sembunyikan Kode Pemulihan'
                            : 'Lihat Kode Pemulihan'
                    }}</span>
                </Button>

                <Form
                    v-if="isRecoveryCodesVisible && recoveryCodesList.length"
                    v-bind="regenerateRecoveryCodes.form()"
                    method="post"
                    :options="{ preserveScroll: true }"
                    @success="fetchRecoveryCodes"
                    #default="{ processing }"
                >
                    <Button
                        variant="secondary"
                        type="submit"
                        class="min-h-11"
                        :disabled="processing"
                    >
                        <RefreshCw aria-hidden="true" />
                        <span>Buat Ulang Kode</span>
                    </Button>
                </Form>
            </div>

            <div v-if="isRecoveryCodesVisible" class="mt-4 space-y-3">
                <div v-if="errors?.length" class="space-y-2">
                    <AlertError :errors="errors" />
                    <TextLink :href="confirmPassword()" class="text-sm">
                        Konfirmasi password sekarang
                    </TextLink>
                </div>

                <div v-else class="space-y-3">
                    <div
                        ref="recoveryCodeSectionRef"
                        class="grid gap-1 rounded-lg bg-muted p-4 font-mono text-sm tabular-nums sm:grid-cols-2"
                    >
                        <div
                            v-if="!recoveryCodesList.length"
                            class="col-span-full space-y-2"
                        >
                            <div
                                v-for="n in 8"
                                :key="n"
                                class="h-4 animate-pulse rounded bg-muted-foreground/20"
                            ></div>
                        </div>
                        <div
                            v-else
                            v-for="(code, index) in recoveryCodesList"
                            :key="index"
                        >
                            {{ code }}
                        </div>
                    </div>
                    <p class="text-xs leading-relaxed text-muted-foreground">
                        Setiap kode pemulihan hanya dapat dipakai satu kali.
                        Jika perlu kode baru, tekan
                        <span class="font-semibold text-foreground"
                            >Buat Ulang Kode</span
                        >.
                    </p>
                </div>
            </div>
        </CardContent>
    </Card>
</template>
