<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import type { Props as ManageTwoFactorProps } from '@/components/ManageTwoFactor.vue';
import ManageTwoFactor from '@/components/ManageTwoFactor.vue';
import { show } from '@/routes/settings/two-factor';

defineProps<ManageTwoFactorProps>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Two-factor authentication',
                href: show(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Two-factor authentication" />

    <h1 class="sr-only">Two-factor authentication</h1>

    <ManageTwoFactor
        :canManageTwoFactor="canManageTwoFactor"
        :requiresConfirmation="requiresConfirmation"
        :twoFactorEnabled="twoFactorEnabled"
    />
</template>
