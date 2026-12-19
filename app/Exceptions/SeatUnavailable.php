<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

final class SeatUnavailable extends RuntimeException
{
    /**
     * @param  list<string>  $conflicts
     */
    private function __construct(
        string $message,
        public readonly array $conflicts,
        public readonly ?string $showtimeUlid = null,
    ) {
        parent::__construct($message);
    }

    /**
     * @param  list<string>  $labels
     */
    public static function forLabels(array $labels, ?string $showtimeUlid = null): self
    {
        $sorted = array_values(array_unique($labels));
        sort($sorted, SORT_NATURAL);

        $message = __('messages.seats.taken', [
            'seats' => implode(', ', $sorted),
        ]);

        return new self(
            is_string($message) ? $message : 'messages.seats.taken',
            $sorted,
            $showtimeUlid,
        );
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $this->getMessage(),
                'errors' => [
                    'seats' => [$this->getMessage()],
                ],
                'conflicts' => $this->conflicts,
            ], 422);
        }

        $redirect = $this->showtimeUlid !== null
            ? to_route('showtimes.show', ['showtime' => $this->showtimeUlid], 303)
            : back(303);

        return $redirect
            ->withErrors(['seats' => $this->getMessage()])
            ->with('flash.error', $this->getMessage())
            ->with('flash.conflicts', $this->conflicts);
    }
}
