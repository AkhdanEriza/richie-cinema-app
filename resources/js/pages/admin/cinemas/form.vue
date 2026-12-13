<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { AlertCircle, ArrowLeft, RefreshCw } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import FormField from '@/components/admin/FormField.vue';
import {
    index as cinemasIndex,
    store as cinemasStore,
    update as cinemasUpdate,
} from '@/routes/admin/cinemas';
import type { AdminCinemaItem, AdminPageContext } from '@/types/admin';

const props = defineProps<{
    cinema: AdminCinemaItem | null;
    admin: AdminPageContext;
}>();

const isEditing = computed(() => props.cinema !== null);
const canEditCity = computed(
    () => !isEditing.value || props.admin.can_manage_cinemas,
);
const pageTitle = computed(() =>
    isEditing.value ? 'Ubah Bioskop' : 'Tambah Bioskop',
);

const slugManuallyEdited = ref(false);
const conflictMessage = ref<string | null>(null);
const submitting = ref(false);

const form = useForm({
    slug: props.cinema?.slug ?? '',
    name: props.cinema?.name ?? '',
    city: props.cinema?.city ?? '',
    address: props.cinema?.address ?? '',
    phone: props.cinema?.phone ?? '',
    updated_at: props.cinema?.updated_at ?? '',
});

const errorEntries = computed(() => Object.entries(form.errors));

function toSlug(value: string): string {
    return value
        .toLowerCase()
        .trim()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 100);
}

watch(
    () => form.name,
    (nextName) => {
        if (!isEditing.value && !slugManuallyEdited.value) {
            form.slug = toSlug(nextName);
        }
    },
);

function onSlugInput(event: Event): void {
    slugManuallyEdited.value = true;
    form.slug = (event.target as HTMLInputElement).value;
}

function submit(): void {
    conflictMessage.value = null;
    submitting.value = true;

    const target = props.cinema
        ? cinemasUpdate(props.cinema.slug)
        : cinemasStore();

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
        <div class="space-y-2">
            <Link
                :href="cinemasIndex()"
                class="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft class="size-4" aria-hidden="true" />
                <span>Kembali ke Daftar Bioskop</span>
            </Link>

            <h1
                class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
            >
                {{ pageTitle }}
            </h1>
            <p v-if="cinema" class="text-sm text-muted-foreground">
                Slug URL:
                <code
                    class="rounded bg-[var(--surface)] px-1.5 py-0.5 text-xs"
                    >{{ cinema.slug }}</code
                >
                (tetap dan tidak dapat diubah).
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
                id="cinema-name"
                label="Nama Bioskop"
                :error="form.errors.name"
                hint="Maksimal 120 karakter."
                required
            >
                <template #default="{ describedBy, invalid }">
                    <input
                        id="cinema-name"
                        v-model="form.name"
                        type="text"
                        maxlength="120"
                        required
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground focus:border-primary"
                    />
                </template>
            </FormField>

            <FormField
                v-if="!isEditing"
                id="cinema-slug"
                label="Slug URL"
                :error="form.errors.slug"
                hint="Huruf kecil, angka, dan tanda hubung. Tidak bisa diubah setelah dibuat."
                required
            >
                <template #default="{ describedBy, invalid }">
                    <input
                        id="cinema-slug"
                        :value="form.slug"
                        type="text"
                        maxlength="100"
                        required
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground focus:border-primary"
                        @input="onSlugInput"
                    />
                </template>
            </FormField>

            <FormField
                v-if="canEditCity"
                id="cinema-city"
                label="Kota"
                :error="form.errors.city"
                required
            >
                <template #default="{ describedBy, invalid }">
                    <input
                        id="cinema-city"
                        v-model="form.city"
                        type="text"
                        maxlength="80"
                        required
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground focus:border-primary"
                    />
                </template>
            </FormField>

            <div v-else-if="cinema" class="space-y-1">
                <p class="text-sm font-semibold text-foreground">Kota</p>
                <p
                    class="rounded-lg border border-border/40 bg-[var(--surface)] px-3 py-2.5 text-sm text-muted-foreground"
                >
                    {{ cinema.city }} (hanya dapat diubah oleh Super Admin)
                </p>
            </div>

            <FormField
                id="cinema-address"
                label="Alamat Lengkap"
                :error="form.errors.address"
                required
            >
                <template #default="{ describedBy, invalid }">
                    <textarea
                        id="cinema-address"
                        v-model="form.address"
                        rows="3"
                        maxlength="255"
                        required
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        class="w-full rounded-lg border border-border/60 bg-background p-3 text-sm text-foreground focus:border-primary"
                    />
                </template>
            </FormField>

            <FormField
                id="cinema-phone"
                label="Nomor Telepon (Opsional)"
                :error="form.errors.phone"
                hint="Angka, spasi, tanda hubung, dan awalan + (6 sampai 30 karakter)."
            >
                <template #default="{ describedBy, invalid }">
                    <input
                        id="cinema-phone"
                        v-model="form.phone"
                        type="tel"
                        maxlength="30"
                        placeholder="+62 21 5551234"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground tabular-nums placeholder:text-muted-foreground focus:border-primary"
                    />
                </template>
            </FormField>

            <div class="flex flex-wrap items-center justify-end gap-3 pt-2">
                <Link
                    :href="cinemasIndex()"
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
                              : 'Simpan Bioskop'
                    }}
                </button>
            </div>
        </form>
    </div>
</template>
