<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Info } from '@lucide/vue';
import { computed } from 'vue';

const page = usePage();
const demoMode = computed(() =>
    Boolean(page.props.app?.demo_mode || page.props.app?.payment_simulation),
);
</script>

<template>
    <div
        v-if="demoMode"
        role="note"
        aria-label="Informasi mode demo"
        class="border-b border-border/30 bg-[var(--info-bg)] text-[var(--info-text)]"
    >
        <div
            class="mx-auto flex w-full max-w-[1200px] items-center gap-2 px-4 py-2 text-xs font-medium sm:px-6 sm:text-sm"
        >
            <Info class="size-4 shrink-0" aria-hidden="true" />
            <p>
                Mode demo portofolio: pembayaran disimulasikan, tidak
                berafiliasi dengan XXI, CGV, atau Cinépolis.
            </p>
        </div>
    </div>
</template>
