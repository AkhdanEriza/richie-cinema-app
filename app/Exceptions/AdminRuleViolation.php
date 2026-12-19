<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

final class AdminRuleViolation extends RuntimeException
{
    public static function filmHasUpcomingShowtimes(int $count): self
    {
        return new self(self::translate('messages.admin.film_has_upcoming_showtimes', $count));
    }

    public static function cinemaHasActiveBookings(int $count): self
    {
        return new self(self::translate('messages.admin.cinema_has_active_bookings', $count));
    }

    public static function studioHasShowtimes(int $count): self
    {
        return new self(self::translate('messages.admin.studio_has_showtimes', $count));
    }

    public static function studioTypeLockedByShowtimes(int $count): self
    {
        return new self(self::translate('messages.admin.studio_type_locked_by_showtimes', $count));
    }

    public static function studioGridTooSmallForSeats(int $maxRow, int $maxCol): self
    {
        $message = __('messages.admin.studio_grid_too_small_for_seats', [
            'row' => $maxRow,
            'col' => $maxCol,
        ]);

        return new self(is_string($message) ? $message : 'messages.admin.studio_grid_too_small_for_seats');
    }

    public static function studioHasUpcomingShowtimes(int $count): self
    {
        return new self(self::translate('messages.admin.studio_has_upcoming_showtimes', $count));
    }

    /**
     * @param  list<string>  $labels
     */
    public static function seatsReferencedByBookings(array $labels): self
    {
        $message = __('messages.admin.seats_referenced_by_bookings', [
            'seats' => implode(', ', $labels),
        ]);

        return new self(is_string($message) ? $message : 'messages.admin.seats_referenced_by_bookings');
    }

    /**
     * @param  list<string>  $labels
     */
    public static function seatsHaveActiveClaims(array $labels): self
    {
        $message = __('messages.admin.seats_have_active_claims', [
            'seats' => implode(', ', $labels),
        ]);

        return new self(is_string($message) ? $message : 'messages.admin.seats_have_active_claims');
    }

    public static function showtimeHasActiveBookingsForScheduleChange(int $count): self
    {
        return new self(self::translate('messages.admin.showtime_has_active_bookings_for_change', $count));
    }

    public static function showtimeHasActiveBookingsForDelete(int $count): self
    {
        return new self(self::translate('messages.admin.showtime_has_active_bookings_for_delete', $count));
    }

    public static function cannotModifyOwnAccount(): self
    {
        $message = __('messages.admin.cannot_modify_own_account');

        return new self(is_string($message) ? $message : 'messages.admin.cannot_modify_own_account');
    }

    public static function cannotLockOrDemoteLastSuperAdmin(): self
    {
        $message = __('messages.admin.cannot_lock_or_demote_last_super_admin');

        return new self(is_string($message) ? $message : 'messages.admin.cannot_lock_or_demote_last_super_admin');
    }

    public static function staffInvitationNotResendable(): self
    {
        $message = __('messages.admin.staff_invitation_not_resendable');

        return new self(is_string($message) ? $message : 'messages.admin.staff_invitation_not_resendable');
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage()], 422);
        }

        return back()->with('flash.error', $this->getMessage());
    }

    private static function translate(string $key, int $count): string
    {
        $message = __($key, ['count' => $count]);

        return is_string($message) ? $message : $key;
    }
}
