<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class PosterChoice implements ValidationRule
{
    /**
     * @var list<string>
     */
    private const array ALLOWED_EXTENSIONS = ['svg', 'webp', 'png', 'jpg', 'jpeg'];

    public function __construct(
        private readonly ?string $directory = null,
    ) {}

    /**
     * @return list<string>
     */
    public static function availableFiles(?string $directory = null): array
    {
        $resolvedDirectory = $directory ?? public_path('images/posters');

        if (! is_dir($resolvedDirectory)) {
            return [];
        }

        $entries = scandir($resolvedDirectory);

        if (! is_array($entries)) {
            return [];
        }

        $files = [];

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                continue;
            }

            $fullPath = $resolvedDirectory.DIRECTORY_SEPARATOR.$entry;

            if (! is_file($fullPath)) {
                continue;
            }

            $extension = strtolower(pathinfo($entry, PATHINFO_EXTENSION));

            if (in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
                $files[] = $entry;
            }
        }

        sort($files);

        return $files;
    }

    public static function toPublicPath(string $filename): string
    {
        return '/images/posters/'.$filename;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (
            ! is_string($value)
            || $value === ''
            || str_contains($value, '/')
            || str_contains($value, '\\')
            || str_contains($value, '..')
            || ! in_array($value, self::availableFiles($this->directory), true)
        ) {
            $fail('validation.custom_rules.poster_choice')->translate();
        }
    }
}
