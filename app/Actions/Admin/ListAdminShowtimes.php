<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Authorization\CinemaScope;
use App\Enums\BookingStatus;
use App\Http\Resources\Admin\AdminShowtimeResource;
use App\Models\Cinema;
use App\Models\Film;
use App\Models\Showtime;
use App\Models\Studio;
use App\Rules\DateWib;
use App\Support\EscapesLike;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

final class ListAdminShowtimes
{
    /**
     * @param  array{
     *     q: string|null,
     *     cinema: string|null,
     *     studio: string|null,
     *     film: string|null,
     *     date: string|null,
     *     period: string,
     *     page: int,
     *     per_page: int,
     *     sort: string,
     *     direction: string,
     * }  $params
     * @return array{
     *     showtimes: array{
     *         data: list<array<string, mixed>>,
     *         meta: array{page: int, per_page: int, total: int, last_page: int},
     *     },
     *     filters: array{
     *         q: string|null,
     *         cinema: string|null,
     *         studio: string|null,
     *         film: string|null,
     *         date: string|null,
     *         period: string,
     *         sort: string,
     *         direction: string,
     *         per_page: int,
     *     },
     *     cinemas: list<array{slug: string, name: string}>,
     *     studios: list<array{ulid: string, name: string, type: string, cinema_slug: string, cinema_name: string}>,
     *     films: list<array{slug: string, title: string}>,
     * }
     */
    public function handle(CinemaScope $scope, array $params): array
    {
        $sortColumn = match ($params['sort']) {
            'price_per_seat' => 'price_per_seat',
            'created_at' => 'created_at',
            default => 'starts_at',
        };
        $direction = $params['direction'] === 'desc' ? 'desc' : 'asc';

        $query = Showtime::query()
            ->forScope($scope)
            ->with([
                'cinema:id,slug,name',
                'studio:id,cinema_id,ulid,name,type',
                'film' => static fn ($filmQuery) => $filmQuery
                    ->withoutGlobalScope(SoftDeletingScope::class)
                    ->select(['id', 'slug', 'title', 'duration_minutes', 'age_rating', 'deleted_at']),
            ])
            ->withCount([
                'bookings as active_bookings_count' => static fn (Builder $bookingQuery): Builder => $bookingQuery->whereIn('status', [
                    BookingStatus::PendingPayment->value,
                    BookingStatus::Paid->value,
                ]),
            ]);

        if ($params['q'] !== null) {
            $pattern = EscapesLike::contains($params['q']);
            $query->where(static function (Builder $searchQuery) use ($pattern): void {
                $searchQuery
                    ->whereHas('film', static function (Builder $filmQuery) use ($pattern): void {
                        $filmQuery
                            ->withoutGlobalScope(SoftDeletingScope::class)
                            ->where('title', 'like', $pattern);
                    })
                    ->orWhereHas('studio', static function (Builder $studioQuery) use ($pattern): void {
                        $studioQuery->where('name', 'like', $pattern);
                    });
            });
        }

        if ($scope->isAll() && $params['cinema'] !== null) {
            $cinemaSlug = $params['cinema'];
            $query->whereHas('cinema', static function (Builder $cinemaQuery) use ($cinemaSlug): void {
                $cinemaQuery->where('slug', $cinemaSlug);
            });
        }

        if ($params['studio'] !== null) {
            $studioUlid = $params['studio'];
            $query->whereHas('studio', static function (Builder $studioQuery) use ($studioUlid): void {
                $studioQuery->where('ulid', $studioUlid);
            });
        }

        if ($params['film'] !== null) {
            $filmSlug = $params['film'];
            $query->whereHas('film', static function (Builder $filmQuery) use ($filmSlug): void {
                $filmQuery
                    ->withoutGlobalScope(SoftDeletingScope::class)
                    ->where('slug', $filmSlug);
            });
        }

        if ($params['date'] !== null) {
            $dayWib = DateWib::parse($params['date']);
            if ($dayWib !== null) {
                $dayStartUtc = $dayWib->startOfDay()->utc();
                $dayEndUtc = $dayWib->addDay()->startOfDay()->utc();
                $query->where('starts_at', '>=', $dayStartUtc)
                    ->where('starts_at', '<', $dayEndUtc);
            }
        }

        if ($params['period'] === 'upcoming') {
            $query->where('starts_at', '>=', now()->utc());
        } elseif ($params['period'] === 'past') {
            $query->where('starts_at', '<', now()->utc());
        }

        $paginator = $query
            ->orderBy($sortColumn, $direction)
            ->orderBy('id', $direction)
            ->paginate($params['per_page'], ['*'], 'page', $params['page']);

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

        $studios = array_values(
            Studio::query()
                ->forScope($scope)
                ->with('cinema:id,slug,name')
                ->orderBy('cinema_id')
                ->orderBy('name')
                ->get(['id', 'cinema_id', 'ulid', 'name', 'type'])
                ->map(static fn (Studio $studio): array => [
                    'ulid' => $studio->ulid,
                    'name' => $studio->name,
                    'type' => $studio->type->value,
                    'cinema_slug' => $studio->cinema->slug ?? '',
                    'cinema_name' => $studio->cinema->name ?? '',
                ])
                ->all(),
        );

        $films = array_values(
            Film::query()
                ->orderBy('title')
                ->get(['slug', 'title'])
                ->map(static fn (Film $film): array => [
                    'slug' => $film->slug,
                    'title' => $film->title,
                ])
                ->all(),
        );

        return [
            'showtimes' => [
                'data' => array_map(
                    static fn (Showtime $showtime): array => (new AdminShowtimeResource($showtime))->resolve(),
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
                'cinema' => $scope->isAll() ? $params['cinema'] : null,
                'studio' => $params['studio'],
                'film' => $params['film'],
                'date' => $params['date'],
                'period' => $params['period'],
                'sort' => $params['sort'],
                'direction' => $direction,
                'per_page' => $params['per_page'],
            ],
            'cinemas' => $cinemas,
            'studios' => $studios,
            'films' => $films,
        ];
    }
}
