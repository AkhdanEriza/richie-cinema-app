<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    Building2,
    Calendar,
    CheckCircle2,
    ChevronRight,
    Clock,
    Hourglass,
    XCircle,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import ConfirmDialog from '@/components/admin/ConfirmDialog.vue';
import FlashMessages from '@/components/admin/FlashMessages.vue';
import DateTimeWib from '@/components/DateTimeWib.vue';
import MoneyText from '@/components/MoneyText.vue';
import { formatAgeRating, formatStudioType } from '@/composables/useFormatters';
import { home } from '@/routes';
import { cancel as bookingsCancel } from '@/routes/bookings';
import { index as filmsIndex, show as filmShow } from '@/routes/films';
import { show as showtimeShow } from '@/routes/showtimes';
import type { CustomerBooking } from '@/types/booking';

const props = defineProps<{
    booking: CustomerBooking;
    seat_hold_minutes: number;
    server_now: string;
}>();

const cancelDialogOpen = ref(false);
const cancelForm = useForm({});

const formattedCode = computed(() =>
    props.booking.code.replace(/^(.{4})(.+)$/, '$1 $2'),
);

const statusMeta = computed(() => {
    switch (props.booking.status) {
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
});

const studioTypeLabel = computed(() =>
    formatStudioType(props.booking.showtime.studio.type),
);

const rebookHref = computed(() =>
    props.booking.showtime.is_bookable && props.booking.showtime.ulid
        ? showtimeShow(props.booking.showtime.ulid)
        : filmsIndex(),
);

const rebookLabel = computed(() =>
    props.booking.showtime.is_bookable && props.booking.showtime.ulid
        ? 'Pilih Kursi Lagi'
        : 'Jelajahi Film Lain',
);

function submitCancel(): void {
    if (cancelForm.processing) {
        return;
    }

    cancelForm.submit(bookingsCancel(props.booking.ulid), {
        preserveScroll: true,
        onFinish: () => {
            cancelDialogOpen.value = false;
        },
    });
}
</script>

<template>
    <Head :title="`Pesanan ${formattedCode}`">
        <meta
            head-key="description"
            name="description"
            :content="`Ringkasan pesanan tiket ${booking.showtime.film.title} di ${booking.showtime.cinema.name}.`"
        />
    </Head>

    <div
        class="mx-auto w-full max-w-[1200px] space-y-6 px-4 pt-6 pb-10 sm:px-6"
    >
        <nav
            aria-label="Breadcrumb"
            class="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground sm:text-sm"
        >
            <Link
                :href="home()"
                class="inline-flex min-h-11 items-center hover:text-primary"
            >
                Beranda
            </Link>
            <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
            <Link
                :href="filmsIndex()"
                class="inline-flex min-h-11 items-center hover:text-primary"
            >
                Daftar Film
            </Link>
            <template v-if="booking.showtime.film.slug">
                <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
                <Link
                    :href="filmShow(booking.showtime.film.slug)"
                    class="inline-flex min-h-11 items-center hover:text-primary"
                >
                    {{ booking.showtime.film.title }}
                </Link>
            </template>
            <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
            <span class="font-semibold text-foreground">Pesanan</span>
        </nav>

        <FlashMessages />

        <section
            aria-labelledby="booking-heading"
            class="rounded-2xl border border-border/40 bg-[var(--surface)] p-4 sm:p-6"
        >
            <div
                class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
            >
                <div class="min-w-0 space-y-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            :class="[
                                'inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs font-semibold',
                                statusMeta.classes,
                            ]"
                        >
                            <component
                                :is="statusMeta.icon"
                                class="size-3.5 shrink-0"
                                aria-hidden="true"
                            />
                            <span>{{ statusMeta.label }}</span>
                        </span>
                        <span
                            class="rounded-md bg-background px-2.5 py-1 text-xs font-semibold text-foreground"
                        >
                            {{
                                formatAgeRating(
                                    booking.showtime.film.age_rating,
                                )
                            }}
                        </span>
                    </div>

                    <h1
                        id="booking-heading"
                        class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                    >
                        {{ booking.showtime.film.title }}
                    </h1>
                </div>

                <div
                    class="shrink-0 rounded-xl border border-border/40 bg-background px-4 py-3 text-left sm:text-right"
                >
                    <p class="text-xs font-medium text-muted-foreground">
                        Kode booking
                    </p>
                    <p
                        class="text-xl font-bold tracking-wider text-primary tabular-nums"
                    >
                        {{ formattedCode }}
                    </p>
                </div>
            </div>
        </section>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_360px]">
            <section
                aria-labelledby="booking-details-heading"
                class="space-y-5 rounded-2xl border border-border/40 bg-background p-4 sm:p-6"
            >
                <h2
                    id="booking-details-heading"
                    class="text-lg font-bold text-foreground"
                >
                    Detail Jadwal dan Kursi
                </h2>

                <div class="grid gap-4 text-sm sm:grid-cols-2">
                    <div class="space-y-1">
                        <p class="text-xs font-medium text-muted-foreground">
                            Bioskop dan studio
                        </p>
                        <p
                            class="flex items-center gap-1.5 font-semibold text-foreground"
                        >
                            <Building2
                                class="size-4 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                            <span>{{ booking.showtime.cinema.name }}</span>
                        </p>
                        <p class="text-muted-foreground">
                            {{ booking.showtime.studio.name }} ({{
                                studioTypeLabel
                            }})
                        </p>
                    </div>

                    <div class="space-y-1">
                        <p class="text-xs font-medium text-muted-foreground">
                            Jadwal tayang
                        </p>
                        <p
                            class="flex items-center gap-1.5 font-semibold text-foreground"
                        >
                            <Calendar
                                class="size-4 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                            <DateTimeWib
                                :value="booking.showtime.starts_at"
                                format="date"
                            />
                        </p>
                        <p
                            class="flex items-center gap-1.5 text-muted-foreground tabular-nums"
                        >
                            <Clock class="size-4 shrink-0" aria-hidden="true" />
                            <DateTimeWib
                                :value="booking.showtime.starts_at"
                                format="time"
                            />
                        </p>
                    </div>
                </div>

                <div class="space-y-2 border-t border-border/30 pt-4">
                    <p class="text-xs font-medium text-muted-foreground">
                        Kursi ({{ booking.seat_count }})
                    </p>
                    <ul class="flex flex-wrap gap-2" aria-label="Daftar kursi">
                        <li
                            v-for="label in booking.seats"
                            :key="label"
                            class="rounded-lg border border-primary/40 bg-[var(--surface)] px-3 py-1.5 text-sm font-bold text-foreground tabular-nums"
                        >
                            {{ label }}
                        </li>
                    </ul>
                </div>

                <dl
                    class="space-y-2 border-t border-border/30 pt-4 text-sm tabular-nums"
                >
                    <div class="flex items-center justify-between gap-2">
                        <dt class="text-muted-foreground">
                            Harga per kursi ({{ booking.seat_count }} kursi)
                        </dt>
                        <dd class="font-medium text-foreground">
                            <MoneyText :value="booking.unit_price" />
                        </dd>
                    </div>
                    <div
                        class="flex items-center justify-between gap-2 border-t border-border/30 pt-2 text-base"
                    >
                        <dt class="font-bold text-foreground">Total bayar</dt>
                        <dd class="font-bold text-primary">
                            <MoneyText :value="booking.total_amount" />
                        </dd>
                    </div>
                </dl>
            </section>

            <aside
                aria-label="Status dan tindakan pesanan"
                class="space-y-4 rounded-2xl border border-border/40 bg-[var(--surface)] p-4 sm:p-6"
            >
                <template v-if="booking.status === 'pending_payment'">
                    <h2 class="text-base font-bold text-foreground">
                        Kursi Sedang Dikunci
                    </h2>
                    <p class="text-sm leading-relaxed text-muted-foreground">
                        Kursi kamu dikunci selama {{ seat_hold_minutes }} menit.
                        Batas waktu pembayaran berakhir pada
                        <span
                            class="font-semibold text-foreground tabular-nums"
                        >
                            <DateTimeWib
                                :value="booking.expires_at"
                                format="datetime"
                            /> </span
                        >.
                    </p>

                    <div
                        class="rounded-xl border border-border/40 bg-background p-3.5 text-xs leading-relaxed text-muted-foreground"
                    >
                        Pemilihan metode pembayaran simulasi akan aktif pada
                        tahap checkout berikutnya.
                    </div>

                    <div class="space-y-2.5 pt-1">
                        <Link
                            v-if="
                                booking.showtime.is_bookable &&
                                booking.showtime.ulid
                            "
                            :href="showtimeShow(booking.showtime.ulid)"
                            class="inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-border/60 bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:bg-muted"
                        >
                            Lihat Denah Kursi
                        </Link>
                        <button
                            type="button"
                            :disabled="cancelForm.processing"
                            class="inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-[var(--danger)] bg-background px-4 text-sm font-semibold text-[var(--danger-text)] transition-colors hover:bg-[var(--danger-bg)] disabled:opacity-60"
                            @click="cancelDialogOpen = true"
                        >
                            Batalkan Pesanan
                        </button>
                    </div>
                </template>

                <template v-else-if="booking.status === 'expired'">
                    <h2 class="text-base font-bold text-foreground">
                        Waktu Pembayaran Habis
                    </h2>
                    <p class="text-sm leading-relaxed text-muted-foreground">
                        Waktu pembayaran habis. Kursi kamu sudah dilepas lagi
                        dan bisa dipilih ulang jika jadwal masih dibuka.
                    </p>
                    <Link
                        :href="rebookHref"
                        class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
                    >
                        {{ rebookLabel }}
                    </Link>
                </template>

                <template v-else-if="booking.status === 'cancelled'">
                    <h2 class="text-base font-bold text-foreground">
                        Pesanan Dibatalkan
                    </h2>
                    <p class="text-sm leading-relaxed text-muted-foreground">
                        Pesanan ini sudah dibatalkan dan kursi sudah dilepas.
                    </p>
                    <Link
                        :href="rebookHref"
                        class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
                    >
                        {{ rebookLabel }}
                    </Link>
                </template>

                <template v-else>
                    <h2 class="text-base font-bold text-foreground">
                        Pesanan Lunas
                    </h2>
                    <p class="text-sm leading-relaxed text-muted-foreground">
                        Pesanan kamu sudah lunas. Pesanan yang sudah dibayar
                        tidak bisa dibatalkan.
                    </p>
                    <Link
                        :href="filmsIndex()"
                        class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)]"
                    >
                        Jelajahi Film
                    </Link>
                </template>
            </aside>
        </div>

        <ConfirmDialog
            :open="cancelDialogOpen"
            title="Batalkan pesanan ini?"
            description="Batalkan pesanan ini? Kursi akan langsung dilepas."
            confirm-label="Batalkan Pesanan"
            cancel-label="Kembali"
            :danger="true"
            :processing="cancelForm.processing"
            @update:open="cancelDialogOpen = $event"
            @confirm="submitCancel"
        />
    </div>
</template>
