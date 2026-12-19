<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    KeyRound,
    Lock,
    Mail,
    Pencil,
    Send,
    ShieldCheck,
    ShieldOff,
    Unlock,
} from '@lucide/vue';
import { ref } from 'vue';
import AccountLockDialog from '@/components/admin/AccountLockDialog.vue';
import ConfirmDialog from '@/components/admin/ConfirmDialog.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import { formatDateTimeWib } from '@/composables/useFormatters';
import {
    edit as staffEdit,
    index as staffIndex,
    invitation as staffResendInvitation,
    lock as staffLock,
    reset2fa as staffReset2fa,
    unlock as staffUnlock,
} from '@/routes/admin/staff';
import type {
    AdminPageContext,
    AdminStaffItem,
    AdminStaffPermissions,
} from '@/types/admin';

const props = defineProps<{
    staff: AdminStaffItem;
    permissions: AdminStaffPermissions;
    admin: AdminPageContext;
}>();

const lockDialogOpen = ref(false);
const resendDialogOpen = ref(false);
const reset2faDialogOpen = ref(false);
const actionProcessing = ref(false);

function submitResend(): void {
    actionProcessing.value = true;
    router.post(
        staffResendInvitation(props.staff.ulid),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                actionProcessing.value = false;
                resendDialogOpen.value = false;
            },
        },
    );
}

function submitReset2fa(): void {
    actionProcessing.value = true;
    router.post(
        staffReset2fa(props.staff.ulid),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                actionProcessing.value = false;
                reset2faDialogOpen.value = false;
            },
        },
    );
}
</script>

<template>
    <Head :title="`Detail Staf: ${staff.name}`" />

    <div class="mx-auto max-w-3xl space-y-5">
        <Link
            :href="staffIndex()"
            class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
        >
            <ArrowLeft class="size-4" aria-hidden="true" />
            <span>Kembali ke Daftar Staf</span>
        </Link>

        <div
            class="flex flex-col gap-4 rounded-2xl border border-border/40 bg-background p-5 sm:flex-row sm:items-start sm:justify-between sm:p-6"
        >
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-2">
                    <h1
                        class="text-2xl font-bold tracking-tight text-foreground"
                    >
                        {{ staff.name }}
                    </h1>
                    <StatusBadge
                        v-if="staff.is_locked"
                        variant="deleted"
                        label="Terkunci"
                    />
                    <StatusBadge
                        v-else-if="!staff.has_password"
                        variant="inactive"
                        label="Menunggu Aktivasi"
                    />
                    <StatusBadge v-else variant="active" label="Aktif" />
                </div>

                <p
                    class="flex items-center gap-1.5 text-sm text-muted-foreground"
                >
                    <Mail class="size-4 shrink-0" aria-hidden="true" />
                    <span>{{ staff.email }}</span>
                </p>
            </div>

            <Link
                v-if="permissions.can_edit"
                :href="staffEdit(staff.ulid)"
                class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-lg border border-border/60 bg-background px-4 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
            >
                <Pencil class="size-4" aria-hidden="true" />
                <span>Ubah Data</span>
            </Link>
        </div>

        <dl
            class="grid grid-cols-1 gap-4 rounded-2xl border border-border/40 bg-[var(--surface)] p-5 sm:grid-cols-2 sm:p-6"
        >
            <div>
                <dt class="text-xs font-semibold text-muted-foreground">
                    Peran
                </dt>
                <dd class="mt-1 text-sm font-bold text-foreground">
                    {{ staff.role_label }}
                </dd>
            </div>

            <div>
                <dt class="text-xs font-semibold text-muted-foreground">
                    Penugasan Bioskop
                </dt>
                <dd class="mt-1 text-sm font-bold text-foreground">
                    {{ staff.cinema?.name ?? 'Semua Bioskop' }}
                </dd>
            </div>

            <div>
                <dt class="text-xs font-semibold text-muted-foreground">
                    Status Password
                </dt>
                <dd class="mt-1 text-sm font-medium text-foreground">
                    {{
                        staff.has_password
                            ? 'Sudah diatur'
                            : 'Menunggu aktivasi undangan'
                    }}
                </dd>
            </div>

            <div>
                <dt class="text-xs font-semibold text-muted-foreground">
                    Autentikasi Dua Faktor (2FA)
                </dt>
                <dd class="mt-1">
                    <span
                        v-if="staff.two_factor_enabled"
                        class="inline-flex items-center gap-1.5 text-sm font-semibold text-[var(--success-text)]"
                    >
                        <ShieldCheck class="size-4" aria-hidden="true" />
                        Aktif
                    </span>
                    <span
                        v-else
                        class="inline-flex items-center gap-1.5 text-sm font-medium text-muted-foreground"
                    >
                        <ShieldOff class="size-4" aria-hidden="true" />
                        Belum aktif
                    </span>
                </dd>
            </div>

            <div>
                <dt class="text-xs font-semibold text-muted-foreground">
                    Dibuat pada
                </dt>
                <dd class="mt-1 text-sm text-foreground tabular-nums">
                    {{
                        staff.created_at
                            ? formatDateTimeWib(staff.created_at)
                            : '-'
                    }}
                </dd>
            </div>

            <div v-if="staff.locked_at">
                <dt class="text-xs font-semibold text-[var(--danger-text)]">
                    Dikunci pada
                </dt>
                <dd
                    class="mt-1 text-sm font-semibold text-[var(--danger-text)] tabular-nums"
                >
                    {{ formatDateTimeWib(staff.locked_at) }}
                </dd>
            </div>
        </dl>

        <section
            v-if="
                permissions.can_resend_invitation ||
                permissions.can_reset_two_factor ||
                permissions.can_lock ||
                permissions.can_unlock
            "
            aria-labelledby="staff-actions-heading"
            class="space-y-3 rounded-2xl border border-border/40 bg-background p-5 sm:p-6"
        >
            <h2
                id="staff-actions-heading"
                class="text-base font-bold text-foreground"
            >
                Tindakan Keamanan
            </h2>
            <p class="text-xs text-muted-foreground">
                Aksi sensitif seperti mengunci akun atau mereset 2FA meminta
                konfirmasi ulang password dan tercatat di audit log.
            </p>

            <div class="flex flex-wrap gap-2.5 pt-1">
                <button
                    v-if="permissions.can_resend_invitation"
                    type="button"
                    class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-border/60 bg-background px-4 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
                    @click="resendDialogOpen = true"
                >
                    <Send class="size-4" aria-hidden="true" />
                    <span>Kirim Ulang Undangan</span>
                </button>

                <button
                    v-if="permissions.can_reset_two_factor"
                    type="button"
                    class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-border/60 bg-background px-4 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
                    @click="reset2faDialogOpen = true"
                >
                    <KeyRound class="size-4" aria-hidden="true" />
                    <span>Reset 2FA</span>
                </button>

                <button
                    v-if="permissions.can_lock"
                    type="button"
                    class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-[var(--danger)] px-4 text-sm font-semibold text-white hover:opacity-90"
                    @click="lockDialogOpen = true"
                >
                    <Lock class="size-4" aria-hidden="true" />
                    <span>Kunci Akun</span>
                </button>

                <button
                    v-if="permissions.can_unlock"
                    type="button"
                    class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground hover:bg-[var(--primary-hover)]"
                    @click="lockDialogOpen = true"
                >
                    <Unlock class="size-4" aria-hidden="true" />
                    <span>Buka Kunci Akun</span>
                </button>
            </div>
        </section>

        <AccountLockDialog
            v-if="permissions.can_lock || permissions.can_unlock"
            :open="lockDialogOpen"
            :mode="staff.is_locked ? 'unlock' : 'lock'"
            :account-name="staff.name"
            :submit-url="
                staff.is_locked
                    ? staffUnlock(staff.ulid)
                    : staffLock(staff.ulid)
            "
            @update:open="lockDialogOpen = $event"
        />

        <ConfirmDialog
            :open="resendDialogOpen"
            title="Kirim Ulang Email Undangan?"
            :description="`Tautan undangan baru (berlaku 24 jam) akan dikirim ke ${staff.email}.`"
            confirm-label="Kirim Undangan"
            :processing="actionProcessing"
            @update:open="resendDialogOpen = $event"
            @confirm="submitResend"
        />

        <ConfirmDialog
            :open="reset2faDialogOpen"
            title="Reset Autentikasi Dua Faktor?"
            :description="`Rahasia 2FA milik ${staff.name} akan dihapus dan sesinya diakhiri. Ia wajib menyiapkan 2FA ulang saat masuk berikutnya.`"
            confirm-label="Reset 2FA"
            danger
            :processing="actionProcessing"
            @update:open="reset2faDialogOpen = $event"
            @confirm="submitReset2fa"
        />
    </div>
</template>
