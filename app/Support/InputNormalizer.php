<?php

declare(strict_types=1);

namespace App\Support;

use App\Rules\DateWib;
use App\Rules\Slug;
use Carbon\CarbonImmutable;
use Normalizer;

final class InputNormalizer
{
    public static function text(mixed $value, bool $allowNewlines = false, bool $collapseSpaces = false): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        if ($allowNewlines) {
            $cleaned = str_replace(["\r\n", "\r"], "\n", $value);
            $cleaned = preg_replace('/(?:(?!\n)\p{Cc})+/u', '', $cleaned) ?? $cleaned;
        } else {
            $cleaned = preg_replace('/\p{Cc}+/u', '', $value) ?? $value;
        }

        if (class_exists(Normalizer::class)) {
            $normalized = Normalizer::normalize($cleaned, Normalizer::FORM_C);

            if (is_string($normalized)) {
                $cleaned = $normalized;
            }
        }

        $trimmed = trim($cleaned);

        if ($collapseSpaces && $trimmed !== '') {
            $collapsed = preg_replace('/[\p{Zs} ]+/u', ' ', $trimmed);
            $trimmed = is_string($collapsed) ? trim($collapsed) : $trimmed;
        }

        return $trimmed === '' ? null : $trimmed;
    }

    public static function singleLineText(mixed $value): ?string
    {
        return self::text($value, allowNewlines: false, collapseSpaces: true);
    }

    public static function multilineText(mixed $value): ?string
    {
        return self::text($value, allowNewlines: true, collapseSpaces: false);
    }

    public static function email(mixed $value): ?string
    {
        $cleaned = self::text($value);

        return $cleaned === null ? null : mb_strtolower($cleaned);
    }

    public static function slug(mixed $value): ?string
    {
        $cleaned = self::text($value);

        return $cleaned === null ? null : strtolower($cleaned);
    }

    public static function validSlug(mixed $value): ?string
    {
        $candidate = self::slug($value);

        return $candidate !== null && Slug::isValid($candidate) ? $candidate : null;
    }

    public static function catalogDate(mixed $value, int $maxDaysAhead): ?string
    {
        $trimmed = self::text($value);

        if ($trimmed === null) {
            return null;
        }

        $parsedDate = DateWib::parse($trimmed);

        if ($parsedDate === null) {
            return null;
        }

        $todayWib = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
        $maxDate = $todayWib->addDays($maxDaysAhead);

        if ($parsedDate->greaterThanOrEqualTo($todayWib) && $parsedDate->lessThanOrEqualTo($maxDate)) {
            return $trimmed;
        }

        return null;
    }

    public static function lowercase(mixed $value): ?string
    {
        $cleaned = self::text($value);

        return $cleaned === null ? null : mb_strtolower($cleaned);
    }

    public static function uppercase(mixed $value): ?string
    {
        $cleaned = self::text($value);

        return $cleaned === null ? null : mb_strtoupper($cleaned);
    }

    public static function ticketInput(mixed $value): ?string
    {
        $cleaned = self::text($value);

        if ($cleaned === null) {
            return null;
        }

        if (str_starts_with($cleaned, 'RC1.')) {
            return $cleaned;
        }

        $stripped = preg_replace('/[\s-]+/u', '', $cleaned);
        $normalized = is_string($stripped) ? mb_strtoupper($stripped) : mb_strtoupper($cleaned);

        return $normalized === '' ? null : $normalized;
    }

    public static function toInt(mixed $value): mixed
    {
        if (is_int($value)) {
            return $value;
        }

        if (! is_string($value)) {
            return $value;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        if (strlen($trimmed) <= 15 && preg_match('/^-?\d+\z/', $trimmed) === 1) {
            return (int) $trimmed;
        }

        return $trimmed;
    }

    public static function toBool(mixed $value): mixed
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === 1) {
            return true;
        }

        if ($value === 0) {
            return false;
        }

        if (! is_string($value)) {
            return $value;
        }

        $trimmed = strtolower(trim($value));

        if ($trimmed === '') {
            return null;
        }

        if ($trimmed === '1' || $trimmed === 'true') {
            return true;
        }

        if ($trimmed === '0' || $trimmed === 'false') {
            return false;
        }

        return $value;
    }
}
