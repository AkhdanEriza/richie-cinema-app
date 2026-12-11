<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

final class ShortCode
{
    public const string ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    private const string BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function bookingCode(): string
    {
        return self::generate(8);
    }

    public static function ticketCode(): string
    {
        return self::generate(10);
    }

    public static function generate(int $length): string
    {
        $maxIndex = strlen(self::ALPHABET) - 1;
        $code = '';

        for ($i = 0; $i < $length; $i++) {
            $code .= self::ALPHABET[random_int(0, $maxIndex)];
        }

        return $code;
    }

    public static function ticketToken(string $ulid): string
    {
        $key = self::resolveTicketTokenKey();
        $digest = hash_hmac('sha256', 'v1:'.$ulid, $key, true);

        return self::base32Encode(substr($digest, 0, 20));
    }

    public static function ticketTokenHash(string $ulid): string
    {
        return hash('sha256', self::ticketToken($ulid));
    }

    private static function resolveTicketTokenKey(): string
    {
        $key = config('richie_cinema.ticket.token_key');

        if (is_string($key) && trim($key) !== '') {
            return $key;
        }

        if (! app()->isProduction()) {
            $appKey = config('app.key');

            if (is_string($appKey) && trim($appKey) !== '') {
                return $appKey;
            }
        }

        throw new RuntimeException('TICKET_TOKEN_KEY is not configured.');
    }

    private static function base32Encode(string $binary): string
    {
        $bits = 0;
        $value = 0;
        $output = '';
        $length = strlen($binary);

        for ($i = 0; $i < $length; $i++) {
            $value = ($value << 8) | ord($binary[$i]);
            $bits += 8;

            while ($bits >= 5) {
                $bits -= 5;
                $output .= self::BASE32_ALPHABET[($value >> $bits) & 0x1F];
            }
        }

        if ($bits > 0) {
            $output .= self::BASE32_ALPHABET[($value << (5 - $bits)) & 0x1F];
        }

        return $output;
    }
}
