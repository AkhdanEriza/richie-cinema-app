<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Authorization\CinemaScope;
use App\Enums\BookingStatus;
use App\Http\Resources\Admin\AdminBookingResource;
use App\Models\Booking;
use App\Models\Cinema;
use App\Rules\DateWib;
use App\Support\EscapesLike;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\DB;

final class ListAdminBookings
{
    /**
     * @param  array{
     *     q: string|null,
     *     status: string|null,
     *     showtime: string|null,
     *     cinema: string|null,
     *     from: string|null,
     *     to: string|null,
     *     page: int,
     *     per_page: int,
     *     sort: string,
     *     direction: string,
     * }  $params
     * @return array{
     *     bookings: array{
     *         data: list<array<string, mixed>>,
     *         meta: array{page: int, per_page: int, total: int, last_page: int},
     *     },
     *     filters: array{
     *         q: string|null,
     *         status: string|null,
     *         showtime: string|null,
     *         cinema: string|null,
     *         from: string|null,
     *         to: string|null,
     *         sort: string,
     *         direction: string,
     *         per_page: int,
     *     },
     *     statuses: list<string>,
     *     cinemas: list<array{slug: string, name: string}>,
     *     showtimes: list<array{ulid: string, starts_at: string, film_title: string, studio_name: string, cinema_name: string}>,
     * }
     */
    public function handle(CinemaScope $scope, array $params): array
    {
        $sortColumn = match ($params['sort']) {
            'total_amount' => 'total_amount',
            'status' => 'status',
            'code' => 'code',
            default => 'created_at',
        };
        $direction = $params['direction'] === 'asc' ? 'asc' : 'desc';

        $query = Booking::query()
            ->forScope($scope)
            ->with([
                'user:id,ulid,name,email',
                'cinema:id,slug,name,city',
                'showtime' => static function ($showtimeQuery): void {
                    $showtimeQuery
                        ->withoutGlobalScope(SoftDeletingScope::class)
                        ->select(['id', 'ulid', 'cinema_id', 'studio_id', 'film_id', 'starts_at', 'ends_at', 'deleted_at'])
                        ->with([
                            'studio:id,ulid,name,type',
                            'film' => static function ($filmQuery): void {
                                $filmQuery
                                    ->withoutGlobalScope(SoftDeletingScope::class)
                                    ->select(['id', 'slug', 'title', 'age_rating', 'duration_minutes', 'deleted_at']);
                            },
                        ]);
                },
                'bookingSeats' => static function ($seatClaimQuery): void {
                    $seatClaimQuery
                        ->select(['id', 'booking_id', 'seat_id'])
                        ->with('seat:id,row_label,number');
                },
            ]);

        if ($params['q'] !== null) {
            $normalizedCode = strtoupper((string) preg_replace('/[\s-]+/', '', $params['q']));

            if ($normalizedCode !== '') {
                $query->where('bookings.code', 'like', EscapesLike::contains($normalizedCode));
            }
        }

        if ($params['status'] !== null) {
            $query->where('bookings.status', $params['status']);
        }

        if ($params['showtime'] !== null) {
            $showtimeUlid = $params['showtime'];
            $query->whereHas('showtime', static function (Builder $showtimeQuery) use ($showtimeUlid): void {
                $showtimeQuery
                    ->withoutGlobalScope(SoftDeletingScope::class)
                    ->where('ulid', $showtimeUlid);
            });
        }

        if ($scope->isAll() && $params['cinema'] !== null) {
            $cinemaSlug = $params['cinema'];
            $query->whereHas('cinema', static function (Builder $cinemaQuery) use ($cinemaSlug): void {
                $cinemaQuery->where('slug', $cinemaSlug);
            });
        }

        if ($params['from'] !== null) {
            $fromWib = DateWib::parse($params['from']);
            if ($fromWib !== null) {
                $query->where('bookings.created_at', '>=', $fromWib->startOfDay()->utc());
            }
        }

        if ($params['to'] !== null) {
            $toWib = DateWib::parse($params['to']);
            if ($toWib !== null) {
                $query->where('bookings.created_at', '<', $toWib->addDay()->startOfDay()->utc());
            }
        }

        $paginator = $query
            ->orderBy($sortColumn, $direction)
            ->orderBy('id', $direction)
            ->paginate($params['per_page'], ['*'], 'page', $params['page']);

        $includeCustomerDetails = $scope->isAll();

        $cinemas = $scope->isAll()
            ? array_values(
                Cinema::query()
                    ->orderBy('name')
                    ->get(['slug', 'name'])
                    ->map(static fn (Cinema $cinema): array => [
                        'slug' => $cinema->slug,
                        'name' => $cinema->name,
                    ])
                    ->all(),
            )
            : [];

        $showtimes = $this->loadShowtimeOptions($scope, $params['showtime']);
        $statuses = array_map(static fn (BookingStatus $status): string => $status->value, BookingStatus::cases());

        return [
            'bookings' => [
                'data' => array_map(
                    static fn (Booking $booking): array => (new AdminBookingResource($booking))
                        ->withCustomerDetails($includeCustomerDetails)
                        ->resolve(),
                    array_values($paginator->items()),
                ),
                'meta' => [
                    'page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                ],
            ],
            'filters' => [
                'q' => $params['q'],
                'status' => $params['status'],
                'showtime' => $params['showtime'],
                'cinema' => $scope->isAll() ? $params['cinema'] : null,
                'from' => $params['from'],
                'to' => $params['to'],
                'sort' => $params['sort'],
                'direction' => $direction,
                'per_page' => $params['per_page'],
            ],
            'statuses' => $statuses,
            'cinemas' => $cinemas,
            'showtimes' => $showtimes,
        ];
    }

    /**
     * @return list<array{ulid: string, starts_at: string, film_title: string, studio_name: string, cinema_name: string}>
     */
    private function loadShowtimeOptions(CinemaScope $scope, ?string $selectedUlid): array
    {
        $baseQuery = static function () use ($scope) {
            $query = DB::table('showtimes')
                ->join('films', 'films.id', '=', 'showtimes.film_id')
                ->join('studios', 'studios.id', '=', 'showtimes.studio_id')
                ->join('cinemas', 'cinemas.id', '=', 'showtimes.cinema_id')
                ->select([
                    'showtimes.ulid',
                    'showtimes.starts_at',
                    'films.title as film_title',
                    'studios.name as studio_name',
                    'cinemas.name as cinema_name',
                ]);

            if (! $scope->isAll()) {
                $query->where('showtimes.cinema_id', $scope->cinemaId());
            }

            return $query;
        };

        $rows = $baseQuery()
            ->orderByDesc('showtimes.starts_at')
            ->orderByDesc('showtimes.id')
            ->limit(50)
            ->get();

        $options = [];
        $hasSelected = false;

        foreach ($rows as $row) {
            $ulid = (string) $row->ulid;
            if ($selectedUlid !== null && strcasecmp($ulid, $selectedUlid) === 0) {
                $hasSelected = true;
            }

            $options[] = [
                'ulid' => $ulid,
                'starts_at' => CarbonImmutable::parse((string) $row->starts_at, 'UTC')->toIso8601String(),
                'film_title' => (string) $row->film_title,
                'studio_name' => (string) $row->studio_name,
                'cinema_name' => (string) $row->cinema_name,
            ];
        }

        if ($selectedUlid !== null && ! $hasSelected) {
            $selectedRow = $baseQuery()
                ->where('showtimes.ulid', $selectedUlid)
                ->first();

            if ($selectedRow !== null) {
                array_unshift($options, [
                    'ulid' => (string) $selectedRow->ulid,
                    'starts_at' => CarbonImmutable::parse((string) $selectedRow->starts_at, 'UTC')->toIso8601String(),
                    'film_title' => (string) $selectedRow->film_title,
                    'studio_name' => (string) $selectedRow->studio_name,
                    'cinema_name' => (string) $selectedRow->cinema_name,
                ]);
            }
        }

        return $options;
    }
}
