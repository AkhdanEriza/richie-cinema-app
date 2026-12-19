<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

final class PendingBookingLimitReached extends RuntimeException
{
    private function __construct(
        string $message,
        public readonly ?string $showtimeUlid = null,
    ) {
        parent::__construct($message);
    }

    public static function forLimit(int $max, ?string $showtimeUlid = null): self
    {
        $message = __('messages.booking.pending_limit_reached', ['max' => $max]);

        return new self(
            is_string($message) ? $message : 'messages.booking.pending_limit_reached',
            $showtimeUlid,
        );
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage()], 422);
        }

        if ($this->showtimeUlid !== null) {
            return to_route('showtimes.show', ['showtime' => $this->showtimeUlid], 303)
                ->with('flash.error', $this->getMessage());
        }

        return back(303)->with('flash.error', $this->getMessage());
    }
}
