<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Auth\RevokeUserSessions;
use App\Enums\AuditCategory;
use App\Models\User;
use App\Support\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class EnforceSessionPolicy
{
    private const CUSTOMER_IDLE_SECONDS = 7200;

    private const STAFF_IDLE_SECONDS = 1800;

    private const CUSTOMER_ABSOLUTE_SECONDS = 86400;

    private const STAFF_ABSOLUTE_SECONDS = 43200;

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $request->hasSession()) {
            return $next($request);
        }

        $session = $request->session();
        $viaRemember = Auth::guard('web')->viaRemember();

        if ($user->role->isStaff() && $viaRemember) {
            return $this->terminateSession($request, $user, 'staff_remember_forbidden');
        }

        $invalidatedAtMs = RevokeUserSessions::invalidatedAtMs($user->id);
        $issuedAtMs = $session->get('auth.session_issued_at_ms');

        if (! is_int($issuedAtMs)) {
            $issuedAtMs = now()->getTimestampMs();
            $session->put('auth.session_issued_at_ms', $issuedAtMs);
        }

        if ($invalidatedAtMs !== null && $issuedAtMs <= $invalidatedAtMs) {
            return $this->terminateSession($request, $user, 'session_revoked');
        }

        $nowTimestamp = now()->getTimestamp();

        $loggedInAt = $session->get('auth.logged_in_at');
        if (! is_int($loggedInAt)) {
            $loggedInAt = $nowTimestamp;
            $session->put('auth.logged_in_at', $loggedInAt);
        }

        $lastActivityAt = $session->get('auth.last_activity_at');
        if (! is_int($lastActivityAt)) {
            $lastActivityAt = $nowTimestamp;
            $session->put('auth.last_activity_at', $lastActivityAt);
        }

        $remembered = (bool) $session->get('auth.remembered', false)
            || ($viaRemember && $user->role->allowsRememberMe());

        $idleLimit = $user->role->isStaff()
            ? self::STAFF_IDLE_SECONDS
            : self::CUSTOMER_IDLE_SECONDS;

        $absoluteLimit = $user->role->isStaff()
            ? self::STAFF_ABSOLUTE_SECONDS
            : ($remembered ? null : self::CUSTOMER_ABSOLUTE_SECONDS);

        if (($nowTimestamp - $lastActivityAt) > $idleLimit) {
            return $this->terminateSession($request, $user, 'idle_timeout');
        }

        if ($absoluteLimit !== null && ($nowTimestamp - $loggedInAt) > $absoluteLimit) {
            return $this->terminateSession($request, $user, 'absolute_timeout');
        }

        $session->put('auth.last_activity_at', $nowTimestamp);

        return $next($request);
    }

    private function terminateSession(Request $request, User $user, string $reason): Response
    {
        $this->auditLogger->log(
            category: AuditCategory::Auth,
            event: 'auth.session_revoked',
            actor: $user,
            subjectType: User::class,
            subjectId: $user->id,
            request: $request,
            metadata: [
                'reason' => $reason,
            ],
        );

        $request->attributes->set('auth.skip_logout_audit', true);

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Sesi kamu sudah berakhir. Silakan masuk lagi.'], 401);
        }

        return redirect()
            ->route('login')
            ->with('status', 'Sesi kamu sudah berakhir. Silakan masuk lagi.');
    }
}
