<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Models\Cinema;
use App\Models\CinemaStaff;
use App\Models\User;
use App\Notifications\StaffInvitationNotification;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class CreateStaffAccount
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(
        User $actor,
        string $name,
        string $email,
        UserRole $role,
        Cinema $cinema,
        Request $request,
    ): User {
        if ($role !== UserRole::CinemaAdmin && $role !== UserRole::Validator) {
            throw new InvalidArgumentException('Akun staf baru hanya dapat dibuat sebagai Admin Bioskop atau Petugas Validasi.');
        }

        $user = DB::transaction(function () use ($actor, $name, $email, $role, $cinema, $request): User {
            $user = new User;
            $user->fill([
                'name' => $name,
                'email' => Str::lower(trim($email)),
            ]);
            $user->role = $role;
            $user->password = null;
            $user->email_verified_at = null;
            $user->save();

            CinemaStaff::query()->create([
                'user_id' => $user->id,
                'cinema_id' => $cinema->id,
            ]);

            $metadata = [
                'target_ulid' => $user->ulid,
                'role' => $role->value,
                'cinema_slug' => $cinema->slug,
            ];

            $this->auditLogger->log(
                category: AuditCategory::Data,
                event: 'data.staff_created',
                actor: $actor,
                subjectType: User::class,
                subjectId: $user->id,
                cinemaId: $cinema->id,
                request: $request,
                metadata: $metadata,
            );

            $this->auditLogger->log(
                category: AuditCategory::Auth,
                event: 'auth.staff_invited',
                actor: $actor,
                subjectType: User::class,
                subjectId: $user->id,
                cinemaId: $cinema->id,
                request: $request,
                metadata: $metadata,
            );

            return $user;
        });

        $user->notify(new StaffInvitationNotification);

        return $user;
    }
}
