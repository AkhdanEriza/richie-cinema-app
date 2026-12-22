<script setup lang="ts">
import {
    BarElement,
    CategoryScale,
    Chart as ChartJS,
    Legend,
    LinearScale,
    Title,
    Tooltip,
    type ChartData,
    type ChartOptions,
} from 'chart.js';
import { computed, onMounted, ref } from 'vue';
import { Bar } from 'vue-chartjs';
import { formatRupiah } from '@/composables/useFormatters';
import type { AdminSalesReportFilmRow } from '@/types/admin';

ChartJS.register(
    CategoryScale,
    LinearScale,
    BarElement,
    Title,
    Tooltip,
    Legend,
);

const props = defineProps<{
    title: string;
    subtitle: string;
    items: AdminSalesReportFilmRow[];
}>();

const canRenderCanvas = ref(false);
const showDataTable = ref(true);

onMounted(() => {
    if (typeof document === 'undefined') {
        return;
    }

    try {
        const probe = document.createElement('canvas');
        canRenderCanvas.value =
            typeof probe.getContext === 'function' &&
            probe.getContext('2d') !== null;
    } catch {
        canRenderCanvas.value = false;
    }
});

const chartData = computed<ChartData<'bar'>>(() => ({
    labels: props.items.map((item) =>
        item.is_deleted ? `${item.title} (Dihapus)` : item.title,
    ),
    datasets: [
        {
            label: 'Omzet (Rp)',
            data: props.items.map((item) => item.revenue),
            backgroundColor: '#BE185D',
            hoverBackgroundColor: '#9D174D',
            borderRadius: 6,
            maxBarThickness: 28,
        },
    ],
}));

const chartOptions = computed<ChartOptions<'bar'>>(() => ({
    indexAxis: 'y',
    responsive: true,
    maintainAspectRatio: false,
    animation: false,
    plugins: {
        legend: {
            display: false,
        },
        tooltip: {
            callbacks: {
                label: (item) => {
                    const row = props.items[item.dataIndex];
                    if (!row) {
                        return '';
                    }

                    return `${formatRupiah(row.revenue)} (${row.tickets} tiket, okupansi ${row.occupancy_percent}%)`;
                },
            },
        },
    },
    scales: {
        x: {
            beginAtZero: true,
            grid: {
                color: 'rgba(100, 116, 139, 0.2)',
            },
            ticks: {
                color: '#475569',
                maxTicksLimit: 6,
                maxRotation: 0,
                font: {
                    family: 'Plus Jakarta Sans, ui-sans-serif, system-ui, sans-serif',
                    size: 12,
                },
                callback: (value) => {
                    const numeric = Number(value);
                    if (Number.isNaN(numeric)) {
                        return String(value);
                    }

                    return formatRupiah(numeric);
                },
            },
        },
        y: {
            grid: {
                display: false,
            },
            ticks: {
                color: '#0F172A',
                font: {
                    family: 'Plus Jakarta Sans, ui-sans-serif, system-ui, sans-serif',
                    size: 12,
                },
            },
        },
    },
}));

const containerHeightClass = computed(() => {
    const count = props.items.length;
    if (count <= 3) {
        return 'h-48';
    }
    if (count <= 6) {
        return 'h-64';
    }

    return 'h-80';
});
</script>

<template>
    <section
        class="space-y-4 rounded-2xl border border-border/40 bg-background p-4 sm:p-6"
        aria-labelledby="top-films-chart-title"
    >
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
        >
            <div>
                <h2
                    id="top-films-chart-title"
                    class="text-lg font-bold text-foreground"
                >
                    {{ title }}
                </h2>
                <p class="mt-0.5 text-sm text-muted-foreground">
                    {{ subtitle }}
                </p>
            </div>

            <button
                type="button"
                :aria-expanded="showDataTable"
                class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-lg border border-border/60 bg-background px-3.5 text-sm font-semibold text-foreground transition-colors hover:bg-[var(--surface)]"
                @click="showDataTable = !showDataTable"
            >
                {{
                    showDataTable
                        ? 'Sembunyikan Tabel Data'
                        : 'Tampilkan Tabel Data'
                }}
            </button>
        </div>

        <div
            :class="['relative w-full', containerHeightClass]"
            role="img"
            :aria-label="`${title}. ${subtitle}. Rincian angka tersedia pada tabel data di bawah grafik.`"
        >
            <Bar
                v-if="canRenderCanvas"
                :data="chartData"
                :options="chartOptions"
            />
            <div
                v-else
                class="flex h-full items-center justify-center rounded-xl border border-dashed border-border/50 bg-[var(--surface)] px-4 text-center text-sm text-muted-foreground"
            >
                Grafik batang 10 film teratas tampil saat kanvas browser
                tersedia. Gunakan tabel data setara di bawah ini.
            </div>
        </div>

        <div
            v-if="showDataTable"
            class="overflow-x-auto rounded-xl border border-border/40"
        >
            <table class="w-full border-collapse text-left text-sm">
                <caption class="sr-only">
                    Tabel data setara 10 film dengan omzet tertinggi
                </caption>
                <thead class="bg-[var(--surface)]">
                    <tr
                        class="border-b border-border/40 text-xs font-semibold text-muted-foreground"
                    >
                        <th scope="col" class="px-4 py-2.5">Film</th>
                        <th scope="col" class="px-4 py-2.5 text-right">
                            Omzet
                        </th>
                        <th scope="col" class="px-4 py-2.5 text-right">
                            Tiket Terjual
                        </th>
                        <th scope="col" class="px-4 py-2.5 text-right">
                            Okupansi
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="item in items"
                        :key="item.slug"
                        class="border-b border-border/20 last:border-b-0"
                    >
                        <th
                            scope="row"
                            class="px-4 py-2 font-medium text-foreground"
                        >
                            <span>{{ item.title }}</span>
                            <span
                                v-if="item.is_deleted"
                                class="ml-2 inline-flex items-center rounded border border-border/50 bg-[var(--neutral-bg)] px-1.5 py-0.5 text-xs font-semibold text-[var(--neutral-text)]"
                            >
                                Dihapus
                            </span>
                        </th>
                        <td
                            class="px-4 py-2 text-right font-semibold whitespace-nowrap text-foreground tabular-nums"
                        >
                            {{ formatRupiah(item.revenue) }}
                        </td>
                        <td
                            class="px-4 py-2 text-right whitespace-nowrap text-foreground tabular-nums"
                        >
                            {{ item.tickets }}
                        </td>
                        <td
                            class="px-4 py-2 text-right whitespace-nowrap text-foreground tabular-nums"
                        >
                            {{ item.occupancy_percent }}%
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
