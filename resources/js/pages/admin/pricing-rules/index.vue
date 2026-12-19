<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { AlertCircle, Info, RefreshCw } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import ConfirmDialog from '@/components/admin/ConfirmDialog.vue';
import PricingMatrix from '@/components/admin/PricingMatrix.vue';
import { formatRupiah } from '@/composables/useFormatters';
import {
    index as pricingRulesIndex,
    update as pricingRulesUpdate,
} from '@/routes/admin/pricing-rules';
import type {
    AdminCinemaOption,
    AdminPageContext,
    AdminPricingRuleCell,
} from '@/types/admin';

const props = defineProps<{
    cinemas: AdminCinemaOption[];
    selected_cinema: AdminCinemaOption | null;
    rules: AdminPricingRuleCell[];
    updated_at: string | null;
    upcoming_unbooked_showtimes_count: number;
    price_min: number;
    price_max: number;
    admin: AdminPageContext;
}>();

const conflictMessage = ref<string | null>(null);
const confirmApplyOpen = ref(false);
const submitting = ref(false);
const lastSubmittedIndices = ref<number[]>([]);

const form = useForm({
    cinema: props.selected_cinema?.slug ?? '',
    rules: props.rules.map((rule) => ({
        studio_type: rule.studio_type,
        day_type: rule.day_type,
        price: (rule.price ?? '') as number | '',
    })),
    apply_to_upcoming_showtimes: false,
    updated_at: props.updated_at ?? '',
});

watch(
    () => [props.selected_cinema?.slug, props.updated_at] as const,
    ([nextSlug, nextUpdatedAt], [prevSlug, prevUpdatedAt]) => {
        if (nextSlug === prevSlug && nextUpdatedAt === prevUpdatedAt) {
            return;
        }
        form.cinema = nextSlug ?? '';
        form.rules = props.rules.map((rule) => ({
            studio_type: rule.studio_type,
            day_type: rule.day_type,
            price: (rule.price ?? '') as number | '',
        }));
        form.apply_to_upcoming_showtimes = false;
        form.updated_at = nextUpdatedAt ?? '';
        lastSubmittedIndices.value = [];
        form.defaults();
    },
);

const errorEntries = computed(() => Object.entries(form.errors));
const matrixErrors = computed<Record<string, string>>(() => {
    const mapped: Record<string, string> = {};
    for (const [key, message] of Object.entries(form.errors)) {
        const match = /^rules\.(\d+)\.price$/.exec(key);
        if (match && lastSubmittedIndices.value.length > 0) {
            const submittedIndex = Number.parseInt(match[1], 10);
            const originalIndex = lastSubmittedIndices.value[submittedIndex];
            if (originalIndex !== undefined) {
                mapped[`rules.${originalIndex}.price`] = message;
                continue;
            }
        }
        mapped[key] = message;
    }

    return mapped;
});

function updateRulePrice(index: number, value: number | ''): void {
    if (form.rules[index]) {
        form.rules[index].price = value;
    }
}

function selectCinema(event: Event): void {
    const select = event.target as HTMLSelectElement;
    const slug = select.value;
    if (!slug || slug === props.selected_cinema?.slug) {
        return;
    }

    router.get(pricingRulesIndex({ query: { cinema: slug } }), undefined, {
        preserveState: false,
        preserveScroll: true,
        onCancel: () => {
            select.value = props.selected_cinema?.slug ?? '';
        },
    });
}

function performSubmit(): void {
    conflictMessage.value = null;
    submitting.value = true;

    const indices: number[] = [];
    form.rules.forEach((rule, index) => {
        if (rule.price !== '') {
            indices.push(index);
        }
    });
    lastSubmittedIndices.value = indices;

    form.transform((data) => ({
        ...data,
        rules: data.rules.filter((rule) => rule.price !== ''),
    })).submit(pricingRulesUpdate(), {
        preserveScroll: true,
        onSuccess: () => {
            form.apply_to_upcoming_showtimes = false;
            lastSubmittedIndices.value = [];
            form.defaults();
        },
        onFinish: () => {
            submitting.value = false;
            confirmApplyOpen.value = false;
        },
        onHttpException: (response) => {
            if (response.status === 409) {
                conflictMessage.value =
                    'Data telah diubah pengguna lain, muat ulang halaman.';

                return false;
            }

            return true;
        },
    });
}

function handleSubmit(): void {
    if (
        form.apply_to_upcoming_showtimes &&
        props.upcoming_unbooked_showtimes_count > 0
    ) {
        confirmApplyOpen.value = true;
        return;
    }

    performSubmit();
}

function reloadPage(): void {
    router.visit(window.location.href, {
        preserveState: false,
    });
}

function handleBeforeUnload(event: BeforeUnloadEvent): void {
    if (form.isDirty && !form.processing && !submitting.value) {
        event.preventDefault();
        event.returnValue = '';
    }
}

let removeInertiaBefore: (() => void) | null = null;

onMounted(() => {
    window.addEventListener('beforeunload', handleBeforeUnload);
    removeInertiaBefore = router.on('before', (event) => {
        if (
            form.isDirty &&
            !form.processing &&
            !submitting.value &&
            event.detail.visit.method === 'get'
        ) {
            return window.confirm(
                'Perubahan harga belum disimpan. Tinggalkan halaman ini?',
            );
        }

        return true;
    });
});

onUnmounted(() => {
    window.removeEventListener('beforeunload', handleBeforeUnload);
    removeInertiaBefore?.();
});
</script>

<template>
    <Head title="Aturan Harga" />

    <div class="space-y-5">
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <h1
                    class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                >
                    Aturan Harga
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Atur harga default per kursi berdasarkan tipe studio dan
                    jenis hari.
                </p>
            </div>

            <div v-if="cinemas.length > 0" class="w-full space-y-1 sm:w-72">
                <label
                    for="pricing-cinema-select"
                    class="block text-xs font-semibold text-foreground"
                >
                    Bioskop
                </label>
                <select
                    id="pricing-cinema-select"
                    :value="selected_cinema?.slug ?? ''"
                    class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground focus:border-primary"
                    @change="selectCinema"
                >
                    <option
                        v-for="cinema in cinemas"
                        :key="cinema.slug"
                        :value="cinema.slug"
                    >
                        {{ cinema.name }}
                    </option>
                </select>
            </div>
            <p
                v-else-if="selected_cinema"
                class="text-sm font-semibold text-foreground"
            >
                {{ selected_cinema.name }}
            </p>
        </div>

        <EmptyState
            v-if="!selected_cinema"
            title="Belum ada bioskop"
            description="Tambahkan bioskop terlebih dahulu sebelum mengatur harga tiket."
        />

        <template v-else>
            <div
                class="flex items-start gap-2.5 rounded-xl border border-border/40 bg-[var(--surface)] p-4 text-sm text-muted-foreground"
            >
                <Info
                    class="mt-0.5 size-4 shrink-0 text-primary"
                    aria-hidden="true"
                />
                <p>
                    Perubahan harga hanya berlaku untuk jadwal yang dibuat
                    sesudahnya. Kosongkan tipe studio yang belum digunakan.
                    Rentang yang diperbolehkan adalah
                    <strong class="text-foreground tabular-nums">{{
                        formatRupiah(price_min)
                    }}</strong>
                    sampai
                    <strong class="text-foreground tabular-nums">{{
                        formatRupiah(price_max)
                    }}</strong>
                    per kursi.
                </p>
            </div>

            <div
                v-if="conflictMessage"
                role="alert"
                aria-live="assertive"
                class="flex flex-col gap-3 rounded-xl border border-[var(--danger)]/40 bg-[var(--danger-bg)] p-4 text-sm text-[var(--danger-text)] sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-start gap-2.5 font-semibold">
                    <AlertCircle
                        class="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    <span>{{ conflictMessage }}</span>
                </div>
                <button
                    type="button"
                    class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-lg bg-[var(--danger)] px-4 text-sm font-semibold text-white"
                    @click="reloadPage"
                >
                    <RefreshCw class="size-4" aria-hidden="true" />
                    <span>Muat Ulang Halaman</span>
                </button>
            </div>

            <div
                v-if="errorEntries.length > 0"
                role="alert"
                class="rounded-xl border border-[var(--danger)]/35 bg-[var(--danger-bg)] p-4 text-sm text-[var(--danger-text)]"
            >
                <p class="font-bold">Periksa isian harga di bawah ini:</p>
                <ul class="mt-1.5 list-disc space-y-1 pl-5">
                    <li v-for="[field, message] in errorEntries" :key="field">
                        {{ message }}
                    </li>
                </ul>
            </div>

            <form class="space-y-5" @submit.prevent="handleSubmit">
                <PricingMatrix
                    :rules="form.rules"
                    :errors="matrixErrors"
                    :price-min="price_min"
                    :price-max="price_max"
                    :disabled="form.processing"
                    @update:price="updateRulePrice"
                />

                <div
                    class="flex flex-col gap-4 rounded-2xl border border-border/40 bg-[var(--surface)] p-4 sm:flex-row sm:items-center sm:justify-between"
                >
                    <label
                        v-if="upcoming_unbooked_showtimes_count > 0"
                        for="apply-upcoming-showtimes"
                        class="flex min-h-11 cursor-pointer items-start gap-3 text-sm text-foreground sm:items-center"
                    >
                        <input
                            id="apply-upcoming-showtimes"
                            v-model="form.apply_to_upcoming_showtimes"
                            type="checkbox"
                            class="mt-1 size-5 shrink-0 rounded border-border accent-primary sm:mt-0"
                        />
                        <span>
                            Terapkan juga ke
                            <strong class="tabular-nums">{{
                                upcoming_unbooked_showtimes_count
                            }}</strong>
                            jadwal mendatang yang belum memiliki pesanan
                        </span>
                    </label>
                    <p v-else class="text-xs text-muted-foreground">
                        Tidak ada jadwal mendatang tanpa pesanan yang dapat
                        diperbarui otomatis.
                    </p>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-lg bg-primary px-5 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)] disabled:opacity-50"
                    >
                        {{ form.processing ? 'Menyimpan...' : 'Simpan Harga' }}
                    </button>
                </div>
            </form>
        </template>

        <ConfirmDialog
            :open="confirmApplyOpen"
            title="Terapkan Harga ke Jadwal Mendatang?"
            :description="`Harga baru akan disimpan dan diterapkan ke ${upcoming_unbooked_showtimes_count} jadwal mendatang di ${selected_cinema?.name ?? ''} yang belum memiliki pesanan.`"
            confirm-label="Simpan dan Terapkan Harga"
            :processing="submitting"
            @update:open="(open) => !open && (confirmApplyOpen = false)"
            @confirm="performSubmit"
        />
    </div>
</template>
