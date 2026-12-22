<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import DateTimeWib from '@/components/DateTimeWib.vue';
import EmptyState from '@/components/EmptyState.vue';
import ErrorState from '@/components/ErrorState.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import SkeletonBlock from '@/components/SkeletonBlock.vue';
import ValidationOutcomeBadge from '@/components/validator/ValidationOutcomeBadge.vue';
import { formatStudioType } from '@/composables/useFormatters';
import { history as validatorHistory } from '@/routes/validator';
import type { Paginated } from '@/types/catalog';
import type {
    TicketValidationItem,
    TicketValidationOutcome,
    ValidatorCinemaSummary,
    ValidatorHistoryFilters,
} from '@/types/validator';

const props = defineProps<{
    cinema: ValidatorCinemaSummary;
    validations: Paginated<TicketValidationItem>;
    filters: ValidatorHistoryFilters;
}>();

const dateInput = ref(props.filters.date ?? '');
const outcomeInput = ref<string>(props.filters.outcome ?? '');
const loading = ref(false);
const hasError = ref(false);
const lastParams = ref<Record<string, string | number>>({});

const outcomeOptions: Array<{
    value: '' | TicketValidationOutcome;
    label: string;
}> = [
    { value: '', label: 'Semua hasil' },
    { value: 'accepted', label: 'Tiket valid' },
    { value: 'rejected_already_used', label: 'Tiket sudah dipakai' },
    {
        value: 'rejected_outside_window',
        label: 'Belum waktunya atau sudah berakhir',
    },
    { value: 'rejected_not_found', label: 'Tidak ditemukan di bioskop ini' },
    { value: 'rejected_invalid_token', label: 'Kode tidak dikenali' },
    { value: 'rejected_not_valid', label: 'Tiket tidak berlaku' },
];

function buildQuery(page = 1): Record<string, string | number> {
    const query: Record<string, string | number> = {};

    if (dateInput.value.trim() !== '') {
        query.date = dateInput.value.trim();
    }

    if (outcomeInput.value !== '') {
        query.outcome = outcomeInput.value;
    }

    if (page > 1) {
        query.page = page;
    }

    return query;
}

function visitWithParams(params: Record<string, string | number>): void {
    lastParams.value = params;
    hasError.value = false;

    router.get(validatorHistory({ query: params }), undefined, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onStart: () => {
            loading.value = true;
        },
        onFinish: () => {
            loading.value = false;
        },
        onError: () => {
            hasError.value = true;
        },
        onHttpException: () => {
            hasError.value = true;
            return false;
        },
        onNetworkError: () => {
            hasError.value = true;
            return false;
        },
    });
}

function applyFilters(): void {
    visitWithParams(buildQuery(1));
}

function resetFilters(): void {
    dateInput.value = '';
    outcomeInput.value = '';
    visitWithParams({});
}

function handlePageChange(page: number): void {
    const query: Record<string, string | number> = {};

    if (props.filters.date !== null && props.filters.date !== '') {
        query.date = props.filters.date;
    }

    if (props.filters.outcome !== null) {
        query.outcome = props.filters.outcome;
    }

    if (page > 1) {
        query.page = page;
    }

    visitWithParams(query);
}
</script>

<template>
    <Head title="Riwayat Validasi">
        <meta
            head-key="description"
            name="description"
            content="Daftar riwayat validasi tiket milik petugas pintu di Richie Cinema."
        />
    </Head>

    <div class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-2">
            <div>
                <h1
                    class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                >
                    Riwayat Validasi
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Catatan validasi tiket milik kamu di {{ cinema.name }}.
                </p>
            </div>

            <p class="text-sm font-semibold text-muted-foreground tabular-nums">
                {{ validations.meta.total }} catatan
            </p>
        </div>

        <form
            aria-label="Filter riwayat validasi"
            class="grid gap-3 rounded-2xl border border-border/40 bg-[var(--surface)] p-4 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_auto] lg:items-end"
            @submit.prevent="applyFilters"
        >
            <div class="space-y-1.5">
                <label
                    for="history-filter-date"
                    class="block text-sm font-semibold text-foreground"
                >
                    Tanggal (WIB)
                </label>
                <input
                    id="history-filter-date"
                    v-model="dateInput"
                    type="date"
                    class="min-h-11 w-full rounded-lg border border-border bg-background px-3 text-sm text-foreground focus:border-primary"
                />
            </div>

            <div class="space-y-1.5">
                <label
                    for="history-filter-outcome"
                    class="block text-sm font-semibold text-foreground"
                >
                    Hasil validasi
                </label>
                <select
                    id="history-filter-outcome"
                    v-model="outcomeInput"
                    class="min-h-11 w-full rounded-lg border border-border bg-background px-3 text-sm text-foreground focus:border-primary"
                >
                    <option
                        v-for="option in outcomeOptions"
                        :key="option.value || 'all'"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </option>
                </select>
            </div>

            <div class="flex flex-wrap gap-2 sm:col-span-2 lg:col-span-1">
                <button
                    type="submit"
                    class="inline-flex min-h-11 flex-1 items-center justify-center rounded-lg bg-primary px-5 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)] lg:flex-none"
                >
                    Terapkan Filter
                </button>
                <button
                    type="button"
                    class="inline-flex min-h-11 flex-1 items-center justify-center rounded-lg border border-border/60 bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:bg-[var(--neutral-bg)]/50 lg:flex-none"
                    @click="resetFilters"
                >
                    Reset
                </button>
            </div>
        </form>

        <SkeletonBlock v-if="loading" variant="booking-list" :count="4" />

        <ErrorState
            v-else-if="hasError"
            title="Gagal memuat riwayat validasi"
            description="Data riwayat belum berhasil dimuat. Coba ulangi sekarang."
            @retry="visitWithParams(lastParams)"
        />

        <template v-else-if="validations.data.length > 0">
            <div
                class="hidden overflow-x-auto rounded-2xl border border-border/40 bg-background md:block"
            >
                <table class="w-full text-left text-sm">
                    <caption class="sr-only">
                        Riwayat validasi tiket milik kamu
                    </caption>
                    <thead
                        class="border-b border-border/30 bg-[var(--surface)] text-xs font-semibold text-muted-foreground"
                    >
                        <tr>
                            <th scope="col" class="px-4 py-3">
                                Waktu Validasi
                            </th>
                            <th scope="col" class="px-4 py-3">Hasil</th>
                            <th scope="col" class="px-4 py-3">Film</th>
                            <th scope="col" class="px-4 py-3">Studio</th>
                            <th scope="col" class="px-4 py-3">Kursi</th>
                            <th scope="col" class="px-4 py-3">Jadwal Tayang</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/25">
                        <tr
                            v-for="(item, index) in validations.data"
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
                            <td class="px-4 py-3 font-medium text-foreground">
                                {{ item.film_title ?? 'Tidak tersedia' }}
                            </td>
                            <td class="px-4 py-3 text-muted-foreground">
                                <template v-if="item.studio_name">
                                    {{ item.studio_name }}
                                    <span v-if="item.studio_type">
                                        ({{
                                            formatStudioType(item.studio_type)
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
                            <td
                                class="px-4 py-3 whitespace-nowrap text-muted-foreground tabular-nums"
                            >
                                <DateTimeWib
                                    v-if="item.starts_at"
                                    :value="item.starts_at"
                                    format="datetime"
                                />
                                <template v-else>-</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <ul
                aria-label="Daftar riwayat validasi"
                class="space-y-3 md:hidden"
            >
                <li
                    v-for="(item, index) in validations.data"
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
                        <p
                            v-if="item.starts_at"
                            class="mt-0.5 text-xs text-muted-foreground tabular-nums"
                        >
                            Jadwal:
                            <DateTimeWib
                                :value="item.starts_at"
                                format="datetime"
                            />
                        </p>
                    </div>
                </li>
            </ul>

            <PaginationBar
                :meta="validations.meta"
                item-label="catatan"
                @change="handlePageChange"
            />
        </template>

        <EmptyState
            v-else-if="filters.date !== null || filters.outcome !== null"
            title="Tidak ada catatan yang cocok"
            description="Coba ubah tanggal atau filter hasil validasi untuk melihat catatan lain."
            action-label="Reset Filter"
            @action="resetFilters"
        />

        <EmptyState
            v-else
            title="Belum ada riwayat validasi"
            description="Riwayat pemindaian tiket yang kamu lakukan akan tersimpan di halaman ini."
        />
    </div>
</template>
