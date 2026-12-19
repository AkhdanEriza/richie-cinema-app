<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Info } from '@lucide/vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import { formatRupiah } from '@/composables/useFormatters';
import type {
    AdminConfigGroup,
    AdminConfigItem,
    AdminPageContext,
} from '@/types/admin';

defineProps<{
    groups: AdminConfigGroup[];
    admin: AdminPageContext;
}>();

function formatDisplayValue(item: AdminConfigItem): string {
    if (item.type === 'currency' && typeof item.value === 'number') {
        return formatRupiah(item.value);
    }
    if (item.type === 'list' && Array.isArray(item.value)) {
        return item.value.join(', ') || '-';
    }
    if (item.type === 'number' && typeof item.value === 'number') {
        return item.unit ? `${item.value} ${item.unit}` : String(item.value);
    }

    return String(item.value);
}
</script>

<template>
    <Head title="Konfigurasi Sistem" />

    <div class="space-y-6">
        <div>
            <h1
                class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
            >
                Konfigurasi Sistem
            </h1>
            <p class="mt-1 text-sm text-muted-foreground">
                Nilai efektif aturan bisnis aplikasi (hanya baca). Rahasia dan
                kunci kriptografi tidak pernah ditampilkan di halaman ini.
            </p>
        </div>

        <div
            class="flex items-start gap-2.5 rounded-xl border border-border/40 bg-[var(--info-bg)] p-3.5 text-xs text-[var(--info-text)]"
        >
            <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <p>
                Perubahan nilai konfigurasi dilakukan lewat environment variable
                dan proses deploy ulang, bukan dari panel admin.
            </p>
        </div>

        <div class="space-y-5">
            <section
                v-for="group in groups"
                :key="group.id"
                :aria-labelledby="`config-group-${group.id}`"
                class="overflow-hidden rounded-2xl border border-border/40 bg-background"
            >
                <div
                    class="border-b border-border/40 bg-[var(--surface)] px-5 py-4"
                >
                    <h2
                        :id="`config-group-${group.id}`"
                        class="text-base font-bold text-foreground"
                    >
                        {{ group.title }}
                    </h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">
                        {{ group.description }}
                    </p>
                </div>

                <dl class="divide-y divide-border/30">
                    <div
                        v-for="item in group.items"
                        :key="item.key"
                        class="flex flex-col gap-1 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <dt class="min-w-0">
                            <p class="text-sm font-semibold text-foreground">
                                {{ item.label }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                <code>{{ item.key }}</code>
                            </p>
                        </dt>

                        <dd class="shrink-0 sm:text-right">
                            <StatusBadge
                                v-if="item.type === 'boolean'"
                                :variant="item.value ? 'active' : 'inactive'"
                                :label="item.value ? 'Aktif' : 'Nonaktif'"
                            />
                            <span
                                v-else
                                class="text-sm font-bold text-foreground tabular-nums"
                            >
                                {{ formatDisplayValue(item) }}
                            </span>
                        </dd>
                    </div>
                </dl>
            </section>
        </div>
    </div>
</template>
