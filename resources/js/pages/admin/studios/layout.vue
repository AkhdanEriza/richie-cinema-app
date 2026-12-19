<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertCircle,
    ArrowLeft,
    Info,
    RefreshCw,
    Settings2,
} from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import SeatLayoutEditor from '@/components/admin/SeatLayoutEditor.vue';
import { formatStudioType } from '@/composables/useFormatters';
import {
    edit as studiosEdit,
    index as studiosIndex,
} from '@/routes/admin/studios';
import { update as studioLayoutUpdate } from '@/routes/admin/studios/layout';
import type {
    AdminPageContext,
    AdminStudioLayoutDetail,
    AdminStudioSeatItem,
} from '@/types/admin';

const props = defineProps<{
    studio: AdminStudioLayoutDetail;
    seats: AdminStudioSeatItem[];
    admin: AdminPageContext;
}>();

const MAX_SEATS = 400;

const conflictMessage = ref<string | null>(null);
const submitting = ref(false);

const form = useForm({
    seats: props.seats.map((seat) => ({ ...seat })),
    updated_at: props.studio.updated_at ?? '',
});

watch(
    () => props.studio.updated_at,
    (nextUpdatedAt, prevUpdatedAt) => {
        if (nextUpdatedAt === prevUpdatedAt) {
            return;
        }
        form.seats = props.seats.map((seat) => ({ ...seat }));
        form.updated_at = nextUpdatedAt ?? '';
        form.defaults();
    },
);

const errorEntries = computed(() => Object.entries(form.errors));
const canSubmit = computed(
    () =>
        !form.processing &&
        form.seats.length > 0 &&
        form.seats.length <= MAX_SEATS,
);

function submit(): void {
    if (!canSubmit.value) {
        return;
    }

    conflictMessage.value = null;
    submitting.value = true;

    form.submit(studioLayoutUpdate(props.studio.ulid), {
        preserveScroll: true,
        onSuccess: () => {
            form.defaults();
        },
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
                'Perubahan tata letak belum disimpan. Tinggalkan halaman ini?',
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
    <Head :title="`Tata Letak Kursi: ${studio.name}`" />

    <div class="space-y-5">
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
                    Tata Letak Kursi: {{ studio.name }}
                </h1>
                <p class="text-sm text-muted-foreground tabular-nums">
                    <span v-if="studio.cinema"
                        >{{ studio.cinema.name }} ·
                    </span>
                    {{ formatStudioType(studio.type) }} · Grid
                    {{ studio.grid_rows }} x {{ studio.grid_cols }}
                </p>
            </div>

            <Link
                :href="studiosEdit(studio.ulid)"
                class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-lg border border-border/60 bg-background px-4 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
            >
                <Settings2 class="size-4" aria-hidden="true" />
                <span>Ubah Info Studio</span>
            </Link>
        </div>

        <div
            v-if="studio.has_upcoming_showtimes"
            role="status"
            class="flex items-start gap-2.5 rounded-xl border border-[var(--warning-text)]/30 bg-[var(--warning-bg)] p-4 text-sm text-[var(--warning-text)]"
        >
            <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <p>
                Studio ini memiliki
                <strong class="tabular-nums">{{
                    studio.upcoming_showtimes_count
                }}</strong>
                jadwal mendatang. Penambahan, penghapusan, atau pemindahan kursi
                dinonaktifkan. Kamu tetap bisa mengaktifkan atau menonaktifkan
                kursi yang tidak memiliki klaim aktif.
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
            <p class="font-bold">Periksa tata letak kursi:</p>
            <ul class="mt-1.5 list-disc space-y-1 pl-5">
                <li v-for="[field, message] in errorEntries" :key="field">
                    {{ message }}
                </li>
            </ul>
        </div>

        <form class="space-y-5" @submit.prevent="submit">
            <SeatLayoutEditor
                v-model="form.seats"
                :grid-rows="studio.grid_rows"
                :grid-cols="studio.grid_cols"
                :structure-locked="studio.has_upcoming_showtimes"
                :max-seats="MAX_SEATS"
            />

            <p
                v-if="form.seats.length === 0"
                class="text-sm font-medium text-[var(--danger-text)]"
            >
                Tambahkan minimal 1 kursi sebelum menyimpan tata letak.
            </p>
            <p
                v-else-if="form.seats.length > MAX_SEATS"
                class="text-sm font-medium text-[var(--danger-text)] tabular-nums"
            >
                Jumlah kursi melebihi batas maksimal {{ MAX_SEATS }} kursi.
            </p>

            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-border/40 bg-[var(--surface)] p-4"
            >
                <p class="text-xs text-muted-foreground">
                    Seluruh perubahan disimpan sekaligus dalam satu transaksi.
                </p>

                <div class="flex flex-wrap items-center gap-3">
                    <Link
                        :href="studiosIndex()"
                        class="inline-flex min-h-11 items-center justify-center rounded-lg border border-border/60 bg-background px-4 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
                    >
                        Kembali
                    </Link>
                    <button
                        type="submit"
                        :disabled="!canSubmit"
                        class="inline-flex min-h-11 items-center justify-center rounded-lg bg-primary px-5 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)] disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {{
                            form.processing
                                ? 'Menyimpan...'
                                : 'Simpan Tata Letak'
                        }}
                    </button>
                </div>
            </div>
        </form>
    </div>
</template>
