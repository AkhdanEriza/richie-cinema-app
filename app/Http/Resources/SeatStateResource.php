<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\SeatState;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{label: string, row: int, col: int, state: SeatState} $resource
 */
final class SeatStateResource extends JsonResource
{
    /**
     * @return array{label: string, row: int, col: int, state: string}
     */
    public function toArray(Request $request): array
    {
        /** @var array{label: string, row: int, col: int, state: SeatState} $seat */
        $seat = $this->resource;

        return self::format(
            label: $seat['label'],
            row: $seat['row'],
            col: $seat['col'],
            state: $seat['state'],
        );
    }

    /**
     * @return array{label: string, row: int, col: int, state: string}
     */
    public static function format(
        string $label,
        int $row,
        int $col,
        SeatState $state,
    ): array {
        return [
            'label' => $label,
            'row' => $row,
            'col' => $col,
            'state' => $state->value,
        ];
    }
}
