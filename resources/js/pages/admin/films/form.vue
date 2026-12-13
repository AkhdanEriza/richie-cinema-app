<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { AlertCircle, ArrowLeft, Check, RefreshCw } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import FormField from '@/components/admin/FormField.vue';
import {
    index as filmsIndex,
    store as filmsStore,
    update as filmsUpdate,
} from '@/routes/admin/films';
import type {
    AdminFilmDetail,
    AdminFilmFormOptions,
    AdminPageContext,
} from '@/types/admin';

const props = defineProps<{
    film: AdminFilmDetail | null;
    options: AdminFilmFormOptions;
    admin: AdminPageContext;
}>();

const isEditing = computed(() => props.film !== null);
const pageTitle = computed(() =>
    isEditing.value ? 'Ubah Film' : 'Tambah Film',
);

const form = useForm({
    title: props.film?.title ?? '',
    synopsis: props.film?.synopsis ?? '',
    duration_minutes: props.film?.duration_minutes ?? 110,
    age_rating: props.film?.age_rating ?? props.options.age_ratings[0] ?? '13+',
    release_date: props.film?.release_date ?? '',
    genres: props.film
        ? props.film.genres.map((g) => g.slug)
        : ([] as string[]),
    poster: props.film?.poster ?? props.options.posters[0]?.file ?? '',
    trailer_url: props.film?.trailer_url ?? '',
    updated_at: props.film?.updated_at ?? '',
});

const conflictMessage = ref<string | null>(null);
const submitting = ref(false);

const errorEntries = computed(() => Object.entries(form.errors));

function toggleGenre(slug: string): void {
    const exists = form.genres.includes(slug);
    if (exists) {
        form.genres = form.genres.filter((item) => item !== slug);

        return;
    }

    if (form.genres.length < 5) {
        form.genres = [...form.genres, slug];
    }
}

function submit(): void {
    conflictMessage.value = null;
    submitting.value = true;

    const target = props.film ? filmsUpdate(props.film.slug) : filmsStore();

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

    <div class="mx-auto w-full max-w-3xl space-y-6">
        <div class="space-y-2">
            <Link
                :href="filmsIndex()"
                class="inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft class="size-4" aria-hidden="true" />
                <span>Kembali ke Daftar Film</span>
            </Link>

            <h1
                class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
            >
                {{ pageTitle }}
            </h1>
            <p v-if="film" class="text-sm text-muted-foreground">
                Slug URL:
                <code
                    class="rounded bg-[var(--surface)] px-1.5 py-0.5 text-xs"
                    >{{ film.slug }}</code
                >
                (tetap dan tidak berubah setelah dibuat).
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
            class="space-y-6 rounded-2xl border border-border/40 bg-background p-5 sm:p-6"
            @submit.prevent="submit"
        >
            <FormField
                id="film-title"
                label="Judul Film"
                :error="form.errors.title"
                hint="Maksimal 200 karakter."
                required
            >
                <template #default="{ describedBy, invalid }">
                    <input
                        id="film-title"
                        v-model="form.title"
                        type="text"
                        maxlength="200"
                        required
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground focus:border-primary"
                    />
                </template>
            </FormField>

            <FormField
                id="film-synopsis"
                label="Sinopsis"
                :error="form.errors.synopsis"
                hint="Teks biasa maksimal 5.000 karakter."
                required
            >
                <template #default="{ describedBy, invalid }">
                    <textarea
                        id="film-synopsis"
                        v-model="form.synopsis"
                        rows="4"
                        maxlength="5000"
                        required
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        class="w-full rounded-lg border border-border/60 bg-background p-3 text-sm text-foreground focus:border-primary"
                    />
                </template>
            </FormField>

            <div class="grid gap-4 sm:grid-cols-3">
                <FormField
                    id="film-duration"
                    label="Durasi (menit)"
                    :error="form.errors.duration_minutes"
                    hint="1 sampai 240 menit (maks 150 untuk generator jadwal)."
                    required
                >
                    <template #default="{ describedBy, invalid }">
                        <input
                            id="film-duration"
                            v-model.number="form.duration_minutes"
                            type="number"
                            min="1"
                            max="240"
                            required
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid"
                            class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground tabular-nums focus:border-primary"
                        />
                    </template>
                </FormField>

                <FormField
                    id="film-age-rating"
                    label="Rating Usia"
                    :error="form.errors.age_rating"
                    required
                >
                    <template #default="{ describedBy, invalid }">
                        <select
                            id="film-age-rating"
                            v-model="form.age_rating"
                            required
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid"
                            class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground focus:border-primary"
                        >
                            <option
                                v-for="rating in options.age_ratings"
                                :key="rating"
                                :value="rating"
                            >
                                {{
                                    rating === 'SU' ? 'SU (Semua Umur)' : rating
                                }}
                            </option>
                        </select>
                    </template>
                </FormField>

                <FormField
                    id="film-release-date"
                    label="Tanggal Rilis"
                    :error="form.errors.release_date"
                    required
                >
                    <template #default="{ describedBy, invalid }">
                        <input
                            id="film-release-date"
                            v-model="form.release_date"
                            type="date"
                            required
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid"
                            class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground tabular-nums focus:border-primary"
                        />
                    </template>
                </FormField>
            </div>

            <fieldset class="space-y-2">
                <legend class="text-sm font-semibold text-foreground">
                    Genre <span class="text-[var(--danger)]">*</span>
                </legend>
                <p class="text-xs text-muted-foreground">
                    Pilih 1 sampai 5 genre ({{ form.genres.length }} dipilih).
                </p>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    <label
                        v-for="genre in options.genres"
                        :key="genre.slug"
                        :class="[
                            'flex min-h-11 cursor-pointer items-center gap-2.5 rounded-lg border px-3 text-sm font-medium transition-colors',
                            form.genres.includes(genre.slug)
                                ? 'border-primary bg-[var(--primary-soft-bg)] text-[var(--primary-soft-text)]'
                                : 'border-border/50 bg-background text-foreground hover:bg-[var(--surface)]',
                        ]"
                    >
                        <input
                            type="checkbox"
                            :checked="form.genres.includes(genre.slug)"
                            :disabled="
                                !form.genres.includes(genre.slug) &&
                                form.genres.length >= 5
                            "
                            class="size-4 accent-[var(--primary)]"
                            @change="toggleGenre(genre.slug)"
                        />
                        <span>{{ genre.name }}</span>
                    </label>
                </div>
                <p
                    v-if="form.errors.genres"
                    role="alert"
                    class="text-sm font-medium text-[var(--danger)]"
                >
                    {{ form.errors.genres }}
                </p>
            </fieldset>

            <fieldset class="space-y-2">
                <legend class="text-sm font-semibold text-foreground">
                    Poster Lokal <span class="text-[var(--danger)]">*</span>
                </legend>
                <p class="text-xs text-muted-foreground">
                    Pilih salah satu ilustrasi poster dari pustaka lokal.
                </p>
                <div
                    class="grid grid-cols-3 gap-3 sm:grid-cols-4 md:grid-cols-6"
                >
                    <button
                        v-for="posterOption in options.posters"
                        :key="posterOption.file"
                        type="button"
                        :aria-pressed="form.poster === posterOption.file"
                        :class="[
                            'relative overflow-hidden rounded-xl border-2 p-1 text-left transition-colors',
                            form.poster === posterOption.file
                                ? 'border-primary bg-[var(--primary-soft-bg)]'
                                : 'border-border/40 bg-background hover:border-primary/50',
                        ]"
                        @click="form.poster = posterOption.file"
                    >
                        <img
                            :src="posterOption.url"
                            :alt="posterOption.file"
                            width="96"
                            height="144"
                            class="aspect-[2/3] w-full rounded-lg object-cover"
                        />
                        <span
                            v-if="form.poster === posterOption.file"
                            class="absolute top-2 right-2 flex size-6 items-center justify-center rounded-full bg-primary text-white"
                            aria-hidden="true"
                        >
                            <Check class="size-3.5" />
                        </span>
                        <span class="sr-only">{{ posterOption.file }}</span>
                    </button>
                </div>
                <p
                    v-if="form.errors.poster"
                    role="alert"
                    class="text-sm font-medium text-[var(--danger)]"
                >
                    {{ form.errors.poster }}
                </p>
            </fieldset>

            <FormField
                id="film-trailer-url"
                label="Tautan Trailer (Opsional)"
                :error="form.errors.trailer_url"
                hint="Hanya HTTPS dari youtube.com, youtu.be, atau vimeo.com."
            >
                <template #default="{ describedBy, invalid }">
                    <input
                        id="film-trailer-url"
                        v-model="form.trailer_url"
                        type="url"
                        maxlength="255"
                        placeholder="https://www.youtube.com/watch?v=..."
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid"
                        class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary"
                    />
                </template>
            </FormField>

            <div class="flex flex-wrap items-center justify-end gap-3 pt-2">
                <Link
                    :href="filmsIndex()"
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
                              : 'Simpan Film'
                    }}
                </button>
            </div>
        </form>
    </div>
</template>
