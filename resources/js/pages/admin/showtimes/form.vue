<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertCircle,
    AlertTriangle,
    ArrowLeft,
    CheckCircle2,
    Clock,
    Lock,
    RefreshCw,
} from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import FormField from '@/components/admin/FormField.vue';
import {
    formatDuration,
    formatRupiah,
    formatStudioType,
    formatTimeWib,
} from '@/composables/useFormatters';
import {
    index as showtimesIndex,
    store as showtimesStore,
    update as showtimesUpdate,
} from '@/routes/admin/showtimes';
import type {
    AdminPageContext,
    AdminShowtimeFormOptions,
    AdminShowtimeItem,
    DayType,
} from '@/types/admin';

const props = defineProps<{
    showtime: AdminShowtimeItem | null;
    options: AdminShowtimeFormOptions;
    admin: AdminPageContext;
}>();

const isEditing = computed(() => props.showtime !== null);
const scheduleLocked = computed(
    () => isEditing.value && (props.showtime?.active_bookings_count ?? 0) > 0,
);
const pageTitle = computed(() =>
    isEditing.value ? 'Ubah Jadwal' : 'Tambah Jadwal',
);

const conflictMessage = ref<string | null>(null);
const submitting = ref(false);
const previewLoading = ref(false);
const previewError = ref(false);

const form = useForm({
    film: props.showtime?.film?.slug ?? props.options.films[0]?.slug ?? '',
    studio:
        props.showtime?.studio?.ulid ?? props.options.studios[0]?.ulid ?? '',
    starts_at: props.showtime?.starts_at_wib ?? '',
    price_per_seat:
        props.showtime !== null ? String(props.showtime.price_per_seat) : '',
    updated_at: props.showtime?.updated_at ?? '',
});

const errorEntries = computed(() => Object.entries(form.errors));

const selectedFilm = computed(
    () => props.options.films.find((film) => film.slug === form.film) ?? null,
);

const selectedStudio = computed(
    () =>
        props.options.studios.find((studio) => studio.ulid === form.studio) ??
        null,
);

function parseWibInputMs(value: string): number | null {
    if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(value)) {
        return null;
    }

    const ms = Date.parse(`${value}:00+07:00`);

    return Number.isNaN(ms) ? null : ms;
}

const startsAtMs = computed(() => parseWibInputMs(form.starts_at));
const selectedDateWib = computed(() =>
    /^\d{4}-\d{2}-\d{2}/.test(form.starts_at)
        ? form.starts_at.slice(0, 10)
        : '',
);

const computedEndIsoUtc = computed<string | null>(() => {
    if (startsAtMs.value === null || !selectedFilm.value) {
        return null;
    }

    if (
        isEditing.value &&
        props.showtime &&
        form.film === props.showtime.film?.slug &&
        form.starts_at === props.showtime.starts_at_wib
    ) {
        return props.showtime.ends_at;
    }

    return new Date(
        startsAtMs.value + selectedFilm.value.duration_minutes * 60_000,
    ).toISOString();
});

const computedEndMs = computed<number | null>(() => {
    if (!computedEndIsoUtc.value) {
        return null;
    }

    const ms = Date.parse(computedEndIsoUtc.value);

    return Number.isNaN(ms) ? null : ms;
});

const computedBufferEndIsoUtc = computed<string | null>(() => {
    if (computedEndMs.value === null) {
        return null;
    }

    return new Date(
        computedEndMs.value + props.options.cleaning_gap_minutes * 60_000,
    ).toISOString();
});

const isBeforeReleaseDate = computed(() => {
    if (!selectedFilm.value || !selectedDateWib.value) {
        return false;
    }

    return selectedDateWib.value < selectedFilm.value.release_date;
});

const dayTypeForStart = computed<DayType | null>(() => {
    if (!selectedDateWib.value) {
        return null;
    }

    const date = new Date(`${selectedDateWib.value}T12:00:00+07:00`);
    if (Number.isNaN(date.getTime())) {
        return null;
    }

    const day = date.getUTCDay();

    return day === 0 || day === 6 ? 'weekend' : 'weekday';
});

const defaultPrice = computed<number | null>(() => {
    if (!selectedStudio.value || !dayTypeForStart.value) {
        return null;
    }

    const match = props.options.pricing_rules.find(
        (rule) =>
            rule.cinema_slug === selectedStudio.value?.cinema.slug &&
            rule.studio_type === selectedStudio.value?.type &&
            rule.day_type === dayTypeForStart.value,
    );

    return match ? match.price : null;
});

const overlappingPreview = computed(() => {
    if (startsAtMs.value === null || computedEndMs.value === null) {
        return null;
    }

    const gapMs = props.options.cleaning_gap_minutes * 60_000;
    const newStart = startsAtMs.value;
    const newEnd = computedEndMs.value;

    return (
        props.options.studio_day_showtimes.find((existing) => {
            const oldStart = Date.parse(existing.starts_at);
            const oldEnd = Date.parse(existing.ends_at);
            if (Number.isNaN(oldStart) || Number.isNaN(oldEnd)) {
                return false;
            }

            return oldStart < newEnd + gapMs && oldEnd > newStart - gapMs;
        }) ?? null
    );
});

const dayShowtimesFiltered = computed(() => {
    if (!selectedDateWib.value) {
        return props.options.studio_day_showtimes;
    }

    const dayStart = Date.parse(`${selectedDateWib.value}T00:00:00+07:00`);
    const dayEnd = dayStart + 24 * 60 * 60_000;

    return props.options.studio_day_showtimes.filter((item) => {
        const start = Date.parse(item.starts_at);
        const end = Date.parse(item.ends_at);

        return start < dayEnd && end > dayStart;
    });
});

const initialPreviewKey =
    props.showtime?.studio?.ulid && props.showtime?.starts_at_wib
        ? `${props.showtime.studio.ulid}|${props.showtime.starts_at_wib.slice(0, 10)}`
        : '';
const loadedPreviewKey = ref(initialPreviewKey);
let activePreviewRequestId = 0;
let cancelPreviewRequest: (() => void) | null = null;

const currentPreviewKey = computed(() =>
    form.studio && selectedDateWib.value
        ? `${form.studio}|${selectedDateWib.value}`
        : '',
);
const previewReady = computed(
    () =>
        !previewLoading.value &&
        !previewError.value &&
        currentPreviewKey.value !== '' &&
        loadedPreviewKey.value === currentPreviewKey.value,
);

function fetchPreview(studioUlid: string, dateWib: string): void {
    const key = `${studioUlid}|${dateWib}`;
    cancelPreviewRequest?.();
    cancelPreviewRequest = null;

    const requestId = ++activePreviewRequestId;
    previewLoading.value = true;
    previewError.value = false;

    router.reload({
        only: ['options'],
        data: {
            studio: studioUlid,
            date: dateWib,
        },
        onCancelToken: (token) => {
            if (requestId === activePreviewRequestId) {
                cancelPreviewRequest = () => token.cancel();
            }
        },
        onSuccess: () => {
            if (requestId !== activePreviewRequestId) {
                return;
            }
            loadedPreviewKey.value = key;
            previewError.value = false;
        },
        onError: () => {
            if (requestId !== activePreviewRequestId) {
                return;
            }
            loadedPreviewKey.value = '';
            previewError.value = true;
        },
        onHttpException: () => {
            if (requestId !== activePreviewRequestId) {
                return false;
            }
            loadedPreviewKey.value = '';
            previewError.value = true;

            return false;
        },
        onNetworkError: () => {
            if (requestId !== activePreviewRequestId) {
                return false;
            }
            loadedPreviewKey.value = '';
            previewError.value = true;

            return false;
        },
        onFinish: () => {
            if (requestId === activePreviewRequestId) {
                previewLoading.value = false;
                cancelPreviewRequest = null;
            }
        },
    });
}

function retryPreview(): void {
    if (form.studio && selectedDateWib.value) {
        fetchPreview(form.studio, selectedDateWib.value);
    }
}

watch([() => form.studio, selectedDateWib], ([studioUlid, dateWib]) => {
    if (!studioUlid || !dateWib) {
        cancelPreviewRequest?.();
        cancelPreviewRequest = null;
        activePreviewRequestId++;
        previewLoading.value = false;
        previewError.value = false;
        loadedPreviewKey.value = '';

        return;
    }

    const key = `${studioUlid}|${dateWib}`;
    if (key === loadedPreviewKey.value && !previewError.value) {
        return;
    }

    fetchPreview(studioUlid, dateWib);
});

function submit(): void {
    conflictMessage.value = null;
    submitting.value = true;

    const target = props.showtime
        ? showtimesUpdate(props.showtime.ulid)
        : showtimesStore();

    form.transform((data) => {
        const rawPrice = String(data.price_per_seat ?? '').trim();

        return {
            ...data,
            price_per_seat: rawPrice === '' ? null : rawPrice,
        };
    }).submit(target, {
        preserveScroll: true,
        onFinish: () => {
            submitting.value = false;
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
            event.detail.visit.method === 'get' &&
            event.detail.visit.url.pathname === window.location.pathname
        ) {
            return true;
        }

        if (
            form.isDirty &&
            !form.processing &&
            !submitting.value &&
            event.detail.visit.method === 'get'
        ) {
            return window.confirm(
                'Perubahan belum disimpan. Tinggalkan halaman ini?',
            );
        }

        return true;
    });
});

onUnmounted(() => {
    window.removeEventListener('beforeunload', handleBeforeUnload);
    removeInertiaBefore?.();
    cancelPreviewRequest?.();
});
</script>

<template>
    <Head :title="pageTitle" />

    <div class="mx-auto w-full max-w-3xl space-y-6">
        <div class="space-y-2">
            <Link
                :href="showtimesIndex()"
                class="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft class="size-4" aria-hidden="true" />
                <span>Kembali ke Daftar Jadwal</span>
            </Link>

            <h1
                class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
            >
                {{ pageTitle }}
            </h1>
            <p class="text-sm text-muted-foreground">
                Masukkan waktu tayang dalam WIB. Waktu selesai dihitung otomatis
                dari durasi film, dengan jeda pembersihan
                <strong class="tabular-nums">
                    {{ options.cleaning_gap_minutes }} menit
                </strong>
                antar jadwal.
            </p>
        </div>

        <div
            v-if="scheduleLocked"
            role="status"
            class="flex items-start gap-2.5 rounded-xl border border-[var(--warning-text)]/30 bg-[var(--warning-bg)] p-4 text-sm text-[var(--warning-text)]"
        >
            <Lock class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <p>
                <strong>
                    Jadwal memiliki
                    {{ showtime?.active_bookings_count }} pesanan aktif.
                </strong>
                Film, studio, dan waktu mulai dikunci agar tiket pelanggan tetap
                sesuai. Kamu tetap bisa mengubah harga per kursi untuk pesanan
                baru.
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
            <p class="font-bold">Periksa isian di bawah ini:</p>
            <ul class="mt-1.5 list-disc space-y-1 pl-5">
                <li v-for="[field, message] in errorEntries" :key="field">
                    {{ message }}
                </li>
            </ul>
        </div>

        <form
            class="space-y-5 rounded-2xl border border-border/40 bg-background p-5 sm:p-6"
            @submit.prevent="submit"
        >
            <FormField
                id="showtime-film"
                label="Film"
                :error="form.errors.film"
                :hint="
                    selectedFilm
                        ? `Durasi ${formatDuration(selectedFilm.duration_minutes)}, rilis ${selectedFilm.release_date}.`
                        : undefined
                "
                required
            >
                <template #default="{ describedBy, invalid }">
                    <select
                        id="showtime-film"
                        v-model="form.film"
                        :disabled="scheduleLocked"
                        required
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground focus:border-primary disabled:cursor-not-allowed disabled:bg-[var(--surface)] disabled:text-muted-foreground"
                    >
                        <option
                            v-for="film in options.films"
                            :key="film.slug"
                            :value="film.slug"
                        >
                            {{ film.title }} ({{ film.duration_minutes }} menit
                            {{ film.is_deleted ? ', sudah dihapus' : '' }})
                        </option>
                    </select>
                </template>
            </FormField>

            <FormField
                id="showtime-studio"
                label="Studio"
                :error="form.errors.studio"
                required
            >
                <template #default="{ describedBy, invalid }">
                    <select
                        id="showtime-studio"
                        v-model="form.studio"
                        :disabled="scheduleLocked"
                        required
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground focus:border-primary disabled:cursor-not-allowed disabled:bg-[var(--surface)] disabled:text-muted-foreground"
                    >
                        <option
                            v-for="studio in options.studios"
                            :key="studio.ulid"
                            :value="studio.ulid"
                        >
                            {{ studio.cinema.name }}, {{ studio.name }} ({{
                                formatStudioType(studio.type)
                            }})
                        </option>
                    </select>
                </template>
            </FormField>

            <FormField
                id="showtime-starts-at"
                label="Waktu Mulai (WIB)"
                :error="form.errors.starts_at"
                :hint="`Maksimal ${options.max_days_ahead} hari ke depan dan tidak boleh sebelum tanggal rilis film.`"
                required
            >
                <template #default="{ describedBy, invalid }">
                    <input
                        id="showtime-starts-at"
                        v-model="form.starts_at"
                        type="datetime-local"
                        :disabled="scheduleLocked"
                        required
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground tabular-nums focus:border-primary disabled:cursor-not-allowed disabled:bg-[var(--surface)] disabled:text-muted-foreground"
                    />
                </template>
            </FormField>

            <!-- Live End-Time & Overlap Preview -->
            <section
                aria-label="Pratinjau waktu selesai dan bentrok"
                class="space-y-3 rounded-xl border border-border/40 bg-[var(--surface)] p-4 text-sm"
            >
                <div class="flex items-center gap-2 font-bold text-foreground">
                    <Clock class="size-4 text-primary" aria-hidden="true" />
                    <span>Pratinjau Jadwal & Bentrok</span>
                </div>

                <p
                    v-if="!computedEndIsoUtc || !computedBufferEndIsoUtc"
                    class="text-xs text-muted-foreground"
                >
                    Pilih film, studio, dan waktu mulai untuk melihat perkiraan
                    waktu selesai serta status bentrok.
                </p>

                <template v-else>
                    <dl
                        class="grid grid-cols-1 gap-2 text-xs tabular-nums sm:grid-cols-2"
                    >
                        <div class="rounded-lg bg-background p-2.5">
                            <dt class="text-muted-foreground">
                                Perkiraan waktu selesai
                            </dt>
                            <dd
                                class="mt-0.5 text-sm font-bold text-foreground"
                            >
                                {{ formatTimeWib(computedEndIsoUtc) }}
                            </dd>
                        </div>
                        <div class="rounded-lg bg-background p-2.5">
                            <dt class="text-muted-foreground">
                                Selesai jeda pembersihan (+{{
                                    options.cleaning_gap_minutes
                                }}
                                menit)
                            </dt>
                            <dd
                                class="mt-0.5 text-sm font-bold text-foreground"
                            >
                                {{ formatTimeWib(computedBufferEndIsoUtc) }}
                            </dd>
                        </div>
                    </dl>

                    <div
                        v-if="!scheduleLocked && isBeforeReleaseDate"
                        role="alert"
                        class="flex items-start gap-2 rounded-lg bg-[var(--danger-bg)] p-3 text-xs font-semibold text-[var(--danger-text)]"
                    >
                        <AlertTriangle
                            class="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span>
                            Waktu mulai lebih awal dari tanggal rilis film ({{
                                selectedFilm?.release_date
                            }}).
                        </span>
                    </div>

                    <div
                        v-if="previewLoading"
                        class="text-xs text-muted-foreground"
                    >
                        Memeriksa jadwal lain di studio ini...
                    </div>
                    <div
                        v-else-if="previewError"
                        role="alert"
                        class="flex flex-col gap-2 rounded-lg bg-[var(--danger-bg)] p-3 text-xs font-semibold text-[var(--danger-text)] sm:flex-row sm:items-center sm:justify-between"
                    >
                        <span>Gagal memeriksa jadwal lain di studio ini.</span>
                        <button
                            type="button"
                            class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-lg border border-[var(--danger)]/40 bg-background px-3 text-xs font-semibold text-[var(--danger-text)] hover:bg-[var(--surface)]"
                            @click="retryPreview"
                        >
                            Coba Lagi
                        </button>
                    </div>
                    <div
                        v-else-if="
                            !scheduleLocked &&
                            previewReady &&
                            overlappingPreview
                        "
                        role="alert"
                        class="flex items-start gap-2 rounded-lg bg-[var(--danger-bg)] p-3 text-xs font-semibold text-[var(--danger-text)]"
                    >
                        <AlertTriangle
                            class="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span class="tabular-nums">
                            Bentrok dengan "{{ overlappingPreview.film_title }}"
                            ({{ formatTimeWib(overlappingPreview.starts_at) }}
                            sampai
                            {{ formatTimeWib(overlappingPreview.ends_at) }})
                            termasuk jeda {{ options.cleaning_gap_minutes }}
                            menit.
                        </span>
                    </div>
                    <div
                        v-else-if="!scheduleLocked && previewReady"
                        class="flex items-center gap-2 rounded-lg bg-[var(--success-bg)] p-3 text-xs font-semibold text-[var(--success-text)]"
                    >
                        <CheckCircle2
                            class="size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span>
                            Tidak bentrok dengan jadwal lain di studio ini.
                        </span>
                    </div>

                    <div
                        v-if="previewReady && dayShowtimesFiltered.length > 0"
                        class="space-y-1.5 pt-1"
                    >
                        <p class="text-xs font-semibold text-muted-foreground">
                            Jadwal lain di studio ini pada tanggal tersebut:
                        </p>
                        <ul class="space-y-1 text-xs tabular-nums">
                            <li
                                v-for="existing in dayShowtimesFiltered"
                                :key="existing.ulid"
                                class="flex items-center justify-between gap-2 rounded-md bg-background px-2.5 py-1.5"
                            >
                                <span
                                    class="truncate font-medium text-foreground"
                                >
                                    {{ existing.film_title }}
                                </span>
                                <span class="shrink-0 text-muted-foreground">
                                    {{ formatTimeWib(existing.starts_at) }} -
                                    {{ formatTimeWib(existing.ends_at) }}
                                </span>
                            </li>
                        </ul>
                    </div>
                </template>
            </section>

            <FormField
                id="showtime-price"
                label="Harga per Kursi (Rp)"
                :error="form.errors.price_per_seat"
                :hint="
                    defaultPrice !== null
                        ? `Default otomatis: ${formatRupiah(defaultPrice)} (${dayTypeForStart === 'weekend' ? 'akhir pekan' : 'hari kerja'}). Kosongkan untuk memakai harga default.`
                        : `Antara ${formatRupiah(options.price_min)} sampai ${formatRupiah(options.price_max)}. Kosongkan untuk memakai harga default dari aturan harga.`
                "
            >
                <template #default="{ describedBy, invalid }">
                    <input
                        id="showtime-price"
                        v-model="form.price_per_seat"
                        type="number"
                        inputmode="numeric"
                        :min="options.price_min"
                        :max="options.price_max"
                        step="1"
                        :placeholder="
                            defaultPrice !== null
                                ? `Otomatis ${formatRupiah(defaultPrice)}`
                                : 'Masukkan harga dalam rupiah'
                        "
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground tabular-nums placeholder:text-muted-foreground focus:border-primary"
                    />
                </template>
            </FormField>

            <div class="flex flex-wrap items-center justify-end gap-3 pt-2">
                <Link
                    :href="showtimesIndex()"
                    class="inline-flex min-h-11 items-center justify-center rounded-lg border border-border/60 bg-background px-4 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
                >
                    Batal
                </Link>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="inline-flex min-h-11 items-center justify-center rounded-lg bg-primary px-5 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)] disabled:opacity-50"
                >
                    {{
                        form.processing
                            ? 'Menyimpan...'
                            : isEditing
                              ? 'Simpan Perubahan'
                              : 'Simpan Jadwal'
                    }}
                </button>
            </div>
        </form>
    </div>
</template>
