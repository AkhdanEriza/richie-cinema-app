<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\Support\DemoPassword;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoCustomerSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing']) && config('richie_cinema.demo.mode') !== true) {
            return;
        }

        $hashedPassword = Hash::make(DemoPassword::resolve());
        $now = now()->utc();

        $verifiedCustomers = [
            ['email' => 'customer1@richie-cinema.example', 'name' => 'Customer Satu'],
            ['email' => 'customer2@richie-cinema.example', 'name' => 'Customer Dua'],
            ['email' => 'customer3@richie-cinema.example', 'name' => 'Customer Tiga'],
        ];

        foreach ($verifiedCustomers as $customer) {
            $this->upsertCustomer(
                email: $customer['email'],
                name: $customer['name'],
                hashedPassword: $hashedPassword,
                emailVerifiedAt: $now,
                lockedAt: null,
            );
        }

        if (app()->environment(['local', 'testing'])) {
            $this->upsertCustomer(
                email: 'customer.unverified@richie-cinema.example',
                name: 'Customer Belum Verifikasi',
                hashedPassword: $hashedPassword,
                emailVerifiedAt: null,
                lockedAt: null,
            );

            $this->upsertCustomer(
                email: 'customer.locked@richie-cinema.example',
                name: 'Customer Terkunci',
                hashedPassword: $hashedPassword,
                emailVerifiedAt: $now,
                lockedAt: $now,
            );
        }
    }

    private function upsertCustomer(
        string $email,
        string $name,
        string $hashedPassword,
        mixed $emailVerifiedAt,
        mixed $lockedAt,
    ): void {
        $user = User::query()->firstOrNew(['email' => $email]);
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => $hashedPassword,
            'role' => UserRole::Customer,
            'email_verified_at' => $emailVerifiedAt,
            'locked_at' => $lockedAt,
        ])->save();
    }
}
