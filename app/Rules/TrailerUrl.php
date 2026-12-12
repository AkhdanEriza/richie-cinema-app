<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class TrailerUrl implements ValidationRule
{
    /**
     * @var list<string>
     */
    private const array DEFAULT_ALLOWED_HOSTS = [
        'youtube.com',
        'www.youtube.com',
        'youtu.be',
        'vimeo.com',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (
            ! is_string($value)
            || $value === ''
            || strlen($value) > 255
            || preg_match('/[\s\p{Cc}]/u', $value) === 1
            || filter_var($value, FILTER_VALIDATE_URL) === false
        ) {
            $fail('validation.custom_rules.trailer_url')->translate();

            return;
        }

        $parsed = parse_url($value);

        if (! is_array($parsed)) {
            $fail('validation.custom_rules.trailer_url')->translate();

            return;
        }

        $scheme = isset($parsed['scheme']) ? strtolower($parsed['scheme']) : '';
        $host = isset($parsed['host']) ? strtolower($parsed['host']) : '';

        if (
            $scheme !== 'https'
            || $host === ''
            || isset($parsed['user'])
            || isset($parsed['pass'])
            || (isset($parsed['port']) && $parsed['port'] !== 443)
            || ! in_array($host, $this->allowedHosts(), true)
        ) {
            $fail('validation.custom_rules.trailer_url')->translate();
        }
    }

    /**
     * @return list<string>
     */
    private function allowedHosts(): array
    {
        $configured = config('richie_cinema.trailer_allowed_hosts');

        if (! is_array($configured)) {
            return self::DEFAULT_ALLOWED_HOSTS;
        }

        $hosts = [];

        foreach ($configured as $host) {
            if (is_string($host) && $host !== '') {
                $hosts[] = strtolower($host);
            }
        }

        return $hosts !== [] ? $hosts : self::DEFAULT_ALLOWED_HOSTS;
    }
}
