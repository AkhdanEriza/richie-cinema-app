<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CheckCircle2,
    Clock,
    Info,
    Lock,
    Mail,
    Unlock,
} from '@lucide/vue';
import { ref } from 'vue';
import AccountLockDialog from '@/components/admin/AccountLockDialog.vue';
import StatusBadge from '@/components/admin/StatusBadge.vue';
import { formatDateTimeWib } from '@/composables/useFormatters';
import {
    index as customersIndex,
    lock as customersLock,
    unlock as customersUnlock,
} from '@/routes/admin/customers';
import type {
    AdminCustomerBookingSummary,
    AdminCustomerItem,
    AdminCustomerPermissions,
    AdminPageContext,
} from '@/types/admin';

defineProps<{
    customer: AdminCustomerItem;
    booking_summary: AdminCustomerBookingSummary;
    permissions: AdminCustomerPermissions;
    admin: AdminPageContext;
}>();

const lockDialogOpen = ref(false);
</script>

<template>
    <Head :title="`Detail Customer: ${customer.name}`" />

    <div class="mx-auto max-w-3xl space-y-5">
        <Link
            :href="customersIndex()"
            class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
        >
            <ArrowLeft class="size-4" aria-hidden="true" />
            <span>Kembali ke Daftar Customer</span>
        </Link>

        <div
            class="flex flex-col gap-4 rounded-2xl border border-border/40 bg-background p-5 sm:flex-row sm:items-start sm:justify-between sm:p-6"
        >
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-2">
                    <h1
                        class="text-2xl font-bold tracking-tight text-foreground"
                    >
                        {{ customer.name }}
                    </h1>
                    <StatusBadge
                        :variant="customer.is_locked ? 'deleted' : 'active'"
                        :label="customer.is_locked ? 'Terkunci' : 'Aktif'"
                    />
                </div>
                <p
                    class="flex items-center gap-1.5 text-sm text-muted-foreground"
                >
                    <Mail class="size-4 shrink-0" aria-hidden="true" />
                    <span>{{ customer.email }}</span>
                </p>
            </div>

            <button
                v-if="permissions.can_lock"
                type="button"
                class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-lg bg-[var(--danger)] px-4 text-sm font-semibold text-white hover:opacity-90"
                @click="lockDialogOpen = true"
            >
                <Lock class="size-4" aria-hidden="true" />
                <span>Kunci Akun</span>
            </button>
            <button
                v-else-if="permissions.can_unlock"
                type="button"
                class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground hover:bg-[var(--primary-hover)]"
                @click="lockDialogOpen = true"
            >
                <Unlock class="size-4" aria-hidden="true" />
                <span>Buka Kunci Akun</span>
            </button>
        </div>

        <div
            class="flex items-start gap-2.5 rounded-xl border border-border/40 bg-[var(--info-bg)] p-3.5 text-xs text-[var(--info-text)]"
        >
            <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <p>
                Data profil pelanggan hanya dapat dibaca dari panel admin.
                Pembukaan halaman ini sudah dicatat pada audit log sebagai
                <code>data.customer_viewed</code>.
            </p>
        </div>

        <dl
            class="grid grid-cols-1 gap-4 rounded-2xl border border-border/40 bg-[var(--surface)] p-5 sm:grid-cols-2 sm:p-6"
        >
            <div>
                <dt class="text-xs font-semibold text-muted-foreground">
                    Status Verifikasi Email
                </dt>
                <dd class="mt-1">
                    <span
                        v-if="customer.is_verified"
                        class="inline-flex items-center gap-1.5 text-sm font-semibold text-[var(--success-text)]"
                    >
                        <CheckCircle2 class="size-4" aria-hidden="true" />
                        Terverifikasi
                    </span>
                    <span
                        v-else
                        class="inline-flex items-center gap-1.5 text-sm font-medium text-muted-foreground"
                    >
                        <Clock class="size-4" aria-hidden="true" />
                        Belum terverifikasi
                    </span>
                </dd>
            </div>

            <div>
                <dt class="text-xs font-semibold text-muted-foreground">
                    Tanggal Daftar
                </dt>
                <dd class="mt-1 text-sm text-foreground tabular-nums">
                    {{
                        customer.created_at
                            ? formatDateTimeWib(customer.created_at)
                            : '-'
                    }}
                </dd>
            </div>

            <div v-if="customer.email_verified_at">
                <dt class="text-xs font-semibold text-muted-foreground">
                    Diverifikasi pada
                </dt>
                <dd class="mt-1 text-sm text-foreground tabular-nums">
                    {{ formatDateTimeWib(customer.email_verified_at) }}
                </dd>
            </div>

            <div v-if="customer.locked_at">
                <dt class="text-xs font-semibold text-[var(--danger-text)]">
                    Dikunci pada
                </dt>
                <dd
                    class="mt-1 text-sm font-semibold text-[var(--danger-text)] tabular-nums"
                >
                    {{ formatDateTimeWib(customer.locked_at) }}
                </dd>
            </div>
        </dl>

        <section
            aria-labelledby="customer-booking-summary-heading"
            class="space-y-3 rounded-2xl border border-border/40 bg-background p-5 sm:p-6"
        >
            <h2
                id="customer-booking-summary-heading"
                class="text-base font-bold text-foreground"
            >
                Ringkasan Pesanan
            </h2>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <caption class="sr-only">
                        Jumlah pesanan pelanggan berdasarkan status
                    </caption>
                    <tbody class="divide-y divide-border/30">
                        <tr>
                            <th
                                scope="row"
                                class="py-2.5 font-medium text-muted-foreground"
                            >
                                Total pesanan
                            </th>
                            <td
                                class="py-2.5 text-right font-bold text-foreground tabular-nums"
                            >
                                {{ booking_summary.total }}
                            </td>
                        </tr>
                        <tr>
                            <th
                                scope="row"
                                class="py-2.5 font-medium text-muted-foreground"
                            >
                                Lunas
                            </th>
                            <td
                                class="py-2.5 text-right font-semibold text-[var(--success-text)] tabular-nums"
                            >
                                {{ booking_summary.paid }}
                            </td>
                        </tr>
                        <tr>
                            <th
                                scope="row"
                                class="py-2.5 font-medium text-muted-foreground"
                            >
                                Menunggu pembayaran
                            </th>
                            <td
                                class="py-2.5 text-right font-semibold text-[var(--warning-text)] tabular-nums"
                            >
                                {{ booking_summary.pending_payment }}
                            </td>
                        </tr>
                        <tr>
                            <th
                                scope="row"
                                class="py-2.5 font-medium text-muted-foreground"
                            >
                                Kedaluwarsa
                            </th>
                            <td
                                class="py-2.5 text-right font-medium text-foreground tabular-nums"
                            >
                                {{ booking_summary.expired }}
                            </td>
                        </tr>
                        <tr>
                            <th
                                scope="row"
                                class="py-2.5 font-medium text-muted-foreground"
                            >
                                Dibatalkan
                            </th>
                            <td
                                class="py-2.5 text-right font-medium text-foreground tabular-nums"
                            >
                                {{ booking_summary.cancelled }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <AccountLockDialog
            v-if="permissions.can_lock || permissions.can_unlock"
            :open="lockDialogOpen"
            :mode="customer.is_locked ? 'unlock' : 'lock'"
            :account-name="customer.name"
            :submit-url="
                customer.is_locked
                    ? customersUnlock(customer.ulid)
                    : customersLock(customer.ulid)
            "
            @update:open="lockDialogOpen = $event"
        />
    </div>
</template>
