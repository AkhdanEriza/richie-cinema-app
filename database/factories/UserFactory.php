<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\Cinema;
use App\Models\CinemaStaff;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ulid' => fn (): string => strtolower((string) Str::ulid()),
            'name' => Str::limit(fake()->name(), 120, ''),
            'email' => strtolower(fake()->unique()->safeEmail()),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => UserRole::Customer,
            'remember_token' => Str::random(10),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'locked_at' => null,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes): array => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the model has two-factor authentication configured.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes): array => [
            'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function withRole(UserRole $role): static
    {
        return $this->state(fn (array $attributes): array => [
            'role' => $role,
        ]);
    }

    public function locked(): static
    {
        return $this->state(fn (array $attributes): array => [
            'locked_at' => now(),
        ]);
    }

    public function customer(): static
    {
        return $this->withRole(UserRole::Customer);
    }

    public function superAdmin(): static
    {
        return $this->withRole(UserRole::SuperAdmin);
    }

    public function cinemaAdmin(?Cinema $cinema = null): static
    {
        return $this->withRole(UserRole::CinemaAdmin)
            ->afterCreating(function (User $user) use ($cinema): void {
                $targetCinema = $cinema ?? Cinema::factory()->create();
                $assignment = CinemaStaff::query()->create([
                    'user_id' => $user->id,
                    'cinema_id' => $targetCinema->id,
                ]);
                $user->setRelation('cinemaStaff', $assignment);
            });
    }

    public function validator(?Cinema $cinema = null): static
    {
        return $this->withRole(UserRole::Validator)
            ->afterCreating(function (User $user) use ($cinema): void {
                $targetCinema = $cinema ?? Cinema::factory()->create();
                $assignment = CinemaStaff::query()->create([
                    'user_id' => $user->id,
                    'cinema_id' => $targetCinema->id,
                ]);
                $user->setRelation('cinemaStaff', $assignment);
            });
    }
}
