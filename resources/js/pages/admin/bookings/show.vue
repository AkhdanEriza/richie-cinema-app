<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    AlertCircle,
    ArrowLeft,
    CheckCheck,
    CheckCircle2,
    Clock,
    CreditCard,
    Hourglass,
    Info,
    LoaderCircle,
    Mail,
    ShieldCheck,
    Ticket,
    User as UserIcon,
    XCircle,
} from '@lucide/vue';
import DateTimeWib from '@/components/DateTimeWib.vue';
import EmptyState from '@/components/EmptyState.vue';
import MoneyText from '@/components/MoneyText.vue';
import {
    formatAgeRating,
    formatPaymentMethod,
    formatStudioType,
} from '@/composables/useFormatters';
import { index as bookingsIndex } from '@/routes/admin/bookings';
import { show as customersShow } from '@/routes/admin/customers';
import type {
    AdminBookingDetail,
    AdminBookingStatus,
    AdminBookingTimelineItem,
    AdminPageContext,
    AdminPaymentStatus,
    AdminTicketStatus,
} from '@/types/admin';

defineProps<{
    booking: AdminBookingDetail;
    can_view_customer: boolean;
    admin: AdminPageContext;
}>();

function formatBookingCode(code: string): string {
    return code.replace(/^(.{4})(.+)$/, '$1 $2');
}

function bookingStatusMeta(status: AdminBookingStatus) {
    switch (status) {
        case 'paid':
            return {
                label: 'Lunas',
                icon: CheckCircle2,
                classes:
                    'border-[var(--success)]/30 bg-[var(--success-bg)] text-[var(--success-text)]',
            };
        case 'expired':
            return {
                label: 'Kedaluwarsa',
                icon: Hourglass,
                classes:
                    'border-border/40 bg-[var(--neutral-bg)] text-[var(--neutral-text)]',
            };
        case 'cancelled':
            return {
                label: 'Dibatalkan',
                icon: XCircle,
                classes:
                    'border-border/40 bg-[var(--neutral-bg)] text-[var(--neutral-text)]',
            };
        default:
            return {
                label: 'Menunggu pembayaran',
                icon: Clock,
                classes:
                    'border-[var(--warning-text)]/30 bg-[var(--warning-bg)] text-[var(--warning-text)]',
            };
    }
}

function paymentStatusMeta(status: AdminPaymentStatus) {
    switch (status) {
        case 'succeeded':
            return {
                label: 'Berhasil',
                icon: CheckCircle2,
                classes:
                    'border-[var(--success)]/30 bg-[var(--success-bg)] text-[var(--success-text)]',
            };
        case 'failed':
            return {
                label: 'Gagal',
                icon: XCircle,
                classes:
                    'border-[var(--danger)]/30 bg-[var(--danger-bg)] text-[var(--danger-text)]',
            };
        case 'expired':
            return {
                label: 'Kedaluwarsa',
                icon: Hourglass,
                classes:
                    'border-border/40 bg-[var(--neutral-bg)] text-[var(--neutral-text)]',
            };
        default:
            return {
                label: 'Diproses',
                icon: LoaderCircle,
                classes:
                    'border-[var(--info-text)]/30 bg-[var(--info-bg)] text-[var(--info-text)]',
            };
    }
}

function ticketStatusMeta(status: AdminTicketStatus) {
    if (status === 'used') {
        return {
            label: 'Sudah dipakai',
            icon: CheckCheck,
            classes:
                'border-border/40 bg-[var(--neutral-bg)] text-[var(--neutral-text)]',
        };
    }

    return {
        label: 'Berlaku',
        icon: Ticket,
        classes:
            'border-[var(--success)]/30 bg-[var(--success-bg)] text-[var(--success-text)]',
    };
}

function timelineToneMeta(tone: AdminBookingTimelineItem['tone']) {
    switch (tone) {
        case 'success':
            return {
                icon: CheckCircle2,
                classes: 'bg-[var(--success-bg)] text-[var(--success-text)]',
            };
        case 'warning':
            return {
                icon: AlertCircle,
                classes: 'bg-[var(--warning-bg)] text-[var(--warning-text)]',
            };
        case 'info':
            return {
                icon: Clock,
                classes: 'bg-[var(--info-bg)] text-[var(--info-text)]',
            };
        default:
            return {
                icon: Hourglass,
                classes: 'bg-[var(--neutral-bg)] text-[var(--neutral-text)]',
            };
    }
}
</script>

<template>
    <Head :title="`Detail Pesanan ${formatBookingCode(booking.code)}`" />

    <div class="mx-auto max-w-4xl space-y-5">
        <Link
            :href="bookingsIndex()"
            class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
        >
            <ArrowLeft class="size-4" aria-hidden="true" />
            <span>Kembali ke Daftar Pesanan</span>
        </Link>

        <!-- Summary Header -->
        <div
            class="flex flex-col gap-4 rounded-2xl border border-border/40 bg-background p-5 sm:flex-row sm:items-start sm:justify-between sm:p-6"
        >
            <div class="space-y-2">
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1
                        class="text-2xl font-bold tracking-wider text-foreground tabular-nums"
                    >
                        {{ formatBookingCode(booking.code) }}
                    </h1>
                    <span
                        :class="[
                            'inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs font-semibold',
                            bookingStatusMeta(booking.status).classes,
                        ]"
                    >
                        <component
                            :is="bookingStatusMeta(booking.status).icon"
                            class="size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        <span>{{
                            bookingStatusMeta(booking.status).label
                        }}</span>
                    </span>
                </div>
                <p
                    v-if="booking.created_at"
                    class="text-sm text-muted-foreground tabular-nums"
                >
                    Dibuat pada
                    <DateTimeWib
                        :value="booking.created_at"
                        format="datetime"
                    />
                </p>
            </div>

            <div class="sm:text-right">
                <p class="text-xs font-semibold text-muted-foreground">
                    Total pesanan
                </p>
                <p class="mt-0.5 text-2xl font-bold text-primary tabular-nums">
                    <MoneyText :value="booking.total_amount" />
                </p>
                <p class="mt-0.5 text-xs text-muted-foreground tabular-nums">
                    {{ booking.seat_count }} kursi x
                    <MoneyText :value="booking.unit_price" />
                </p>
            </div>
        </div>

        <!-- Privacy / Audit Notice -->
        <div
            v-if="can_view_customer"
            class="flex items-start gap-2.5 rounded-xl border border-border/40 bg-[var(--info-bg)] p-3.5 text-xs text-[var(--info-text)]"
        >
            <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <p>
                Pembukaan detail pelanggan pada pesanan ini sudah dicatat di
                audit log sebagai <code>data.customer_viewed</code>. Kode QR
                tiket tidak ditampilkan di panel admin.
            </p>
        </div>
        <div
            v-else
            class="flex items-start gap-2.5 rounded-xl border border-border/40 bg-[var(--surface)] p-3.5 text-xs text-muted-foreground"
        >
            <ShieldCheck
                class="mt-0.5 size-4 shrink-0 text-primary"
                aria-hidden="true"
            />
            <p>
                Nama pelanggan dimasking dan alamat email disembunyikan sesuai
                batas akses Admin Bioskop. Kode QR tiket tidak ditampilkan di
                panel admin.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
            <!-- Customer Info -->
            <section
                aria-labelledby="booking-customer-heading"
                class="space-y-3 rounded-2xl border border-border/40 bg-[var(--surface)] p-5"
            >
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <UserIcon
                            class="size-4 text-primary"
                            aria-hidden="true"
                        />
                        <h2
                            id="booking-customer-heading"
                            class="text-base font-bold text-foreground"
                        >
                            Pelanggan
                        </h2>
                    </div>

                    <Link
                        v-if="can_view_customer && booking.customer?.ulid"
                        :href="customersShow(booking.customer.ulid)"
                        class="inline-flex min-h-11 items-center px-2 text-xs font-semibold text-primary hover:underline"
                    >
                        Lihat profil
                    </Link>
                </div>

                <dl class="space-y-2 text-sm">
                    <div>
                        <dt class="text-xs font-semibold text-muted-foreground">
                            Nama
                        </dt>
                        <dd class="mt-0.5 font-semibold text-foreground">
                            {{ booking.customer?.name ?? '-' }}
                        </dd>
                    </div>
                    <div v-if="booking.customer?.email">
                        <dt class="text-xs font-semibold text-muted-foreground">
                            Email
                        </dt>
                        <dd
                            class="mt-0.5 flex items-center gap-1.5 text-foreground"
                        >
                            <Mail
                                class="size-3.5 shrink-0 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <span class="break-all">{{
                                booking.customer.email
                            }}</span>
                        </dd>
                    </div>
                </dl>
            </section>

            <!-- Showtime & Seats -->
            <section
                aria-labelledby="booking-showtime-heading"
                class="space-y-3 rounded-2xl border border-border/40 bg-background p-5"
            >
                <h2
                    id="booking-showtime-heading"
                    class="text-base font-bold text-foreground"
                >
                    Jadwal & Kursi
                </h2>
                <dl class="space-y-2 text-sm">
                    <div>
                        <dt class="text-xs font-semibold text-muted-foreground">
                            Film
                        </dt>
                        <dd class="mt-0.5 font-bold text-foreground">
                            {{
                                booking.showtime?.film?.title ?? 'Film dihapus'
                            }}
                            <span
                                v-if="booking.showtime?.film"
                                class="ml-1.5 rounded bg-[var(--surface)] px-1.5 py-0.5 text-xs font-semibold text-foreground"
                            >
                                {{
                                    formatAgeRating(
                                        booking.showtime.film.age_rating as
                                            | 'SU'
                                            | '13+'
                                            | '17+'
                                            | '21+',
                                    )
                                }}
                            </span>
                            <span
                                v-if="booking.showtime?.film?.is_deleted"
                                class="ml-1.5 rounded bg-[var(--danger-bg)] px-1.5 py-0.5 text-xs font-semibold text-[var(--danger-text)]"
                            >
                                Dihapus
                            </span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold text-muted-foreground">
                            Bioskop & Studio
                        </dt>
                        <dd class="mt-0.5 text-foreground">
                            {{ booking.cinema?.name ?? '-' }},
                            {{ booking.showtime?.studio?.name ?? '-' }}
                            <template v-if="booking.showtime?.studio">
                                ({{
                                    formatStudioType(
                                        booking.showtime.studio.type,
                                    )
                                }})
                            </template>
                        </dd>
                    </div>
                    <div v-if="booking.showtime">
                        <dt class="text-xs font-semibold text-muted-foreground">
                            Waktu tayang (WIB)
                        </dt>
                        <dd class="mt-0.5 text-foreground tabular-nums">
                            <DateTimeWib
                                :value="booking.showtime.starts_at"
                                format="datetime"
                            />
                            <span
                                v-if="booking.showtime.is_deleted"
                                class="ml-1.5 rounded bg-[var(--danger-bg)] px-1.5 py-0.5 text-xs font-semibold text-[var(--danger-text)]"
                            >
                                Jadwal dihapus
                            </span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold text-muted-foreground">
                            Kursi ({{ booking.seat_count }})
                        </dt>
                        <dd class="mt-1 flex flex-wrap gap-1.5">
                            <span
                                v-for="seat in booking.seats"
                                :key="seat"
                                class="rounded-md border border-border/50 bg-[var(--surface)] px-2.5 py-1 text-xs font-bold text-foreground tabular-nums"
                            >
                                {{ seat }}
                            </span>
                            <span
                                v-if="booking.seats.length === 0"
                                class="text-muted-foreground"
                            >
                                -
                            </span>
                        </dd>
                    </div>
                </dl>
            </section>
        </div>

        <!-- Status Timeline -->
        <section
            aria-labelledby="booking-timeline-heading"
            class="space-y-4 rounded-2xl border border-border/40 bg-background p-5 sm:p-6"
        >
            <h2
                id="booking-timeline-heading"
                class="text-base font-bold text-foreground"
            >
                Linimasa Status
            </h2>

            <ol class="space-y-3" aria-label="Linimasa perubahan status">
                <li
                    v-for="entry in booking.timeline"
                    :key="entry.key"
                    class="flex items-start gap-3"
                >
                    <span
                        :class="[
                            'mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full',
                            timelineToneMeta(entry.tone).classes,
                        ]"
                        aria-hidden="true"
                    >
                        <component
                            :is="timelineToneMeta(entry.tone).icon"
                            class="size-4"
                        />
                    </span>
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-foreground">
                            {{ entry.label }}
                        </p>
                        <p class="text-xs text-muted-foreground tabular-nums">
                            <DateTimeWib
                                :value="entry.occurred_at"
                                format="datetime"
                            />
                        </p>
                    </div>
                </li>
            </ol>
        </section>

        <!-- Payment Attempts (Status Only) -->
        <section
            aria-labelledby="booking-payments-heading"
            class="space-y-4 rounded-2xl border border-border/40 bg-background p-5 sm:p-6"
        >
            <div class="flex items-center gap-2">
                <CreditCard class="size-4 text-primary" aria-hidden="true" />
                <h2
                    id="booking-payments-heading"
                    class="text-base font-bold text-foreground"
                >
                    Percobaan Pembayaran
                </h2>
            </div>

            <template v-if="booking.payment_attempts.length > 0">
                <!-- Mobile Cards -->
                <div class="space-y-2.5 sm:hidden">
                    <article
                        v-for="attempt in booking.payment_attempts"
                        :key="attempt.ulid"
                        class="space-y-2 rounded-xl border border-border/40 bg-[var(--surface)] p-3.5 text-sm"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-foreground">
                                {{ formatPaymentMethod(attempt.method) }}
                            </span>
                            <span
                                :class="[
                                    'inline-flex items-center gap-1.5 rounded-md border px-2 py-0.5 text-xs font-semibold',
                                    paymentStatusMeta(attempt.status).classes,
                                ]"
                            >
                                <component
                                    :is="paymentStatusMeta(attempt.status).icon"
                                    class="size-3.5 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>{{
                                    paymentStatusMeta(attempt.status).label
                                }}</span>
                            </span>
                        </div>
                        <div
                            class="flex items-center justify-between gap-2 text-xs"
                        >
                            <span class="text-muted-foreground tabular-nums">
                                <DateTimeWib
                                    v-if="attempt.completed_at"
                                    :value="attempt.completed_at"
                                    format="datetime"
                                />
                                <DateTimeWib
                                    v-else-if="attempt.created_at"
                                    :value="attempt.created_at"
                                    format="datetime"
                                />
                                <span v-else>-</span>
                            </span>
                            <span
                                class="font-bold text-foreground tabular-nums"
                            >
                                <MoneyText :value="attempt.amount" />
                            </span>
                        </div>
                    </article>
                </div>

                <!-- Desktop Table -->
                <div class="hidden overflow-x-auto sm:block">
                    <table class="w-full border-collapse text-left text-sm">
                        <caption class="sr-only">
                            Riwayat status percobaan pembayaran untuk pesanan
                            ini
                        </caption>
                        <thead>
                            <tr
                                class="border-b border-border/40 bg-[var(--surface)] text-xs font-semibold text-muted-foreground"
                            >
                                <th scope="col" class="px-3 py-2.5">Metode</th>
                                <th scope="col" class="px-3 py-2.5">Status</th>
                                <th scope="col" class="px-3 py-2.5 text-right">
                                    Nominal
                                </th>
                                <th scope="col" class="px-3 py-2.5">
                                    Waktu (WIB)
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border/30">
                            <tr
                                v-for="attempt in booking.payment_attempts"
                                :key="attempt.ulid"
                            >
                                <td
                                    class="px-3 py-3 font-medium text-foreground"
                                >
                                    {{ formatPaymentMethod(attempt.method) }}
                                </td>
                                <td class="px-3 py-3 whitespace-nowrap">
                                    <span
                                        :class="[
                                            'inline-flex items-center gap-1.5 rounded-md border px-2 py-0.5 text-xs font-semibold',
                                            paymentStatusMeta(attempt.status)
                                                .classes,
                                        ]"
                                    >
                                        <component
                                            :is="
                                                paymentStatusMeta(
                                                    attempt.status,
                                                ).icon
                                            "
                                            class="size-3.5 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span>{{
                                            paymentStatusMeta(attempt.status)
                                                .label
                                        }}</span>
                                    </span>
                                </td>
                                <td
                                    class="px-3 py-3 text-right font-semibold whitespace-nowrap text-foreground tabular-nums"
                                >
                                    <MoneyText :value="attempt.amount" />
                                </td>
                                <td
                                    class="px-3 py-3 text-xs whitespace-nowrap text-muted-foreground tabular-nums"
                                >
                                    <DateTimeWib
                                        v-if="attempt.completed_at"
                                        :value="attempt.completed_at"
                                        format="datetime"
                                    />
                                    <DateTimeWib
                                        v-else-if="attempt.created_at"
                                        :value="attempt.created_at"
                                        format="datetime"
                                    />
                                    <span v-else>-</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>

            <EmptyState
                v-else
                title="Belum ada percobaan pembayaran"
                description="Pelanggan belum memulai proses pembayaran untuk pesanan ini."
            />
        </section>

        <!-- Tickets & Usage Summary (No QR) -->
        <section
            aria-labelledby="booking-tickets-heading"
            class="space-y-4 rounded-2xl border border-border/40 bg-background p-5 sm:p-6"
        >
            <div
                class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-center gap-2">
                    <Ticket class="size-4 text-primary" aria-hidden="true" />
                    <h2
                        id="booking-tickets-heading"
                        class="text-base font-bold text-foreground"
                    >
                        Tiket & Status Pemakaian
                    </h2>
                </div>
                <p
                    class="text-xs font-semibold text-muted-foreground tabular-nums"
                >
                    Total {{ booking.tickets_summary.total }}, berlaku
                    {{ booking.tickets_summary.valid }}, sudah dipakai
                    {{ booking.tickets_summary.used }}
                </p>
            </div>

            <div v-if="booking.tickets.length > 0" class="overflow-x-auto">
                <table class="w-full border-collapse text-left text-sm">
                    <caption class="sr-only">
                        Daftar status pemakaian tiket per kursi tanpa kode QR
                    </caption>
                    <thead>
                        <tr
                            class="border-b border-border/40 bg-[var(--surface)] text-xs font-semibold text-muted-foreground"
                        >
                            <th scope="col" class="px-3 py-2.5">Kursi</th>
                            <th scope="col" class="px-3 py-2.5">Status</th>
                            <th scope="col" class="px-3 py-2.5">
                                Waktu dipakai (WIB)
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/30">
                        <tr
                            v-for="ticket in booking.tickets"
                            :key="ticket.ulid"
                        >
                            <td
                                class="px-3 py-3 font-bold text-foreground tabular-nums"
                            >
                                {{ ticket.seat_label }}
                            </td>
                            <td class="px-3 py-3 whitespace-nowrap">
                                <span
                                    :class="[
                                        'inline-flex items-center gap-1.5 rounded-md border px-2 py-0.5 text-xs font-semibold',
                                        ticketStatusMeta(ticket.status).classes,
                                    ]"
                                >
                                    <component
                                        :is="
                                            ticketStatusMeta(ticket.status).icon
                                        "
                                        class="size-3.5 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span>{{
                                        ticketStatusMeta(ticket.status).label
                                    }}</span>
                                </span>
                            </td>
                            <td
                                class="px-3 py-3 text-xs whitespace-nowrap text-muted-foreground tabular-nums"
                            >
                                <DateTimeWib
                                    v-if="ticket.used_at"
                                    :value="ticket.used_at"
                                    format="datetime"
                                />
                                <span v-else>Belum dipakai</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <EmptyState
                v-else
                title="Tiket belum diterbitkan"
                description="Tiket akan diterbitkan secara otomatis setelah pembayaran pesanan ini lunas."
            />
        </section>
    </div>
</template>
