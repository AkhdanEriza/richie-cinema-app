<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { AlertCircle, Camera, History } from '@lucide/vue';
import { defineAsyncComponent, nextTick, ref, watch } from 'vue';
import DateTimeWib from '@/components/DateTimeWib.vue';
import EmptyState from '@/components/EmptyState.vue';
import ScanInput from '@/components/validator/ScanInput.vue';
import ScanResultPanel from '@/components/validator/ScanResultPanel.vue';
import ValidationOutcomeBadge from '@/components/validator/ValidationOutcomeBadge.vue';
import { formatStudioType } from '@/composables/useFormatters';
import { history as validatorHistory } from '@/routes/validator';
import { store as storeValidation } from '@/routes/validator/validations';
import type {
    TicketValidationItem,
    TicketValidationResult,
    ValidatorCinemaSummary,
} from '@/types/validator';

const CameraScanner = defineAsyncComponent(
    () => import('@/components/validator/CameraScanner.vue'),
);

const props = defineProps<{
    cinema: ValidatorCinemaSummary;
    last_result: TicketValidationResult | null;
    recent: TicketValidationItem[];
}>();

const scanInputRef = ref<InstanceType<typeof ScanInput> | null>(null);
const cameraOpen = ref(false);
const activeResult = ref<TicketValidationResult | null>(props.last_result);
const submitError = ref('');

watch(
    () => props.last_result,
    (next) => {
        activeResult.value = next;
    },
);

const form = useForm({
    value: '',
});

function focusScanInput(): void {
    void nextTick(() => {
        scanInputRef.value?.focus();
    });
}

function submitValue(): void {
    if (form.processing || form.value.trim() === '') {
        return;
    }

    submitError.value = '';
    form.clearErrors();

    form.post(storeValidation.url(), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('value');
        },
        onError: (errors) => {
            if (!errors.value) {
                submitError.value =
                    'Permintaan belum dapat diproses. Coba lagi sebentar lagi.';
            }
        },
        onHttpException: (response) => {
            if (response.status === 429) {
                submitError.value =
                    'Terlalu banyak permintaan dalam waktu singkat. Tunggu sebentar sebelum memindai lagi.';
            } else {
                submitError.value =
                    'Layanan sedang tidak tersedia. Coba lagi sebentar lagi.';
            }
            return false;
        },
        onNetworkError: () => {
            submitError.value =
                'Koneksi terputus. Periksa jaringan lalu coba lagi.';
            return false;
        },
        onFinish: () => {
            focusScanInput();
        },
    });
}

function handleCameraDetected(value: string): void {
    if (form.processing) {
        return;
    }

    form.value = value;
    submitValue();
}

function handleDismissResult(): void {
    activeResult.value = null;
    focusScanInput();
}
</script>

<template>
    <Head title="Validasi Tiket">
        <meta
            head-key="description"
            name="description"
            content="Halaman petugas pintu untuk memindai QR dan memvalidasi kode tiket di Richie Cinema."
        />
    </Head>

    <div class="space-y-6">
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <h1
                    class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                >
                    Validasi Tiket
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ cinema.name }} ({{ cinema.city }}). Pindai QR atau ketik
                    kode tiket 10 karakter.
                </p>
            </div>

            <button
                type="button"
                :aria-expanded="cameraOpen"
                class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-border/60 bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:bg-[var(--surface)]"
                @click="cameraOpen = !cameraOpen"
            >
                <Camera
                    class="size-4 shrink-0 text-primary"
                    aria-hidden="true"
                />
                <span>{{
                    cameraOpen ? 'Tutup Kamera' : 'Pindai dengan Kamera'
                }}</span>
            </button>
        </div>

        <section
            aria-label="Form validasi tiket"
            class="rounded-2xl border border-border/40 bg-background p-4 sm:p-6"
        >
            <ScanInput
                ref="scanInputRef"
                v-model="form.value"
                :processing="form.processing"
                :error="form.errors.value"
                @submit="submitValue"
            />

            <div
                v-if="submitError"
                role="alert"
                class="mt-3 flex items-start gap-2 rounded-lg border border-[var(--danger)]/35 bg-[var(--danger-bg)] px-3.5 py-2.5 text-sm font-medium text-[var(--danger-text)]"
            >
                <AlertCircle
                    class="mt-0.5 size-4 shrink-0"
                    aria-hidden="true"
                />
                <span>{{ submitError }}</span>
            </div>
        </section>

        <CameraScanner
            v-if="cameraOpen"
            @detected="handleCameraDetected"
            @close="
                cameraOpen = false;
                focusScanInput();
            "
        />

        <ScanResultPanel
            :result="activeResult"
            @dismiss="handleDismissResult"
        />

        <section aria-labelledby="recent-validations-heading" class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2
                    id="recent-validations-heading"
                    class="text-lg font-bold text-foreground sm:text-xl"
                >
                    20 Validasi Terakhir
                </h2>
                <Link
                    :href="validatorHistory()"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2 text-sm font-semibold text-primary hover:underline"
                >
                    <History class="size-4 shrink-0" aria-hidden="true" />
                    <span>Lihat Semua Riwayat</span>
                </Link>
            </div>

            <EmptyState
                v-if="recent.length === 0"
                title="Belum ada validasi hari ini"
                description="Hasil pemindaian tiket yang kamu lakukan akan langsung muncul di daftar ini."
            />

            <template v-else>
                <div
                    class="hidden overflow-x-auto rounded-2xl border border-border/40 bg-background md:block"
                >
                    <table class="w-full text-left text-sm">
                        <caption class="sr-only">
                            Daftar 20 percobaan validasi tiket terakhir milik
                            kamu
                        </caption>
                        <thead
                            class="border-b border-border/30 bg-[var(--surface)] text-xs font-semibold text-muted-foreground"
                        >
                            <tr>
                                <th scope="col" class="px-4 py-3">Waktu</th>
                                <th scope="col" class="px-4 py-3">Hasil</th>
                                <th scope="col" class="px-4 py-3">Film</th>
                                <th scope="col" class="px-4 py-3">Studio</th>
                                <th scope="col" class="px-4 py-3">Kursi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border/25">
                            <tr
                                v-for="(item, index) in recent"
                                :key="`${item.attempted_at}-${index}`"
                            >
                                <td
                                    class="px-4 py-3 whitespace-nowrap tabular-nums"
                                >
                                    <DateTimeWib
                                        :value="item.attempted_at"
                                        format="datetime"
                                    />
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <ValidationOutcomeBadge
                                        :outcome="item.outcome"
                                        :label="item.outcome_label"
                                    />
                                </td>
                                <td
                                    class="px-4 py-3 font-medium text-foreground"
                                >
                                    {{ item.film_title ?? 'Tidak tersedia' }}
                                </td>
                                <td class="px-4 py-3 text-muted-foreground">
                                    <template v-if="item.studio_name">
                                        {{ item.studio_name }}
                                        <span v-if="item.studio_type">
                                            ({{
                                                formatStudioType(
                                                    item.studio_type,
                                                )
                                            }})
                                        </span>
                                    </template>
                                    <template v-else>Tidak tersedia</template>
                                </td>
                                <td
                                    class="px-4 py-3 font-bold text-foreground tabular-nums"
                                >
                                    {{ item.seat_label ?? '-' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <ul
                    aria-label="Daftar 20 validasi terakhir"
                    class="space-y-3 md:hidden"
                >
                    <li
                        v-for="(item, index) in recent"
                        :key="`${item.attempted_at}-m-${index}`"
                        class="space-y-2 rounded-xl border border-border/40 bg-background p-4"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <ValidationOutcomeBadge
                                :outcome="item.outcome"
                                :label="item.outcome_label"
                            />
                            <span
                                class="text-xs text-muted-foreground tabular-nums"
                            >
                                <DateTimeWib
                                    :value="item.attempted_at"
                                    format="datetime"
                                />
                            </span>
                        </div>
                        <div class="text-sm">
                            <p class="font-bold text-foreground">
                                {{ item.film_title ?? 'Tidak tersedia' }}
                            </p>
                            <p
                                v-if="item.studio_name || item.seat_label"
                                class="mt-0.5 text-muted-foreground"
                            >
                                {{ item.studio_name ?? '' }}
                                <span v-if="item.studio_type">
                                    ({{ formatStudioType(item.studio_type) }})
                                </span>
                                <span
                                    v-if="item.seat_label"
                                    class="font-semibold text-foreground tabular-nums"
                                >
                                    · Kursi {{ item.seat_label }}
                                </span>
                            </p>
                        </div>
                    </li>
                </ul>
            </template>
        </section>
    </div>
</template>
