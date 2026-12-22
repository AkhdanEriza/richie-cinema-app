<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import FlashMessages from '@/components/admin/FlashMessages.vue';
import TicketCard from '@/components/booking/TicketCard.vue';
import { home } from '@/routes';
import {
    index as bookingsIndex,
    show as bookingsShow,
} from '@/routes/bookings';
import { index as filmsIndex } from '@/routes/films';
import type { CustomerTicketDetail } from '@/types/booking';

const props = defineProps<{
    ticket: CustomerTicketDetail;
}>();

const formattedBookingCode = computed(() =>
    props.ticket.booking.code.replace(/^(.{4})(.+)$/, '$1 $2'),
);
</script>

<template>
    <Head :title="`E-Tiket Kursi ${ticket.seat_label}`">
        <meta
            head-key="description"
            name="description"
            :content="`E-tiket ${ticket.showtime.film.title} kursi ${ticket.seat_label} di ${ticket.showtime.cinema.name}.`"
        />
    </Head>

    <div
        class="mx-auto w-full max-w-2xl space-y-6 px-4 pt-6 pb-24 sm:px-6 sm:pb-10"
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
                :href="bookingsIndex()"
                class="inline-flex min-h-11 items-center hover:text-primary"
            >
                Pesanan Saya
            </Link>
            <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
            <Link
                :href="bookingsShow(ticket.booking.ulid)"
                class="inline-flex min-h-11 items-center hover:text-primary"
            >
                Pesanan {{ formattedBookingCode }}
            </Link>
            <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
            <span class="font-semibold text-foreground">
                E-Tiket Kursi {{ ticket.seat_label }}
            </span>
        </nav>

        <FlashMessages />

        <header class="space-y-1">
            <h1
                class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
            >
                E-Tiket Kursi {{ ticket.seat_label }}
            </h1>
            <p class="text-sm text-muted-foreground">
                Tunjukkan kode QR atau kode tiket ini kepada petugas di pintu
                studio.
            </p>
        </header>

        <TicketCard
            :ulid="ticket.ulid"
            :code="ticket.code"
            :seat-label="ticket.seat_label"
            :status="ticket.status"
            :used-at="ticket.used_at"
            :film-title="ticket.showtime.film.title"
            :age-rating="ticket.showtime.film.age_rating"
            :cinema-name="ticket.showtime.cinema.name"
            :studio-name="ticket.showtime.studio.name"
            :studio-type="ticket.showtime.studio.type"
            :starts-at="ticket.showtime.starts_at"
            :ends-at="ticket.showtime.ends_at"
            :booking-code="ticket.booking.code"
            :validation-window-before-minutes="
                ticket.validation_window_before_minutes
            "
            :validation-window-starts-at="ticket.validation_window_starts_at"
            heading-level="h2"
        />

        <div class="flex flex-col gap-3 sm:flex-row">
            <Link
                :href="bookingsShow(ticket.booking.ulid)"
                class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-border/60 bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:bg-[var(--surface)] sm:w-auto"
            >
                <ArrowLeft class="size-4 shrink-0" aria-hidden="true" />
                <span>Kembali ke Detail Pesanan</span>
            </Link>

            <Link
                :href="filmsIndex()"
                class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition-colors hover:bg-[var(--primary-hover)] sm:w-auto"
            >
                Jelajahi Film Lain
            </Link>
        </div>
    </div>
</template>
