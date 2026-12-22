<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    AlertTriangle,
    BarChart3,
    CalendarClock,
    Clock,
    Pencil,
    Plus,
    ReceiptText,
    ShieldAlert,
    Ticket,
} from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import {
    formatDateWib,
    formatRupiah,
    formatStudioType,
    formatTimeWib,
} from '@/composables/useFormatters';
import { index as auditLogsIndex } from '@/routes/admin/audit-logs';
import { index as bookingsIndex } from '@/routes/admin/bookings';
import { sales as reportsSales } from '@/routes/admin/reports';
import {
    create as showtimesCreate,
    edit as showtimesEdit,
    index as showtimesIndex,
} from '@/routes/admin/showtimes';
import type {
    AdminDashboardAlerts,
    AdminDashboardShowtime,
    AdminDashboardTodaySales,
    AdminOccupancyStatus,
    AdminPageContext,
} from '@/types/admin';

defineProps<{
    upcoming_showtimes: AdminDashboardShowtime[];
    pending_bookings_count: number;
    today_sales: AdminDashboardTodaySales;
    alerts: AdminDashboardAlerts | null;
    admin: AdminPageContext;
}>();

function occupancyBadge(status: AdminOccupancyStatus): {
    label: string;
    classes: string;
} {
    switch (status) {
        case 'full':
            return {
                label: 'Penuh',
                classes:
                    'border-[var(--danger)]/30 bg-[var(--danger-bg)] text-[var(--danger-text)]',
            };
        case 'almost_full':
            return {
                label: 'Hampir penuh',
                classes:
                    'border-[var(--warning-text)]/30 bg-[var(--warning-bg)] text-[var(--warning-text)]',
            };
        case 'filling':
            return {
                label: 'Terisi',
                classes:
                    'border-[var(--success)]/30 bg-[var(--success-bg)] text-[var(--success-text)]',
            };
        case 'low':
            return {
                label: 'Sepi',
                classes:
                    'border-[var(--info-text)]/30 bg-[var(--info-bg)] text-[var(--info-text)]',
            };
        default:
            return {
                label: 'Kosong',
                classes:
                    'border-border/40 bg-[var(--neutral-bg)] text-[var(--neutral-text)]',
            };
    }
}
</script>

<template>
    <Head title="Dashboard Admin" />

    <div class="space-y-6">
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <h1
                    class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                >
                    Operasional Hari Ini
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Pantau jadwal 24 jam ke depan, tingkat keterisian studio,
                    dan ringkasan penjualan
                    {{
                        admin.cinema_name
                            ? admin.cinema_name
                            : 'seluruh bioskop'
                    }}.
                </p>
            </div>

            <Link
                :href="showtimesCreate()"
                class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
            >
                <Plus class="size-4" aria-hidden="true" />
                <span>Tambah Jadwal</span>
            </Link>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <!-- Primary Operational Column: Next 24h Showtimes & Occupancy -->
            <section
                aria-labelledby="upcoming-showtimes-heading"
                class="space-y-3 lg:col-span-2"
            >
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <CalendarClock
                            class="size-5 text-primary"
                            aria-hidden="true"
                        />
                        <h2
                            id="upcoming-showtimes-heading"
                            class="text-lg font-bold text-foreground"
                        >
                            Jadwal 24 Jam ke Depan
                        </h2>
                    </div>
                    <Link
                        :href="showtimesIndex()"
                        class="inline-flex min-h-11 items-center px-2 text-sm font-semibold text-primary hover:underline"
                    >
                        Lihat semua jadwal
                    </Link>
                </div>

                <template v-if="upcoming_showtimes.length > 0">
                    <!-- Mobile Cards -->
                    <div class="space-y-3 md:hidden">
                        <article
                            v-for="item in upcoming_showtimes"
                            :key="item.ulid"
                            class="space-y-3 rounded-2xl border border-border/40 bg-background p-4"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p
                                        class="text-xs font-bold text-primary tabular-nums"
                                    >
                                        {{ formatDateWib(item.starts_at) }},
                                        {{ formatTimeWib(item.starts_at) }}
                                    </p>
                                    <h3
                                        class="mt-0.5 text-base font-bold text-foreground"
                                    >
                                        {{ item.film_title }}
                                    </h3>
                                    <p class="text-xs text-muted-foreground">
                                        {{ item.studio_name }} ({{
                                            formatStudioType(item.studio_type)
                                        }}), {{ item.cinema_name }}
                                    </p>
                                </div>
                                <span
                                    :class="[
                                        'inline-flex shrink-0 items-center rounded-md border px-2 py-0.5 text-xs font-semibold',
                                        occupancyBadge(item.occupancy_status)
                                            .classes,
                                    ]"
                                >
                                    {{
                                        occupancyBadge(item.occupancy_status)
                                            .label
                                    }}
                                </span>
                            </div>

                            <div class="space-y-1.5">
                                <div
                                    class="flex items-center justify-between text-xs tabular-nums"
                                >
                                    <span class="text-muted-foreground">
                                        Keterisian kursi
                                    </span>
                                    <span class="font-bold text-foreground">
                                        {{ item.occupied_seats }}/{{
                                            item.total_seats
                                        }}
                                        ({{ item.occupancy_percent }}%)
                                    </span>
                                </div>
                                <div
                                    class="h-2 w-full overflow-hidden rounded-full bg-[var(--neutral-bg)]"
                                    role="progressbar"
                                    :aria-valuenow="item.occupancy_percent"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                    :aria-label="`Okupansi ${item.film_title}`"
                                >
                                    <div
                                        class="h-full rounded-full bg-primary"
                                        :style="{
                                            width: `${item.occupancy_percent}%`,
                                        }"
                                    />
                                </div>
                            </div>

                            <div
                                class="flex flex-wrap gap-2 border-t border-border/30 pt-2"
                            >
                                <Link
                                    :href="
                                        bookingsIndex({
                                            query: { showtime: item.ulid },
                                        })
                                    "
                                    class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-lg border border-border/60 bg-background px-3 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
                                >
                                    <ReceiptText
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    <span>Pesanan</span>
                                </Link>
                                <Link
                                    :href="showtimesEdit(item.ulid)"
                                    class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-lg border border-border/60 bg-background px-3 text-sm font-semibold text-foreground hover:bg-[var(--surface)]"
                                >
                                    <Pencil class="size-4" aria-hidden="true" />
                                    <span>Atur Jadwal</span>
                                </Link>
                            </div>
                        </article>
                    </div>

                    <!-- Desktop Table -->
                    <div
                        class="hidden overflow-x-auto rounded-2xl border border-border/40 bg-background md:block"
                    >
                        <table class="w-full border-collapse text-left text-sm">
                            <caption class="sr-only">
                                Jadwal tayang dalam 24 jam ke depan beserta
                                okupansi kursi
                            </caption>
                            <thead>
                                <tr
                                    class="border-b border-border/40 bg-[var(--surface)] text-xs font-semibold text-muted-foreground"
                                >
                                    <th scope="col" class="px-3 py-3">
                                        Waktu (WIB)
                                    </th>
                                    <th
                                        scope="col"
                                        class="min-w-[190px] px-3 py-3"
                                    >
                                        Film & Studio
                                    </th>
                                    <th scope="col" class="px-3 py-3">
                                        Okupansi
                                    </th>
                                    <th scope="col" class="px-3 py-3">
                                        Status
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-3 text-right"
                                    >
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border/30">
                                <tr
                                    v-for="item in upcoming_showtimes"
                                    :key="item.ulid"
                                    class="hover:bg-[var(--surface)]/50"
                                >
                                    <td
                                        class="px-3 py-3 whitespace-nowrap tabular-nums"
                                    >
                                        <p class="font-bold text-foreground">
                                            {{ formatTimeWib(item.starts_at) }}
                                        </p>
                                        <p
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ formatDateWib(item.starts_at) }}
                                        </p>
                                    </td>
                                    <td class="min-w-[190px] px-3 py-3">
                                        <p class="font-bold text-foreground">
                                            {{ item.film_title }}
                                        </p>
                                        <p
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ item.studio_name }} ({{
                                                formatStudioType(
                                                    item.studio_type,
                                                )
                                            }}), {{ item.cinema_name }}
                                        </p>
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        <div class="w-24 space-y-1">
                                            <div
                                                class="flex justify-between text-xs font-semibold text-foreground tabular-nums"
                                            >
                                                <span>
                                                    {{ item.occupied_seats }}/{{
                                                        item.total_seats
                                                    }}
                                                </span>
                                                <span>
                                                    {{
                                                        item.occupancy_percent
                                                    }}%
                                                </span>
                                            </div>
                                            <div
                                                class="h-2 w-full overflow-hidden rounded-full bg-[var(--neutral-bg)]"
                                                role="progressbar"
                                                :aria-valuenow="
                                                    item.occupancy_percent
                                                "
                                                aria-valuemin="0"
                                                aria-valuemax="100"
                                                :aria-label="`Okupansi ${item.film_title}`"
                                            >
                                                <div
                                                    class="h-full rounded-full bg-primary"
                                                    :style="{
                                                        width: `${item.occupancy_percent}%`,
                                                    }"
                                                />
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        <span
                                            :class="[
                                                'inline-flex items-center rounded-md border px-2 py-0.5 text-xs font-semibold',
                                                occupancyBadge(
                                                    item.occupancy_status,
                                                ).classes,
                                            ]"
                                        >
                                            {{
                                                occupancyBadge(
                                                    item.occupancy_status,
                                                ).label
                                            }}
                                        </span>
                                    </td>
                                    <td
                                        class="px-3 py-3 text-right whitespace-nowrap"
                                    >
                                        <div
                                            class="inline-flex flex-col items-stretch gap-1.5"
                                        >
                                            <Link
                                                :href="
                                                    bookingsIndex({
                                                        query: {
                                                            showtime: item.ulid,
                                                        },
                                                    })
                                                "
                                                class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-lg border border-border/60 bg-background px-3 text-xs font-semibold text-foreground hover:bg-[var(--surface)]"
                                            >
                                                <ReceiptText
                                                    class="size-3.5"
                                                    aria-hidden="true"
                                                />
                                                <span>Pesanan</span>
                                            </Link>
                                            <Link
                                                :href="showtimesEdit(item.ulid)"
                                                class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-lg border border-border/60 bg-background px-3 text-xs font-semibold text-foreground hover:bg-[var(--surface)]"
                                            >
                                                <Pencil
                                                    class="size-3.5"
                                                    aria-hidden="true"
                                                />
                                                <span>Atur</span>
                                            </Link>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>

                <EmptyState
                    v-else
                    title="Belum ada jadwal dalam 24 jam ke depan"
                    description="Tambahkan jadwal tayang baru agar siap dipesan pengunjung."
                />
            </section>

            <!-- Secondary Operational Summary & Security Alerts -->
            <div class="space-y-4">
                <section
                    aria-labelledby="pending-bookings-heading"
                    class="rounded-2xl border border-border/40 bg-[var(--surface)] p-5"
                >
                    <div class="flex items-center gap-2">
                        <Clock
                            class="size-4 text-[var(--warning-text)]"
                            aria-hidden="true"
                        />
                        <h2
                            id="pending-bookings-heading"
                            class="text-sm font-bold text-foreground"
                        >
                            Pesanan Menunggu Pembayaran
                        </h2>
                    </div>
                    <p
                        class="mt-3 text-3xl font-bold text-foreground tabular-nums"
                    >
                        {{ pending_bookings_count }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Pesanan berstatus menunggu bayar yang masa penguncian
                        kursinya masih aktif.
                    </p>
                    <Link
                        :href="
                            bookingsIndex({
                                query: { status: 'pending_payment' },
                            })
                        "
                        class="mt-3 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-lg border border-border/60 bg-background px-3 text-sm font-semibold text-primary transition-colors hover:border-primary hover:bg-[var(--primary-soft-bg)]"
                    >
                        <ReceiptText class="size-4" aria-hidden="true" />
                        <span>Lihat pesanan menunggu bayar</span>
                    </Link>
                </section>

                <section
                    aria-labelledby="today-sales-heading"
                    class="space-y-3 rounded-2xl border border-border/40 bg-background p-5"
                >
                    <div class="flex items-center gap-2">
                        <Ticket
                            class="size-4 text-primary"
                            aria-hidden="true"
                        />
                        <h2
                            id="today-sales-heading"
                            class="text-sm font-bold text-foreground"
                        >
                            Penjualan Hari Ini (WIB)
                        </h2>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ formatDateWib(today_sales.date_wib) }}
                    </p>
                    <dl
                        class="space-y-2 border-t border-border/30 pt-3 text-sm"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-muted-foreground">Omzet lunas</dt>
                            <dd class="font-bold text-foreground tabular-nums">
                                {{ formatRupiah(today_sales.revenue) }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-muted-foreground">Tiket terjual</dt>
                            <dd
                                class="font-semibold text-foreground tabular-nums"
                            >
                                {{ today_sales.tickets_sold }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-muted-foreground">
                                Transaksi lunas
                            </dt>
                            <dd
                                class="font-semibold text-foreground tabular-nums"
                            >
                                {{ today_sales.paid_bookings }}
                            </dd>
                        </div>
                    </dl>
                    <Link
                        :href="
                            reportsSales({
                                query: {
                                    from: today_sales.date_wib,
                                    to: today_sales.date_wib,
                                },
                            })
                        "
                        class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-lg border border-border/60 bg-background px-3 text-sm font-semibold text-foreground transition-colors hover:border-primary hover:bg-[var(--surface)]"
                    >
                        <BarChart3 class="size-4" aria-hidden="true" />
                        <span>Lihat laporan hari ini</span>
                    </Link>
                </section>

                <section
                    v-if="alerts !== null"
                    aria-labelledby="alerts-heading"
                    class="space-y-3 rounded-2xl border border-border/40 bg-background p-5"
                >
                    <div class="flex items-center gap-2">
                        <ShieldAlert
                            class="size-4 text-[var(--danger)]"
                            aria-hidden="true"
                        />
                        <h2
                            id="alerts-heading"
                            class="text-sm font-bold text-foreground"
                        >
                            Peringatan Keamanan & Pembayaran
                        </h2>
                    </div>

                    <div class="space-y-2">
                        <Link
                            :href="
                                auditLogsIndex({
                                    query: {
                                        event: 'payment.late_success_anomaly',
                                    },
                                })
                            "
                            class="flex min-h-11 items-center justify-between gap-3 rounded-xl border border-border/40 bg-[var(--surface)] px-3.5 py-2.5 text-sm transition-colors hover:border-primary"
                        >
                            <span
                                class="flex items-center gap-2 text-foreground"
                            >
                                <AlertTriangle
                                    class="size-4 shrink-0 text-[var(--warning-text)]"
                                    aria-hidden="true"
                                />
                                <span>Anomali bayar telat (7 hari)</span>
                            </span>
                            <span
                                class="font-bold text-foreground tabular-nums"
                            >
                                {{ alerts.late_success_anomalies_7d }}
                            </span>
                        </Link>

                        <Link
                            :href="
                                auditLogsIndex({
                                    query: {
                                        category: 'auth',
                                        event: 'auth.login_failed',
                                    },
                                })
                            "
                            class="flex min-h-11 items-center justify-between gap-3 rounded-xl border border-border/40 bg-[var(--surface)] px-3.5 py-2.5 text-sm transition-colors hover:border-primary"
                        >
                            <span
                                class="flex items-center gap-2 text-foreground"
                            >
                                <ShieldAlert
                                    class="size-4 shrink-0 text-[var(--danger)]"
                                    aria-hidden="true"
                                />
                                <span>Login gagal (24 jam)</span>
                            </span>
                            <span
                                class="font-bold text-foreground tabular-nums"
                            >
                                {{ alerts.failed_logins_24h }}
                            </span>
                        </Link>
                    </div>
                </section>
            </div>
        </div>
    </div>
</template>
