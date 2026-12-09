<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ShieldAlert, ShieldCheck } from '@lucide/vue';
import { computed } from 'vue';
import type { Props as ManageTwoFactorProps } from '@/components/ManageTwoFactor.vue';
import ManageTwoFactor from '@/components/ManageTwoFactor.vue';
import { show } from '@/routes/settings/two-factor';

type Props = ManageTwoFactorProps & {
    status?: string;
};

const props = defineProps<Props>();

const STATUS_MESSAGES: Record<string, { message: string; isSuccess: boolean }> =
    {
        'two-factor-authentication-enabled': {
            message:
                'Penyiapan autentikasi dua faktor dimulai. Konfirmasi kode dari aplikasi autentikator kamu.',
            isSuccess: true,
        },
        'two-factor-authentication-confirmed': {
            message: 'Autentikasi dua faktor berhasil diaktifkan.',
            isSuccess: true,
        },
        'two-factor-authentication-disabled': {
            message: 'Autentikasi dua faktor telah dinonaktifkan.',
            isSuccess: false,
        },
        'recovery-codes-generated': {
            message: 'Kode pemulihan baru berhasil dibuat.',
            isSuccess: true,
        },
    };

const statusBanner = computed<{ message: string; isSuccess: boolean } | null>(
    () => {
        if (!props.status) {
            return null;
        }

        return (
            STATUS_MESSAGES[props.status] ?? {
                message: props.status,
                isSuccess: false,
            }
        );
    },
);

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Autentikasi dua faktor',
                href: show(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Autentikasi Dua Faktor" />

    <h1 class="sr-only">Autentikasi dua faktor</h1>

    <div
        v-if="statusBanner"
        role="status"
        aria-live="polite"
        class="mb-6 flex items-start gap-2.5 rounded-lg px-4 py-3 text-sm font-medium"
        :class="
            statusBanner.isSuccess
                ? 'bg-[var(--success-bg)] text-[var(--success-text)]'
                : 'bg-[var(--warning-bg)] text-[var(--warning-text)]'
        "
    >
        <ShieldCheck
            v-if="statusBanner.isSuccess"
            class="mt-0.5 size-4 shrink-0"
            aria-hidden="true"
        />
        <ShieldAlert v-else class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
        <span>{{ statusBanner.message }}</span>
    </div>

    <ManageTwoFactor
        :canManageTwoFactor="canManageTwoFactor"
        :requiresConfirmation="requiresConfirmation"
        :twoFactorEnabled="twoFactorEnabled"
    />
</template>
