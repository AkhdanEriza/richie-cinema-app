<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { AlertTriangle, ArrowLeft, Info } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import FormField from '@/components/admin/FormField.vue';
import {
    index as staffIndex,
    show as staffShow,
    store as staffStore,
    update as staffUpdate,
} from '@/routes/admin/staff';
import type {
    AdminCinemaOption,
    AdminPageContext,
    AdminStaffItem,
    AdminStaffRole,
} from '@/types/admin';

const props = defineProps<{
    staff: AdminStaffItem | null;
    cinemas: AdminCinemaOption[];
    can_change_role?: boolean;
    admin: AdminPageContext;
}>();

const isEditing = computed(() => props.staff !== null);
const canChangeRole = computed(
    () => !isEditing.value || Boolean(props.can_change_role),
);
const staleConflict = ref(false);

const form = useForm({
    name: props.staff?.name ?? '',
    email: props.staff?.email ?? '',
    role: (props.staff?.role ?? 'cinema_admin') as AdminStaffRole,
    cinema: props.staff?.cinema?.slug ?? props.cinemas[0]?.slug ?? '',
    updated_at: props.staff?.updated_at ?? '',
});

const needsCinema = computed(() => form.role !== 'super_admin');

function beforeUnloadHandler(event: BeforeUnloadEvent): void {
    if (form.isDirty && !form.processing) {
        event.preventDefault();
        event.returnValue = '';
    }
}

let removeBeforeNavigateListener: (() => void) | null = null;
let allowNextNavigate = false;

onMounted(() => {
    window.addEventListener('beforeunload', beforeUnloadHandler);
    removeBeforeNavigateListener = router.on('before', () => {
        if (allowNextNavigate) {
            allowNextNavigate = false;

            return true;
        }
        if (form.isDirty && !form.processing) {
            return window.confirm(
                'Ada perubahan yang belum disimpan. Yakin ingin meninggalkan halaman ini?',
            );
        }

        return true;
    });
});

onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', beforeUnloadHandler);
    removeBeforeNavigateListener?.();
});

function reloadPage(): void {
    allowNextNavigate = true;
    router.visit(window.location.href, { preserveState: false });
}

function submit(): void {
    staleConflict.value = false;
    const action =
        isEditing.value && props.staff
            ? staffUpdate(props.staff.ulid)
            : staffStore();

    form.transform((data) => ({
        ...data,
        cinema: data.role === 'super_admin' ? null : data.cinema,
    })).submit(action, {
        preserveScroll: true,
        onBefore: () => {
            allowNextNavigate = true;
        },
        onHttpException: (response: { status: number }) => {
            allowNextNavigate = false;
            if (response.status === 409) {
                staleConflict.value = true;

                return false;
            }

            return true;
        },
        onError: () => {
            allowNextNavigate = false;
        },
    });
}
</script>

<template>
    <Head :title="isEditing ? 'Ubah Akun Staf' : 'Undang Staf Baru'" />

    <div class="mx-auto max-w-2xl space-y-5">
        <Link
            :href="isEditing && staff ? staffShow(staff.ulid) : staffIndex()"
            class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
        >
            <ArrowLeft class="size-4" aria-hidden="true" />
            <span>{{
                isEditing ? 'Kembali ke Detail Staf' : 'Kembali ke Daftar Staf'
            }}</span>
        </Link>

        <div>
            <h1
                class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
            >
                {{ isEditing ? 'Ubah Akun Staf' : 'Undang Staf Baru' }}
            </h1>
            <p class="mt-1 text-sm text-muted-foreground">
                <template v-if="isEditing">
                    Perubahan peran atau penugasan bioskop meminta konfirmasi
                    ulang password dan mengakhiri sesi aktif staf.
                </template>
                <template v-else>
                    Akun dibuat tanpa password. Staf akan menerima tautan
                    undangan bertanda tangan yang berlaku 24 jam untuk mengatur
                    password sendiri.
                </template>
            </p>
        </div>

        <div
            v-if="staleConflict"
            role="alert"
            class="flex flex-col gap-3 rounded-xl border border-[var(--danger)]/40 bg-[var(--danger-bg)] p-4 text-sm text-[var(--danger-text)] sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="flex items-start gap-2">
                <AlertTriangle
                    class="mt-0.5 size-4 shrink-0"
                    aria-hidden="true"
                />
                <p>Data telah diubah pengguna lain, muat ulang halaman.</p>
            </div>
            <button
                type="button"
                class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-lg border border-[var(--danger)]/50 bg-background px-3 text-sm font-semibold text-[var(--danger-text)]"
                @click="reloadPage"
            >
                Muat Ulang Halaman
            </button>
        </div>

        <form
            class="space-y-5 rounded-2xl border border-border/40 bg-background p-5 sm:p-6"
            @submit.prevent="submit"
        >
            <FormField
                id="staff-name"
                label="Nama lengkap"
                required
                :error="form.errors.name"
            >
                <input
                    id="staff-name"
                    v-model="form.name"
                    type="text"
                    required
                    maxlength="120"
                    :aria-invalid="Boolean(form.errors.name)"
                    class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground focus:border-primary"
                />
            </FormField>

            <FormField
                v-if="!isEditing"
                id="staff-email"
                label="Alamat email"
                required
                :error="form.errors.email"
            >
                <input
                    id="staff-email"
                    v-model="form.email"
                    type="email"
                    required
                    maxlength="255"
                    placeholder="nama@domain.com"
                    :aria-invalid="Boolean(form.errors.email)"
                    class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-primary"
                />
            </FormField>

            <div
                v-else-if="staff"
                class="rounded-xl border border-border/40 bg-[var(--surface)] px-4 py-3 text-sm"
            >
                <p class="text-xs font-semibold text-muted-foreground">Email</p>
                <p class="mt-0.5 font-medium text-foreground">
                    {{ staff.email }}
                </p>
            </div>

            <FormField
                id="staff-role"
                label="Peran"
                required
                :error="form.errors.role"
                :hint="
                    !canChangeRole
                        ? 'Peran Super Admin terakhir tidak dapat diturunkan.'
                        : undefined
                "
            >
                <select
                    id="staff-role"
                    v-model="form.role"
                    :disabled="!canChangeRole"
                    :aria-invalid="Boolean(form.errors.role)"
                    class="min-h-11 w-full rounded-lg border border-border/60 bg-background px-3 text-sm text-foreground focus:border-primary disabled:opacity-60"
                >
                    <option v-if="isEditing" value="super_admin">
                        Super Admin
                    </option>
                    <option value="cinema_admin">Admin Bioskop</option>
                    <option value="validator">Petugas Validasi</option>
                </select>
            </FormField>

            <FormField
                v-if="needsCinema"
                id="staff-cinema"
                label="Bioskop penugasan"
                required
                :error="form.errors.cinema"
            >
                <select
                    id="staff-cinema"
                    v-model="form.cinema"
                    required
                    :aria-invalid="Boolean(form.errors.cinema)"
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
            </FormField>

            <div
                class="flex items-start gap-2.5 rounded-xl border border-border/40 bg-[var(--info-bg)] p-3.5 text-xs text-[var(--info-text)]"
            >
                <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                <p>
                    <template v-if="isEditing">
                        Mengubah peran atau bioskop akan meminta konfirmasi
                        ulang password, mencatat <code>auth.role_changed</code>,
                        dan mengeluarkan pengguna dari sesi aktifnya.
                    </template>
                    <template v-else>
                        Admin Bioskop baru wajib menyiapkan autentikasi dua
                        faktor (2FA) saat pertama kali masuk sebelum mengakses
                        panel admin.
                    </template>
                </p>
            </div>

            <div
                class="flex flex-col-reverse gap-2 border-t border-border/30 pt-4 sm:flex-row sm:justify-end"
            >
                <Link
                    :href="
                        isEditing && staff
                            ? staffShow(staff.ulid)
                            : staffIndex()
                    "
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
                              : 'Buat & Kirim Undangan'
                    }}
                </button>
            </div>
        </form>
    </div>
</template>
