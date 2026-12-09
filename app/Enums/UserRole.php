<?php

declare(strict_types=1);

namespace App\Enums;

enum UserRole: string
{
    case Customer = 'customer';
    case Validator = 'validator';
    case CinemaAdmin = 'cinema_admin';
    case SuperAdmin = 'super_admin';

    public function isStaff(): bool
    {
        return match ($this) {
            self::Validator, self::CinemaAdmin, self::SuperAdmin => true,
            self::Customer => false,
        };
    }

    public function requiresTwoFactor(): bool
    {
        return match ($this) {
            self::CinemaAdmin, self::SuperAdmin => true,
            self::Customer, self::Validator => false,
        };
    }

    public function allowsRememberMe(): bool
    {
        return $this === self::Customer;
    }

    public function allowsSocialLogin(): bool
    {
        return $this === self::Customer;
    }
}
