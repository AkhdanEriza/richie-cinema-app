<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ShieldAlert, ShieldCheck } from '@lucide/vue';
import { onUnmounted, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import TwoFactorRecoveryCodes from '@/components/TwoFactorRecoveryCodes.vue';
import TwoFactorSetupModal from '@/components/TwoFactorSetupModal.vue';
import { Button } from '@/components/ui/button';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { disable, enable } from '@/routes/two-factor';

export type Props = {
    canManageTwoFactor?: boolean;
    requiresConfirmation?: boolean;
    twoFactorEnabled?: boolean;
};

withDefaults(defineProps<Props>(), {
    canManageTwoFactor: false,
    requiresConfirmation: false,
    twoFactorEnabled: false,
});

const { hasSetupData, clearTwoFactorAuthData } = useTwoFactorAuth();
const showSetupModal = ref<boolean>(false);

onUnmounted(() => clearTwoFactorAuthData());
</script>

<template>
    <div v-if="canManageTwoFactor" class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <Heading
                variant="small"
                title="Autentikasi dua faktor"
                description="Tambahkan lapisan keamanan ekstra saat masuk ke akun kamu"
            />

            <span
                v-if="twoFactorEnabled"
                class="inline-flex items-center gap-1.5 rounded-full bg-[var(--success-bg)] px-3 py-1 text-xs font-semibold text-[var(--success-text)]"
            >
                <ShieldCheck class="size-3.5" aria-hidden="true" />
                <span>Aktif</span>
            </span>
            <span
                v-else
                class="inline-flex items-center gap-1.5 rounded-full bg-[var(--neutral-bg)] px-3 py-1 text-xs font-semibold text-[var(--neutral-text)]"
            >
                <ShieldAlert class="size-3.5" aria-hidden="true" />
                <span>Belum aktif</span>
            </span>
        </div>

        <div
            v-if="!twoFactorEnabled"
            class="flex flex-col items-start justify-start space-y-4"
        >
            <p class="text-sm leading-relaxed text-muted-foreground">
                Saat autentikasi dua faktor aktif, kamu akan diminta memasukkan
                kode 6 digit dari aplikasi autentikator di ponsel setiap kali
                masuk.
            </p>

            <div>
                <Button
                    v-if="hasSetupData"
                    type="button"
                    class="min-h-11 bg-primary text-primary-foreground hover:bg-[var(--primary-hover)]"
                    @click="showSetupModal = true"
                >
                    <ShieldCheck aria-hidden="true" />
                    <span>Lanjutkan Penyiapan</span>
                </Button>
                <Form
                    v-else
                    v-bind="enable.form()"
                    @success="showSetupModal = true"
                    #default="{ processing }"
                >
                    <Button
                        type="submit"
                        class="min-h-11 bg-primary text-primary-foreground hover:bg-[var(--primary-hover)]"
                        :disabled="processing"
                    >
                        Aktifkan 2FA
                    </Button>
                </Form>
            </div>
        </div>

        <div v-else class="flex flex-col items-start justify-start space-y-4">
            <p class="text-sm leading-relaxed text-muted-foreground">
                Autentikasi dua faktor aktif di akun kamu. Simpan kode pemulihan
                di tempat aman untuk berjaga-jaga bila perangkat autentikator
                hilang.
            </p>

            <Form v-bind="disable.form()" #default="{ processing }">
                <Button
                    variant="destructive"
                    type="submit"
                    class="min-h-11"
                    :disabled="processing"
                >
                    Nonaktifkan 2FA
                </Button>
            </Form>

            <TwoFactorRecoveryCodes />
        </div>

        <TwoFactorSetupModal
            v-model:isOpen="showSetupModal"
            :requiresConfirmation="requiresConfirmation"
            :twoFactorEnabled="twoFactorEnabled"
        />
    </div>
</template>
