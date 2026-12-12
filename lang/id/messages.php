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
    'booking' => [
        'closed' => 'Pemesanan ditutup (:minutes menit sebelum film dimulai).',
        'expired' => 'Waktu pembayaran habis. Kursi kamu sudah dilepas lagi.',
        'cannot_cancel_paid' => 'Pesanan yang sudah dibayar tidak bisa dibatalkan.',
    ],
];
