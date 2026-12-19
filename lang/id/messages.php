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
        'studio_created' => 'Studio sudah ditambahkan. Lanjutkan mengatur tata letak kursi.',
        'studio_updated' => 'Perubahan studio sudah disimpan.',
        'studio_deleted' => 'Studio sudah dihapus.',
        'seat_layout_updated' => 'Tata letak kursi sudah disimpan.',
        'pricing_rules_updated' => 'Aturan harga sudah disimpan.',
        'pricing_rules_updated_with_showtimes' => 'Aturan harga sudah disimpan dan diterapkan ke :count jadwal mendatang.',
        'studio_has_showtimes' => 'Studio ini belum bisa dihapus karena masih tercatat pada :count jadwal.',
        'studio_type_locked_by_showtimes' => 'Tipe studio tidak bisa diubah karena sudah tercatat pada :count jadwal.',
        'studio_grid_too_small_for_seats' => 'Ukuran grid terlalu kecil untuk kursi yang sudah ada (minimal :row baris x :col kolom).',
        'studio_has_upcoming_showtimes' => 'Struktur tata letak tidak bisa diubah karena studio masih punya :count jadwal mendatang. Kamu tetap bisa mengaktifkan atau menonaktifkan kursi.',
        'seats_referenced_by_bookings' => 'Kursi :seats belum bisa dihapus karena sudah pernah dipakai pada riwayat pesanan.',
        'seats_have_active_claims' => 'Kursi :seats belum bisa dinonaktifkan karena masih memiliki klaim aktif.',
        'showtime_created' => 'Jadwal sudah ditambahkan.',
        'showtime_updated' => 'Perubahan jadwal sudah disimpan.',
        'showtime_deleted' => 'Jadwal sudah dihapus.',
        'showtime_has_active_bookings_for_change' => 'Film, studio, dan waktu mulai tidak bisa diubah karena jadwal ini sudah memiliki :count pesanan aktif. Kamu tetap bisa mengubah harga per kursi.',
        'showtime_has_active_bookings_for_delete' => 'Jadwal ini belum bisa dihapus karena masih memiliki :count pesanan aktif.',
    ],
    'booking' => [
        'closed' => 'Pemesanan ditutup (:minutes menit sebelum film dimulai).',
        'expired' => 'Waktu pembayaran habis. Kursi kamu sudah dilepas lagi.',
        'cannot_cancel_paid' => 'Pesanan yang sudah dibayar tidak bisa dibatalkan.',
    ],
];
