<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { AlertCircle, ArrowLeft, Grid2x2, RefreshCw } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import FormField from '@/components/admin/FormField.vue';
import { formatStudioType } from '@/composables/useFormatters';
import {
    index as studiosIndex,
    store as studiosStore,
    update as studiosUpdate,
} from '@/routes/admin/studios';
import { edit as studioLayoutEdit } from '@/routes/admin/studios/layout';
import type {
    AdminCinemaOption,
    AdminPageContext,
    AdminStudioItem,
} from '@/types/admin';
import type { StudioType } from '@/types/catalog';

const props = defineProps<{
    studio: AdminStudioItem | null;
    cinemas: AdminCinemaOption[];
    studio_types: StudioType[];
    admin: AdminPageContext;
}>();

const isEditing = computed(() => props.studio !== null);
const showCinemaSelect = computed(
    () => !isEditing.value && props.cinemas.length > 1,
);
const typeLocked = computed(
    () => isEditing.value && (props.studio?.showtimes_count ?? 0) > 0,
);
const pageTitle = computed(() =>
    isEditing.value ? 'Ubah Studio' : 'Tambah Studio',
);

const conflictMessage = ref<string | null>(null);
const submitting = ref(false);

const form = useForm({
    cinema: props.studio?.cinema?.slug ?? props.cinemas[0]?.slug ?? '',
    name: props.studio?.name ?? '',
    type: (props.studio?.type ?? 'regular') as StudioType,
    grid_rows: props.studio?.grid_rows ?? 8,
    grid_cols: props.studio?.grid_cols ?? 12,
    updated_at: props.studio?.updated_at ?? '',
});

const errorEntries = computed(() => Object.entries(form.errors));

function submit(): void {
    conflictMessage.value = null;
    submitting.value = true;

    const target = props.studio
        ? studiosUpdate(props.studio.ulid)
        : studiosStore();

    form.submit(target, {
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
});
</script>

<template>
    <Head :title="pageTitle" />

    <div class="mx-auto w-full max-w-2xl space-y-6">
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
        >
            <div class="space-y-2">
                <Link
                    :href="studiosIndex()"
                    class="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft class="size-4" aria-hidden="true" />
                    <span>Kembali ke Daftar Studio</span>
                </Link>

                <h1
                    class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                >
                    {{ pageTitle }}
                </h1>
                <p v-if="studio?.cinema" class="text-sm text-muted-foreground">
                    Bioskop: <strong>{{ studio.cinema.name }}</strong>
                </p>
            </div>

            <Link
                v-if="studio"
                :href="studioLayoutEdit(studio.ulid)"
                class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-lg border border-border/60 bg-background px-4 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
            >
                <Grid2x2 class="size-4" aria-hidden="true" />
                <span>Atur Tata Letak Kursi</span>
            </Link>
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
                v-if="showCinemaSelect"
                id="studio-cinema"
                label="Bioskop"
                :error="form.errors.cinema"
                required
            >
                <template #default="{ describedBy, invalid }">
                    <select
                        id="studio-cinema"
                        v-model="form.cinema"
                        required
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground focus:border-primary"
                    >
                        <option
                            v-for="cinema in cinemas"
                            :key="cinema.slug"
                            :value="cinema.slug"
                        >
                            {{ cinema.name }}
                        </option>
                    </select>
                </template>
            </FormField>

            <div
                v-else-if="!isEditing && cinemas.length === 1"
                class="space-y-1"
            >
                <p class="text-sm font-semibold text-foreground">Bioskop</p>
                <p
                    class="rounded-lg border border-border/40 bg-[var(--surface)] px-3 py-2.5 text-sm text-muted-foreground"
                >
                    {{ cinemas[0].name }}
                </p>
            </div>

            <FormField
                id="studio-name"
                label="Nama Studio"
                :error="form.errors.name"
                hint="Unik di dalam bioskop ini, maksimal 60 karakter."
                required
            >
                <template #default="{ describedBy, invalid }">
                    <input
                        id="studio-name"
                        v-model="form.name"
                        type="text"
                        maxlength="60"
                        required
                        placeholder="Studio 1"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary"
                    />
                </template>
            </FormField>

            <FormField
                id="studio-type"
                label="Tipe Studio"
                :error="form.errors.type"
                :hint="
                    typeLocked
                        ? 'Tipe dikunci karena studio sudah memiliki riwayat jadwal.'
                        : undefined
                "
                required
            >
                <template #default="{ describedBy, invalid }">
                    <select
                        id="studio-type"
                        v-model="form.type"
                        :disabled="typeLocked"
                        required
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground focus:border-primary disabled:cursor-not-allowed disabled:bg-[var(--surface)] disabled:text-muted-foreground"
                    >
                        <option
                            v-for="studioType in studio_types"
                            :key="studioType"
                            :value="studioType"
                        >
                            {{ formatStudioType(studioType) }}
                        </option>
                    </select>
                </template>
            </FormField>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <FormField
                    id="studio-grid-rows"
                    label="Jumlah Baris Grid"
                    :error="form.errors.grid_rows"
                    hint="1 sampai 30 baris."
                    required
                >
                    <template #default="{ describedBy, invalid }">
                        <input
                            id="studio-grid-rows"
                            v-model.number="form.grid_rows"
                            type="number"
                            inputmode="numeric"
                            min="1"
                            max="30"
                            step="1"
                            required
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid"
                            class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground tabular-nums focus:border-primary"
                        />
                    </template>
                </FormField>

                <FormField
                    id="studio-grid-cols"
                    label="Jumlah Kolom Grid"
                    :error="form.errors.grid_cols"
                    hint="1 sampai 40 kolom."
                    required
                >
                    <template #default="{ describedBy, invalid }">
                        <input
                            id="studio-grid-cols"
                            v-model.number="form.grid_cols"
                            type="number"
                            inputmode="numeric"
                            min="1"
                            max="40"
                            step="1"
                            required
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid"
                            class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground tabular-nums focus:border-primary"
                        />
                    </template>
                </FormField>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-3 pt-2">
                <Link
                    :href="studiosIndex()"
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
                              : 'Simpan Studio'
                    }}
                </button>
            </div>
        </form>
    </div>
</template>
