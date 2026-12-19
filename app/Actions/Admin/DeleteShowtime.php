<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\AuditCategory;
use App\Enums\BookingStatus;
use App\Exceptions\AdminRuleViolation;
use App\Models\Booking;
use App\Models\Showtime;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\CatalogCache;
use App\Support\ShowtimeAuditSnapshot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DeleteShowtime
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly CatalogCache $catalogCache,
    ) {}

    public function handle(User $actor, Showtime $showtime, Request $request): void
    {
        DB::transaction(function () use ($actor, $showtime, $request): void {
            $locked = Showtime::query()->whereKey($showtime->id)->lockForUpdate()->firstOrFail();

            $activeBookingsCount = Booking::query()
                ->where('showtime_id', $locked->id)
                ->whereIn('status', [
                    BookingStatus::PendingPayment->value,
                    BookingStatus::Paid->value,
                ])
                ->count();

            if ($activeBookingsCount > 0) {
                throw AdminRuleViolation::showtimeHasActiveBookingsForDelete($activeBookingsCount);
            }

            $before = ShowtimeAuditSnapshot::of($locked);
            $cinemaId = $locked->cinema_id;
            $filmId = $locked->film_id;

            $locked->delete();

            $this->auditLogger->log(
                category: AuditCategory::Data,
                event: 'data.showtime_deleted',
                actor: $actor,
                subjectType: Showtime::class,
                subjectId: $locked->id,
                cinemaId: $cinemaId,
                request: $request,
                metadata: ['before' => $before],
            );

            $this->catalogCache->invalidateShowtime($cinemaId, $filmId);
        }, 3);
    }
}
