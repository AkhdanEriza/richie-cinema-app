<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
final class AdminCustomerResource extends JsonResource
{
    public function __construct(User $resource)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        $payload = [
            'ulid' => $user->ulid,
            'name' => $user->name,
            'email' => $user->email,
            'is_verified' => $user->hasVerifiedEmail(),
            'email_verified_at' => $user->email_verified_at?->utc()->toIso8601String(),
            'is_locked' => $user->locked_at !== null,
            'locked_at' => $user->locked_at?->utc()->toIso8601String(),
            'created_at' => $user->created_at?->utc()->toIso8601String(),
        ];

        $attributes = $user->getAttributes();
        if (array_key_exists('bookings_count', $attributes)) {
            $payload['bookings_count'] = (int) $attributes['bookings_count'];
        }

        return $payload;
    }
}
