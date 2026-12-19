<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Authorization\CinemaScope;
use App\Enums\BookingStatus;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Showtime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

final class GetAdminDashboard
{
    /**
     * @return array{
     *     upcoming_showtimes: list<array{
     *         ulid: string,
     *         starts_at: string,
     *         ends_at: string,
     *         price_per_seat: int,
     *         film_title: string,
     *         studio_name: string,
     *         studio_type: string,
     *         cinema_name: string,
     *         occupied_seats: int,
     *         total_seats: int,
     *         occupancy_percent: int,
     *         occupancy_status: string,
     *     }>,
     *     pending_bookings_count: int,
     *     today_sales: array{
     *         date_wib: string,
     *         revenue: int,
     *         tickets_sold: int,
     *         paid_bookings: int,
     *     },
     *     alerts: array{
     *         late_success_anomalies_7d: int,
     *         failed_logins_24h: int,
     *     }|null,
     * }
     */
    public function handle(CinemaScope $scope): array
    {
        $nowUtc = now()->toImmutable()->utc();
        $todayWib = $nowUtc->setTimezone('Asia/Jakarta');
        $todayStartUtc = $todayWib->startOfDay()->utc();
        $todayEndUtc = $todayWib->addDay()->startOfDay()->utc();

        $showtimes = Showtime::query()
            ->forScope($scope)
            ->where('starts_at', '>=', $nowUtc)
            ->where('starts_at', '<=', $nowUtc->addHours(24))
            ->with([
                'cinema:id,slug,name',
                'studio' => static function ($studioQuery): void {
                    $studioQuery
                        ->select(['id', 'cinema_id', 'ulid', 'name', 'type'])
                        ->withCount([
                            'seats as enabled_seats_count' => static function (Builder $seatQuery): void {
                                $seatQuery->where('is_enabled', true);
                            },
                        ]);
                },
                'film' => static function ($filmQuery): void {
                    $filmQuery
                        ->withoutGlobalScope(SoftDeletingScope::class)
                        ->select(['id', 'slug', 'title', 'duration_minutes', 'age_rating', 'deleted_at']);
                },
            ])
            ->withCount([
                'bookingSeats as occupied_seats_count' => static function (Builder $seatClaimQuery): void {
                    $seatClaimQuery->where('is_active', 1);
                },
            ])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->limit(15)
            ->get();

        $upcomingShowtimes = [];
        foreach ($showtimes as $showtime) {
            $attributes = $showtime->getAttributes();
            $occupied = (int) ($attributes['occupied_seats_count'] ?? 0);
            $studioAttributes = $showtime->studio?->getAttributes() ?? [];
            $totalSeats = (int) ($studioAttributes['enabled_seats_count'] ?? 0);
            $percent = $totalSeats > 0 ? min(100, (int) round(($occupied / $totalSeats) * 100)) : 0;

            $status = match (true) {
                $totalSeats > 0 && $occupied >= $totalSeats => 'full',
                $percent >= 75 => 'almost_full',
                $percent >= 30 => 'filling',
                $occupied > 0 => 'low',
                default => 'empty',
            };

            $upcomingShowtimes[] = [
                'ulid' => $showtime->ulid,
                'starts_at' => $showtime->starts_at->utc()->toIso8601String(),
                'ends_at' => $showtime->ends_at->utc()->toIso8601String(),
                'price_per_seat' => $showtime->price_per_seat,
                'film_title' => $showtime->film->title ?? 'Film dihapus',
                'studio_name' => $showtime->studio->name ?? '-',
                'studio_type' => $showtime->studio?->type->value ?? 'regular',
                'cinema_name' => $showtime->cinema->name ?? '-',
                'occupied_seats' => $occupied,
                'total_seats' => $totalSeats,
                'occupancy_percent' => $percent,
                'occupancy_status' => $status,
            ];
        }

        $pendingBookingsCount = Booking::query()
            ->forScope($scope)
            ->where('status', BookingStatus::PendingPayment->value)
            ->where('expires_at', '>', $nowUtc)
            ->count();

        $salesRow = Booking::query()
            ->forScope($scope)
            ->where('status', BookingStatus::Paid->value)
            ->where('paid_at', '>=', $todayStartUtc)
            ->where('paid_at', '<', $todayEndUtc)
            ->selectRaw('COALESCE(SUM(total_amount), 0) as revenue, COALESCE(SUM(seat_count), 0) as tickets_sold, COUNT(*) as paid_bookings')
            ->first();

        $salesAttributes = $salesRow?->getAttributes() ?? [];

        $alerts = null;
        if ($scope->isAll()) {
            $alertRow = AuditLog::query()
                ->where(static function (Builder $query) use ($nowUtc): void {
                    $query
                        ->where(static function (Builder $anomalyQuery) use ($nowUtc): void {
                            $anomalyQuery
                                ->where('event', 'payment.late_success_anomaly')
                                ->where('occurred_at', '>=', $nowUtc->subDays(7));
                        })
                        ->orWhere(static function (Builder $loginFailQuery) use ($nowUtc): void {
                            $loginFailQuery
                                ->where('event', 'auth.login_failed')
                                ->where('occurred_at', '>=', $nowUtc->subHours(24));
                        });
                })
                ->selectRaw(
                    'SUM(CASE WHEN event = ? AND occurred_at >= ? THEN 1 ELSE 0 END) as late_success_anomalies_7d,
                    SUM(CASE WHEN event = ? AND occurred_at >= ? THEN 1 ELSE 0 END) as failed_logins_24h',
                    [
                        'payment.late_success_anomaly',
                        $nowUtc->subDays(7),
                        'auth.login_failed',
                        $nowUtc->subHours(24),
                    ],
                )
                ->first();

            $alertAttributes = $alertRow?->getAttributes() ?? [];
            $alerts = [
                'late_success_anomalies_7d' => (int) ($alertAttributes['late_success_anomalies_7d'] ?? 0),
                'failed_logins_24h' => (int) ($alertAttributes['failed_logins_24h'] ?? 0),
            ];
        }

        return [
            'upcoming_showtimes' => $upcomingShowtimes,
            'pending_bookings_count' => $pendingBookingsCount,
            'today_sales' => [
                'date_wib' => $todayWib->format('Y-m-d'),
                'revenue' => (int) ($salesAttributes['revenue'] ?? 0),
                'tickets_sold' => (int) ($salesAttributes['tickets_sold'] ?? 0),
                'paid_bookings' => (int) ($salesAttributes['paid_bookings'] ?? 0),
            ],
            'alerts' => $alerts,
        ];
    }
}
