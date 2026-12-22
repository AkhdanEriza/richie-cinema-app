<?php

declare(strict_types=1);

namespace App\Policies\Concerns;

use App\Authorization\CinemaScope;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

trait ChecksAuthorizationScope
{
    protected function isCinemaAdminWithScope(User $user): bool
    {
        return $user->role === UserRole::CinemaAdmin && CinemaScope::forOrNull($user) !== null;
    }

    protected function isValidatorWithScope(User $user): bool
    {
        return $user->role === UserRole::Validator && CinemaScope::forOrNull($user) !== null;
    }

    protected function matchesAssignedCinema(User $user, int $cinemaId): bool
    {
        $scope = CinemaScope::forOrNull($user);

        return $scope !== null && $scope->allowsCinema($cinemaId);
    }

    protected function matchesOptionalCinemaId(User $user, ?int $cinemaId): bool
    {
        if ($user->role === UserRole::SuperAdmin) {
            return $cinemaId === null || $cinemaId > 0;
        }

        if ($user->role !== UserRole::CinemaAdmin) {
            return false;
        }

        $scope = CinemaScope::forOrNull($user);

        return $scope !== null && ($cinemaId === null || $scope->allowsCinema($cinemaId));
    }

    protected function matchesOptionalScope(User $user, ?CinemaScope $scope): bool
    {
        if ($user->role === UserRole::SuperAdmin) {
            return true;
        }

        if ($user->role !== UserRole::CinemaAdmin) {
            return false;
        }

        $assigned = CinemaScope::forOrNull($user);

        if ($assigned === null) {
            return false;
        }

        if ($scope === null) {
            return true;
        }

        return ! $scope->isAll() && $scope->cinemaId() === $assigned->cinemaId();
    }

    protected function matchesModelCinema(User $user, Model $model, string $column = 'cinema_id'): bool
    {
        $cinemaId = $this->extractModelCinemaId($model, $column);

        return $cinemaId !== null && $this->matchesAssignedCinema($user, $cinemaId);
    }

    protected function extractModelCinemaId(Model $model, string $column = 'cinema_id'): ?int
    {
        $attributes = $model->getAttributes();

        if (array_key_exists($column, $attributes) && is_numeric($attributes[$column])) {
            return (int) $attributes[$column] > 0 ? (int) $attributes[$column] : null;
        }

        if ($column === 'cinema_id') {
            foreach (['studio', 'booking', 'showtime'] as $relation) {
                if (! $model->relationLoaded($relation)) {
                    continue;
                }

                $related = $model->getRelation($relation);

                if (! $related instanceof Model) {
                    continue;
                }

                $relatedAttributes = $related->getAttributes();

                if (array_key_exists('cinema_id', $relatedAttributes) && is_numeric($relatedAttributes['cinema_id'])) {
                    return (int) $relatedAttributes['cinema_id'] > 0
                        ? (int) $relatedAttributes['cinema_id']
                        : null;
                }
            }

            $nestedBooking = $this->extractLoadedBookingViaSeat($model);

            if ($nestedBooking !== null) {
                $bookingAttributes = $nestedBooking->getAttributes();

                if (array_key_exists('cinema_id', $bookingAttributes) && is_numeric($bookingAttributes['cinema_id'])) {
                    return (int) $bookingAttributes['cinema_id'] > 0
                        ? (int) $bookingAttributes['cinema_id']
                        : null;
                }
            }
        }

        return null;
    }

    protected function isOwnedBy(User $user, Model $model): bool
    {
        if (! $user->exists || $user->id <= 0) {
            return false;
        }

        $attributes = $model->getAttributes();

        if (array_key_exists('user_id', $attributes) && is_numeric($attributes['user_id'])) {
            return (int) $attributes['user_id'] === $user->id;
        }

        $booking = $model->relationLoaded('booking')
            ? $model->getRelation('booking')
            : $this->extractLoadedBookingViaSeat($model);

        if ($booking instanceof Model) {
            $bookingAttributes = $booking->getAttributes();

            if (array_key_exists('user_id', $bookingAttributes) && is_numeric($bookingAttributes['user_id'])) {
                return (int) $bookingAttributes['user_id'] === $user->id;
            }
        }

        return false;
    }

    private function extractLoadedBookingViaSeat(Model $model): ?Model
    {
        if (! $model->relationLoaded('bookingSeat')) {
            return null;
        }

        $bookingSeat = $model->getRelation('bookingSeat');

        if (! $bookingSeat instanceof Model || ! $bookingSeat->relationLoaded('booking')) {
            return null;
        }

        $booking = $bookingSeat->getRelation('booking');

        return $booking instanceof Model ? $booking : null;
    }
}
