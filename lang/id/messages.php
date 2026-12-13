<?php

declare(strict_types=1);

return [
    'conflict' => [
        'stale_data' => 'Data telah diubah pengguna lain, muat ulang halaman.',
    ],
    'validation' => [
        'reload_and_retry' => 'Muat ulang halaman lalu coba lagi.',
    ],
    'seats' => [
        'taken' => 'Kursi :seats baru saja diambil orang lain. Pilih kursi lain, ya.',
        'max_exceeded' => 'Maksimal :max kursi per pesanan.',
    ],
    'admin' => [
        'film_has_upcoming_showtimes' => 'Film ini belum bisa dihapus karena masih punya :count jadwal mendatang.',
        'cinema_has_active_bookings' => 'Bioskop ini belum bisa dinonaktifkan karena masih punya :count pesanan aktif di jadwal mendatang.',
        'film_created' => 'Film sudah ditambahkan.',
        'film_updated' => 'Perubahan film sudah disimpan.',
        'film_deleted' => 'Film sudah dihapus.',
        'film_restored' => 'Film sudah dipulihkan.',
        'cinema_created' => 'Bioskop sudah ditambahkan.',
        'cinema_updated' => 'Perubahan bioskop sudah disimpan.',
        'cinema_disabled' => 'Bioskop sudah dinonaktifkan.',
        'cinema_enabled' => 'Bioskop sudah diaktifkan.',
    ],
    'booking' => [
        'closed' => 'Pemesanan ditutup (:minutes menit sebelum film dimulai).',
        'expired' => 'Waktu pembayaran habis. Kursi kamu sudah dilepas lagi.',
        'cannot_cancel_paid' => 'Pesanan yang sudah dibayar tidak bisa dibatalkan.',
    ],
];
