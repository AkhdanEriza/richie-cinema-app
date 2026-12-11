<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Cinema;
use App\Models\CinemaStaff;
use App\Models\User;
use Database\Seeders\Support\DemoPassword;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoStaffSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction() || ! app()->environment(['local', 'testing'])) {
            return;
        }

        $hashedPassword = Hash::make(DemoPassword::resolve());
        $now = now()->utc();

        $superAdmin = User::query()->firstOrNew(['email' => 'superadmin@richie-cinema.example']);
        $superAdmin->forceFill([
            'name' => 'Super Admin Demo',
            'email' => 'superadmin@richie-cinema.example',
            'password' => $hashedPassword,
            'role' => UserRole::SuperAdmin,
            'email_verified_at' => $now,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'locked_at' => null,
        ])->save();

        $cinemasBySlug = Cinema::query()
            ->whereIn('slug', [
                'aeon-deltamas-xxi',
                'cgv-living-plaza-jababeka',
                'cinepolis-lippo-cikarang',
            ])
            ->get()
            ->keyBy('slug');

        $staffAccounts = [
            [
                'email' => 'admin.aeon@richie-cinema.example',
                'name' => 'Admin AEON Deltamas',
                'role' => UserRole::CinemaAdmin,
                'cinema_slug' => 'aeon-deltamas-xxi',
            ],
            [
                'email' => 'admin.cgv@richie-cinema.example',
                'name' => 'Admin CGV Jababeka',
                'role' => UserRole::CinemaAdmin,
                'cinema_slug' => 'cgv-living-plaza-jababeka',
            ],
            [
                'email' => 'admin.cinepolis@richie-cinema.example',
                'name' => 'Admin Cinepolis Lippo',
                'role' => UserRole::CinemaAdmin,
                'cinema_slug' => 'cinepolis-lippo-cikarang',
            ],
            [
                'email' => 'validator.aeon@richie-cinema.example',
                'name' => 'Validator AEON Deltamas',
                'role' => UserRole::Validator,
                'cinema_slug' => 'aeon-deltamas-xxi',
            ],
            [
                'email' => 'validator.cgv@richie-cinema.example',
                'name' => 'Validator CGV Jababeka',
                'role' => UserRole::Validator,
                'cinema_slug' => 'cgv-living-plaza-jababeka',
            ],
            [
                'email' => 'validator.cinepolis@richie-cinema.example',
                'name' => 'Validator Cinepolis Lippo',
                'role' => UserRole::Validator,
                'cinema_slug' => 'cinepolis-lippo-cikarang',
            ],
        ];

        foreach ($staffAccounts as $account) {
            /** @var Cinema|null $cinema */
            $cinema = $cinemasBySlug->get($account['cinema_slug']);

            if ($cinema === null) {
                continue;
            }

            $user = User::query()->firstOrNew(['email' => $account['email']]);
            $user->forceFill([
                'name' => $account['name'],
                'email' => $account['email'],
                'password' => $hashedPassword,
                'role' => $account['role'],
                'email_verified_at' => $now,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'locked_at' => null,
            ])->save();

            CinemaStaff::query()->updateOrCreate(
                ['user_id' => $user->id],
                ['cinema_id' => $cinema->id],
            );
        }
    }
}
