<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AuditCategory;
use App\Enums\BookingStatus;
use App\Exceptions\AdminRuleViolation;
use App\Models\Booking;
use App\Models\Cinema;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DisableCinema
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(User $actor, Cinema $cinema, Request $request): void
    {
        DB::transaction(function () use ($actor, $cinema, $request): void {
            $locked = Cinema::query()->whereKey($cinema->id)->lockForUpdate()->firstOrFail();

            if (! $locked->is_enabled) {
                return;
            }

            $activeBookings = Booking::query()
                ->where('cinema_id', $locked->id)
                ->whereIn('status', [BookingStatus::PendingPayment->value, BookingStatus::Paid->value])
                ->whereHas('showtime', static function (Builder $showtime): void {
                    $showtime->where('starts_at', '>=', now());
                })
                ->count();

            if ($activeBookings > 0) {
                throw AdminRuleViolation::cinemaHasActiveBookings($activeBookings);
            }

            $locked->forceFill(['is_enabled' => false])->save();

            $this->auditLogger->log(
                category: AuditCategory::Data,
                event: 'data.cinema_disabled',
                actor: $actor,
                subjectType: Cinema::class,
                subjectId: $locked->id,
                cinemaId: $locked->id,
                request: $request,
                metadata: ['slug' => $locked->slug],
            );
        });
    }
}
