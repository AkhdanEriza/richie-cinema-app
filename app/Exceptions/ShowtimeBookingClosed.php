<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

final class ShowtimeBookingClosed extends RuntimeException
{
    private function __construct(
        string $message,
        public readonly ?string $showtimeUlid = null,
        public readonly bool $showtimeDeleted = false,
    ) {
        parent::__construct($message);
    }

    public static function closed(int $closeMinutes, ?string $showtimeUlid = null, bool $showtimeDeleted = false): self
    {
        $message = __('messages.booking.closed', ['minutes' => $closeMinutes]);

        return new self(
            is_string($message) ? $message : 'messages.booking.closed',
            $showtimeUlid,
            $showtimeDeleted,
        );
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage()], 422);
        }

        if ($this->showtimeUlid !== null && ! $this->showtimeDeleted) {
            return to_route('showtimes.show', ['showtime' => $this->showtimeUlid], 303)
                ->with('flash.error', $this->getMessage());
        }

        return to_route('films.index', status: 303)
            ->with('flash.error', $this->getMessage());
    }
}
