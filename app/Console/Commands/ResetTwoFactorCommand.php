<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Auth\ResetStaffTwoFactor;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ResetTwoFactorCommand extends Command
{
    protected $signature = 'richie:reset-2fa {email : Alamat email akun yang akan direset 2FA-nya}';

    protected $description = 'Mereset autentikasi dua faktor untuk akun tertentu sebagai pemulihan darurat';

    public function handle(ResetStaffTwoFactor $resetStaffTwoFactor): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error('Akun tidak ditemukan.');

            return self::FAILURE;
        }

        $resetStaffTwoFactor->handle($user);

        $this->info("Autentikasi dua faktor untuk {$user->email} sudah direset.");

        return self::SUCCESS;
    }
}
