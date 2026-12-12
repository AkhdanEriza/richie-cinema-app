<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class ValidSeatLayout implements ValidationRule
{
    public function __construct(
        private readonly int $gridRows,
        private readonly int $gridCols,
        private readonly int $maxSeats = 400,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            $fail('validation.custom_rules.seat_layout_item')->translate();

            return;
        }

        if (count($value) > $this->maxSeats) {
            $fail('validation.custom_rules.seat_layout_max')->translate([
                'max' => (string) $this->maxSeats,
            ]);

            return;
        }

        $seenLabels = [];
        $seenPositions = [];

        foreach ($value as $seat) {
            if (! is_array($seat)) {
                $fail('validation.custom_rules.seat_layout_item')->translate();

                return;
            }

            $rowLabel = $seat['row_label'] ?? null;
            $number = $seat['number'] ?? null;
            $gridRow = $seat['grid_row'] ?? null;
            $gridCol = $seat['grid_col'] ?? null;
            $hasEnabled = array_key_exists('is_enabled', $seat);
            $isEnabled = $hasEnabled ? $seat['is_enabled'] : true;

            if (
                ! is_string($rowLabel)
                || strlen($rowLabel) > 3
                || preg_match('/^[A-Z]{1,3}\z/', $rowLabel) !== 1
                || ! is_int($number)
                || $number < 1
                || $number > 99
                || ! is_int($gridRow)
                || ! is_int($gridCol)
                || ($hasEnabled && ! is_bool($isEnabled))
            ) {
                $fail('validation.custom_rules.seat_layout_item')->translate();

                return;
            }

            if ($gridRow < 1 || $gridRow > $this->gridRows || $gridCol < 1 || $gridCol > $this->gridCols) {
                $fail('validation.custom_rules.seat_layout_bounds')->translate();

                return;
            }

            $label = $rowLabel.$number;

            if (isset($seenLabels[$label])) {
                $fail('validation.custom_rules.seat_layout_duplicate_label')->translate([
                    'label' => $label,
                ]);

                return;
            }

            $positionKey = $gridRow.':'.$gridCol;

            if (isset($seenPositions[$positionKey])) {
                $fail('validation.custom_rules.seat_layout_duplicate_position')->translate([
                    'row' => (string) $gridRow,
                    'col' => (string) $gridCol,
                ]);

                return;
            }

            $seenLabels[$label] = true;
            $seenPositions[$positionKey] = true;
        }
    }
}
