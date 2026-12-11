<?php

declare(strict_types=1);

namespace Database\Seeders\Support;

use RuntimeException;

final class DemoPassword
{
    public static function resolve(): string
    {
        $password = config('richie_cinema.demo.account_password');

        if (! is_string($password) || trim($password) === '') {
            throw new RuntimeException(
                'DEMO_ACCOUNT_PASSWORD belum diatur. Setel variabel environment DEMO_ACCOUNT_PASSWORD (minimal 12 karakter) sebelum menjalankan seeder demo.',
            );
        }

        if (mb_strlen($password) < 12) {
            throw new RuntimeException(
                'DEMO_ACCOUNT_PASSWORD harus terdiri dari minimal 12 karakter sesuai kebijakan password.',
            );
        }

        return $password;
    }
}
