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
