<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

final class SimulationDisabled extends RuntimeException
{
    private function __construct(string $message)
    {
        parent::__construct($message);
    }

    public static function create(): self
    {
        $message = __('messages.payment.simulation_disabled');

        return new self(
            is_string($message) ? $message : 'messages.payment.simulation_disabled',
        );
    }

    public function render(Request $request): JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage()], 503);
        }

        abort(503, $this->getMessage());
    }
}
