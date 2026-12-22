<?php

declare(strict_types=1);

namespace App\Support;

final class CsvCellSanitizer
{
    /**
     * @var list<string>
     */
    private const array FORMULA_PREFIXES = ['=', '+', '-', '@', "\t", "\r", "\n"];

    public static function sanitize(string|int|float|null $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if ($value !== '' && in_array($value[0], self::FORMULA_PREFIXES, true)) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * @param  list<string|int|float|null>  $cells
     * @return list<string>
     */
    public static function sanitizeRow(array $cells): array
    {
        return array_map(
            static fn (string|int|float|null $cell): string => self::sanitize($cell),
            $cells,
        );
    }
}
