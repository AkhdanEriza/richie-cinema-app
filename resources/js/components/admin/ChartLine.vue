<script setup lang="ts">
import {
    CategoryScale,
    Chart as ChartJS,
    Filler,
    Legend,
    LineElement,
    LinearScale,
    PointElement,
    Title,
    Tooltip,
    type ChartData,
    type ChartOptions,
} from 'chart.js';
import { computed, onMounted, ref } from 'vue';
import { Line } from 'vue-chartjs';
import { formatDateWib, formatRupiah } from '@/composables/useFormatters';
import type { AdminSalesReportDailyPoint } from '@/types/admin';

ChartJS.register(
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
    Filler,
    Title,
    Tooltip,
    Legend,
);

const props = defineProps<{
    title: string;
    subtitle: string;
    points: AdminSalesReportDailyPoint[];
}>();

const canRenderCanvas = ref(false);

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

function formatShortDay(ymd: string): string {
    const parts = ymd.split('-');
    if (parts.length !== 3) {
        return ymd;
    }

    return `${parts[2]}/${parts[1]}`;
}

const chartData = computed<ChartData<'line'>>(() => ({
    labels: props.points.map((point) => formatShortDay(point.day)),
    datasets: [
        {
            label: 'Omzet (Rp)',
            data: props.points.map((point) => point.revenue),
            borderColor: '#BE185D',
            backgroundColor: 'rgba(190, 24, 93, 0.1)',
            pointBackgroundColor: '#BE185D',
            pointBorderColor: '#FFFFFF',
            pointBorderWidth: 1.5,
            pointRadius: props.points.length > 62 ? 1.5 : 3.5,
            pointHoverRadius: 5,
            borderWidth: 2.5,
            fill: true,
            tension: 0.15,
        },
    ],
}));

const chartOptions = computed<ChartOptions<'line'>>(() => ({
    responsive: true,
    maintainAspectRatio: false,
    animation: false,
    interaction: {
        mode: 'index',
        intersect: false,
    },
    plugins: {
        legend: {
            display: false,
        },
        tooltip: {
            callbacks: {
                title: (items) => {
                    const index = items[0]?.dataIndex ?? -1;
                    const point = props.points[index];

                    return point ? formatDateWib(point.day) : '';
                },
                label: (item) => {
                    const point = props.points[item.dataIndex];
                    if (!point) {
                        return '';
                    }

                    return `Omzet: ${formatRupiah(point.revenue)} (${point.tickets} tiket, ${point.orders} pesanan)`;
                },
            },
        },
    },
    scales: {
        x: {
            grid: {
                display: false,
            },
            ticks: {
                color: '#475569',
                maxTicksLimit: 10,
                font: {
                    family: 'Plus Jakarta Sans, ui-sans-serif, system-ui, sans-serif',
                    size: 12,
                },
            },
        },
        y: {
            beginAtZero: true,
            grid: {
                color: 'rgba(100, 116, 139, 0.2)',
            },
            ticks: {
                color: '#475569',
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
    },
}));

const showDataTable = ref(true);
</script>

<template>
    <section
        class="space-y-4 rounded-2xl border border-border/40 bg-background p-4 sm:p-6"
        aria-labelledby="daily-revenue-chart-title"
    >
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
        >
            <div>
                <h2
                    id="daily-revenue-chart-title"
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
            class="relative h-64 w-full sm:h-72"
            role="img"
            :aria-label="`${title}. ${subtitle}. Rincian angka tersedia pada tabel data di bawah grafik.`"
        >
            <Line
                v-if="canRenderCanvas"
                :data="chartData"
                :options="chartOptions"
            />
            <div
                v-else
                class="flex h-full items-center justify-center rounded-xl border border-dashed border-border/50 bg-[var(--surface)] px-4 text-center text-sm text-muted-foreground"
            >
                Grafik garis omzet harian tampil saat kanvas browser tersedia.
                Gunakan tabel data setara di bawah ini.
            </div>
        </div>

        <div
            v-if="showDataTable"
            class="max-h-72 overflow-auto rounded-xl border border-border/40"
        >
            <table class="w-full border-collapse text-left text-sm">
                <caption class="sr-only">
                    Tabel data setara omzet harian dalam WIB
                </caption>
                <thead class="sticky top-0 bg-[var(--surface)]">
                    <tr
                        class="border-b border-border/40 text-xs font-semibold text-muted-foreground"
                    >
                        <th scope="col" class="px-4 py-2.5">Tanggal (WIB)</th>
                        <th scope="col" class="px-4 py-2.5 text-right">
                            Omzet
                        </th>
                        <th scope="col" class="px-4 py-2.5 text-right">
                            Tiket Terjual
                        </th>
                        <th scope="col" class="px-4 py-2.5 text-right">
                            Pesanan Lunas
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="point in points"
                        :key="point.day"
                        class="border-b border-border/20 last:border-b-0"
                    >
                        <th
                            scope="row"
                            class="px-4 py-2 font-medium whitespace-nowrap text-foreground"
                        >
                            {{ formatDateWib(point.day) }}
                        </th>
                        <td
                            class="px-4 py-2 text-right font-semibold whitespace-nowrap text-foreground tabular-nums"
                        >
                            {{ formatRupiah(point.revenue) }}
                        </td>
                        <td
                            class="px-4 py-2 text-right whitespace-nowrap text-foreground tabular-nums"
                        >
                            {{ point.tickets }}
                        </td>
                        <td
                            class="px-4 py-2 text-right whitespace-nowrap text-foreground tabular-nums"
                        >
                            {{ point.orders }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
