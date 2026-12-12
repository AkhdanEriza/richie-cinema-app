<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;

it('translates built-in validation rules and attributes into Indonesian and hides idempotency_key', function (): void {
    $validator = Validator::make(
        [
            'email' => 'bukan-email',
            'starts_at' => '',
            'duration_minutes' => 300,
            'price_per_seat' => 'abc',
            'idempotency_key' => 'pendek',
        ],
        [
            'email' => ['required', 'email'],
            'starts_at' => ['required', 'string'],
            'duration_minutes' => ['required', 'integer', 'max:240'],
            'price_per_seat' => ['required', 'integer'],
            'idempotency_key' => ['required', 'string', 'min:20'],
        ],
    );

    expect($validator->fails())->toBeTrue();

    $errors = $validator->errors();

    expect($errors->first('email'))->toBe('Alamat email belum valid.')
        ->and($errors->first('starts_at'))->toBe('Kolom waktu mulai wajib diisi.')
        ->and($errors->first('duration_minutes'))->toBe('Kolom durasi maksimal 240.')
        ->and($errors->first('price_per_seat'))->toBe('Kolom harga per kursi harus berupa bilangan bulat.')
        ->and($errors->first('idempotency_key'))->toBe('Muat ulang halaman lalu coba lagi.')
        ->and($errors->first('idempotency_key'))->not->toContain('idempotency_key');
})->group('T-VL-18');

it('loads shared Indonesian domain messages cleanly', function (): void {
    expect(__('messages.conflict.stale_data'))->toBe('Data telah diubah pengguna lain, muat ulang halaman.')
        ->and(__('messages.validation.reload_and_retry'))->toBe('Muat ulang halaman lalu coba lagi.')
        ->and(__('messages.seats.taken', ['seats' => 'A5']))->toBe('Kursi A5 baru saja diambil orang lain. Pilih kursi lain, ya.')
        ->and(__('messages.seats.max_exceeded', ['max' => 6]))->toBe('Maksimal 6 kursi per pesanan.')
        ->and(__('messages.booking.closed', ['minutes' => 10]))->toBe('Pemesanan ditutup (10 menit sebelum film dimulai).')
        ->and(__('messages.booking.expired'))->toBe('Waktu pembayaran habis. Kursi kamu sudah dilepas lagi.')
        ->and(__('messages.booking.cannot_cancel_paid'))->toBe('Pesanan yang sudah dibayar tidak bisa dibatalkan.');
})->group('T-VL-18');
