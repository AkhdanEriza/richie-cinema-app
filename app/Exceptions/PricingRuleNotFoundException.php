<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\DayType;
use App\Enums\StudioType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

final class PricingRuleNotFoundException extends RuntimeException
{
    public static function forStudioAndDay(int $cinemaId, StudioType $studioType, DayType $dayType): self
    {
        return new self(sprintf(
            'Aturan harga tidak ditemukan untuk bioskop #%d (%s, %s).',
            $cinemaId,
            $studioType->value,
            $dayType->value,
        ));
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $this->getMessage(),
                'errors' => [
                    'price_per_seat' => [$this->getMessage()],
                ],
            ], 422);
        }

        return back()->withErrors([
            'price_per_seat' => $this->getMessage(),
        ])->withInput();
    }
}
