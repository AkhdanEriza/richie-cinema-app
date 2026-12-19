<?php

declare(strict_types=1);

namespace App\Actions\Admin;

final class GetAdminConfigSummary
{
    /**
     * Explicit allowlist of non-secret operational settings for read-only display (OD-46).
     *
     * @return list<array{
     *     id: string,
     *     title: string,
     *     description: string,
     *     items: list<array{
     *         key: string,
     *         label: string,
     *         value: string|int|bool|list<string>,
     *         unit: string|null,
     *         type: string,
     *     }>,
     * }>
     */
    public function handle(): array
    {
        $rawHosts = config('richie_cinema.trailer_allowed_hosts', []);
        $allowedHosts = is_array($rawHosts)
            ? array_values(array_filter($rawHosts, static fn (mixed $host): bool => is_string($host)))
            : [];

        $environment = config('app.env', 'production');
        $timezone = config('app.timezone', 'UTC');

        return [
            [
                'id' => 'booking_and_seats',
                'title' => 'Pemesanan & Penguncian Kursi',
                'description' => 'Batas waktu kunci kursi, jumlah kursi per pesanan, dan frekuensi polling peta kursi.',
                'items' => [
                    [
                        'key' => 'richie_cinema.seat_hold_minutes',
                        'label' => 'Durasi kunci kursi',
                        'value' => (int) config('richie_cinema.seat_hold_minutes', 10),
                        'unit' => 'menit',
                        'type' => 'number',
                    ],
                    [
                        'key' => 'richie_cinema.max_seats_per_booking',
                        'label' => 'Maksimal kursi per pesanan',
                        'value' => (int) config('richie_cinema.max_seats_per_booking', 6),
                        'unit' => 'kursi',
                        'type' => 'number',
                    ],
                    [
                        'key' => 'richie_cinema.booking_close_minutes_before',
                        'label' => 'Penutupan pemesanan sebelum tayang',
                        'value' => (int) config('richie_cinema.booking_close_minutes_before', 10),
                        'unit' => 'menit',
                        'type' => 'number',
                    ],
                    [
                        'key' => 'richie_cinema.max_pending_bookings_per_user',
                        'label' => 'Maksimal pesanan menunggu bayar per akun',
                        'value' => (int) config('richie_cinema.max_pending_bookings_per_user', 3),
                        'unit' => 'pesanan',
                        'type' => 'number',
                    ],
                    [
                        'key' => 'richie_cinema.seat_poll_interval_seconds',
                        'label' => 'Interval polling status kursi',
                        'value' => (int) config('richie_cinema.seat_poll_interval_seconds', 10),
                        'unit' => 'detik',
                        'type' => 'number',
                    ],
                ],
            ],
            [
                'id' => 'payment_and_webhook',
                'title' => 'Pembayaran & Callback',
                'description' => 'Pengaturan masa berlaku percobaan pembayaran, simulasi, dan batas validasi callback.',
                'items' => [
                    [
                        'key' => 'PAYMENT_SIMULATION',
                        'label' => 'Mode simulasi pembayaran',
                        'value' => (bool) config('richie_cinema.payment.simulation', false),
                        'unit' => null,
                        'type' => 'boolean',
                    ],
                    [
                        'key' => 'richie_cinema.payment_attempt_minutes',
                        'label' => 'Umur percobaan pembayaran',
                        'value' => (int) config('richie_cinema.payment_attempt_minutes', 8),
                        'unit' => 'menit',
                        'type' => 'number',
                    ],
                    [
                        'key' => 'richie_cinema.payment_status_poll_seconds',
                        'label' => 'Interval polling status pembayaran',
                        'value' => (int) config('richie_cinema.payment_status_poll_seconds', 2),
                        'unit' => 'detik',
                        'type' => 'number',
                    ],
                    [
                        'key' => 'richie_cinema.webhook_max_age_seconds',
                        'label' => 'Batas usia timestamp callback',
                        'value' => (int) config('richie_cinema.webhook_max_age_seconds', 300),
                        'unit' => 'detik',
                        'type' => 'number',
                    ],
                    [
                        'key' => 'richie_cinema.webhook_max_body_bytes',
                        'label' => 'Batas ukuran payload callback',
                        'value' => (int) config('richie_cinema.webhook_max_body_bytes', 8192),
                        'unit' => 'byte',
                        'type' => 'number',
                    ],
                ],
            ],
            [
                'id' => 'schedule_and_tickets',
                'title' => 'Jadwal, Harga & Validasi Tiket',
                'description' => 'Aturan jeda studio, batas harga tiket, dan jendela pemindaian di pintu masuk.',
                'items' => [
                    [
                        'key' => 'richie_cinema.showtime_cleaning_gap_minutes',
                        'label' => 'Jeda pembersihan antar jadwal',
                        'value' => (int) config('richie_cinema.showtime_cleaning_gap_minutes', 15),
                        'unit' => 'menit',
                        'type' => 'number',
                    ],
                    [
                        'key' => 'richie_cinema.showtime_max_days_ahead',
                        'label' => 'Batas pembuatan jadwal ke depan',
                        'value' => (int) config('richie_cinema.showtime_max_days_ahead', 90),
                        'unit' => 'hari',
                        'type' => 'number',
                    ],
                    [
                        'key' => 'richie_cinema.catalog_max_days_ahead',
                        'label' => 'Batas tanggal katalog publik',
                        'value' => (int) config('richie_cinema.catalog_max_days_ahead', 30),
                        'unit' => 'hari',
                        'type' => 'number',
                    ],
                    [
                        'key' => 'richie_cinema.price_min',
                        'label' => 'Batas minimum harga tiket',
                        'value' => (int) config('richie_cinema.price_min', 1000),
                        'unit' => 'rupiah',
                        'type' => 'currency',
                    ],
                    [
                        'key' => 'richie_cinema.price_max',
                        'label' => 'Batas maksimum harga tiket',
                        'value' => (int) config('richie_cinema.price_max', 1000000),
                        'unit' => 'rupiah',
                        'type' => 'currency',
                    ],
                    [
                        'key' => 'richie_cinema.ticket_validation_window_before_minutes',
                        'label' => 'Jendela validasi sebelum jadwal mulai',
                        'value' => (int) config('richie_cinema.ticket_validation_window_before_minutes', 60),
                        'unit' => 'menit',
                        'type' => 'number',
                    ],
                    [
                        'key' => 'richie_cinema.ticket_manual_fail_limit_per_minute',
                        'label' => 'Batas gagal input tiket manual per menit',
                        'value' => (int) config('richie_cinema.ticket_manual_fail_limit_per_minute', 10),
                        'unit' => 'percobaan',
                        'type' => 'number',
                    ],
                    [
                        'key' => 'richie_cinema.trailer_allowed_hosts',
                        'label' => 'Host trailer yang diizinkan',
                        'value' => $allowedHosts,
                        'unit' => null,
                        'type' => 'list',
                    ],
                ],
            ],
            [
                'id' => 'reports_and_demo',
                'title' => 'Laporan, Mode Demo & Lingkungan',
                'description' => 'Batas ekspor laporan, bendera demo, serta metadata non-rahasia lingkungan aplikasi.',
                'items' => [
                    [
                        'key' => 'DEMO_MODE',
                        'label' => 'Mode demo portofolio',
                        'value' => (bool) config('richie_cinema.demo.mode', false),
                        'unit' => null,
                        'type' => 'boolean',
                    ],
                    [
                        'key' => 'DEMO_ROLLING_SHOWTIMES',
                        'label' => 'Jadwal demo bergulir otomatis',
                        'value' => (bool) config('richie_cinema.demo_rolling_showtimes', false),
                        'unit' => null,
                        'type' => 'boolean',
                    ],
                    [
                        'key' => 'richie_cinema.report_max_days',
                        'label' => 'Maksimal rentang hari laporan',
                        'value' => (int) config('richie_cinema.report_max_days', 366),
                        'unit' => 'hari',
                        'type' => 'number',
                    ],
                    [
                        'key' => 'richie_cinema.report_export_max_rows',
                        'label' => 'Maksimal baris ekspor CSV',
                        'value' => (int) config('richie_cinema.report_export_max_rows', 50000),
                        'unit' => 'baris',
                        'type' => 'number',
                    ],
                    [
                        'key' => 'auth.password_timeout',
                        'label' => 'Masa berlaku konfirmasi ulang password',
                        'value' => (int) config('auth.password_timeout', 900),
                        'unit' => 'detik',
                        'type' => 'number',
                    ],
                    [
                        'key' => 'app.env',
                        'label' => 'Lingkungan aplikasi',
                        'value' => is_string($environment) ? $environment : 'production',
                        'unit' => null,
                        'type' => 'text',
                    ],
                    [
                        'key' => 'app.timezone',
                        'label' => 'Zona waktu penyimpanan server',
                        'value' => is_string($timezone) ? $timezone : 'UTC',
                        'unit' => null,
                        'type' => 'text',
                    ],
                ],
            ],
        ];
    }
}
