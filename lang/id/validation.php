<?php

declare(strict_types=1);

return [
    'boolean' => 'Kolom :attribute harus bernilai benar atau salah.',
    'confirmed' => 'Konfirmasi :attribute tidak cocok.',
    'current_password' => 'Password saat ini tidak sesuai.',
    'different' => 'Kolom :attribute harus berbeda dari :other.',
    'email' => 'Alamat email belum valid.',
    'lowercase' => 'Kolom :attribute harus menggunakan huruf kecil.',
    'max' => [
        'string' => 'Kolom :attribute maksimal :max karakter.',
    ],
    'min' => [
        'string' => 'Kolom :attribute minimal :min karakter.',
    ],
    'password' => [
        'letters' => 'Kolom :attribute harus mengandung minimal satu huruf.',
        'mixed' => 'Kolom :attribute harus mengandung huruf besar dan huruf kecil.',
        'numbers' => 'Kolom :attribute harus mengandung minimal satu angka.',
        'symbols' => 'Kolom :attribute harus mengandung minimal satu simbol.',
        'uncompromised' => 'Password ini pernah muncul di kebocoran data. Pilih password lain, ya.',
    ],
    'regex' => 'Format :attribute belum valid.',
    'required' => 'Kolom :attribute wajib diisi.',
    'string' => 'Kolom :attribute harus berupa teks.',
    'unique' => ':Attribute sudah terdaftar.',

    'attributes' => [
        'name' => 'nama',
        'email' => 'email',
        'password' => 'password',
        'password_confirmation' => 'konfirmasi password',
        'current_password' => 'password saat ini',
    ],
];
