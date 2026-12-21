<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

final class IdempotencyKeyReuse extends RuntimeException
{
    private function __construct(
        string $message,
        public readonly ?string $bookingUlid = null,
    ) {
        parent::__construct($message);
    }

    public static function create(?string $bookingUlid = null): self
    {
        $message = __('messages.payment.idempotency_key_reuse');

        return new self(
            is_string($message) ? $message : 'messages.payment.idempotency_key_reuse',
            $bookingUlid,
        );
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage()], 422);
        }

        if ($this->bookingUlid !== null) {
            return to_route('bookings.show', ['booking' => $this->bookingUlid], 303)
                ->with('flash.error', $this->getMessage());
        }

        return back(303)->with('flash.error', $this->getMessage());
    }
}
