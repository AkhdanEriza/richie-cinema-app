<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class RevokeUserSessions
{
    public function handle(User $user, ?Request $preserveCurrentRequest = null): void
    {
        $nowMs = now()->getTimestampMs();

        Cache::put(self::cacheKey($user->id), $nowMs, now()->addDays(15));

        if ($preserveCurrentRequest !== null && $preserveCurrentRequest->hasSession()) {
            $preserveCurrentRequest->session()->put('auth.session_issued_at_ms', $nowMs + 1);
        }
    }

    public static function invalidatedAtMs(int $userId): ?int
    {
        $value = Cache::get(self::cacheKey($userId));

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        return null;
    }

    private static function cacheKey(int $userId): string
    {
        return 'auth:sessions-invalidated-at:'.$userId;
    }
}
