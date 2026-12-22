<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Authorization\CinemaScope;
use App\Enums\BookingStatus;
use App\Enums\TicketStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use stdClass;

final class GetSalesReport
{
    /**
     * @var list<string>
     */
    public const array VIEWS = ['summary', 'films', 'cinemas', 'showtimes'];

    /**
     * @var array<string, list<string>>
     */
    public const array ALLOWED_SORTS = [
        'summary' => ['day'],
        'films' => ['revenue', 'tickets', 'showtimes_count', 'occupancy_percent', 'title'],
        'cinemas' => ['revenue', 'tickets', 'showtimes_count', 'occupancy_percent', 'name'],
        'showtimes' => ['starts_at', 'film_title', 'sold', 'revenue', 'occupancy'],
    ];

    /**
     * @param  array{
     *     from: string,
     *     to: string,
     *     cinema: string|null,
     *     film: string|null,
     *     studio_type: string|null,
     *     view: string,
     *     sort: string,
     *     direction: string,
     *     page: int,
     *     per_page: int,
     * }  $filters
     * @return array{
     *     view: string,
     *     filters: array{
     *         from: string,
     *         to: string,
     *         cinema: string|null,
     *         film: string|null,
     *         studio_type: string|null,
     *         sort: string,
     *         direction: string,
     *         per_page: int,
     *     },
     *     options: array{
     *         cinemas: list<array{slug: string, name: string}>,
     *         films: list<array{slug: string, title: string, is_deleted: bool}>,
     *         studio_types: list<array{value: string, label: string}>,
     *     },
     *     summary: array{
     *         revenue: int,
     *         tickets_sold: int,
     *         paid_orders: int,
     *         average_order_value: int,
     *         total_sold_showtimes: int,
     *         total_capacity: int,
     *         occupancy_percent: float,
     *         payment_conversion_percent: float|null,
     *         conversion_paid_count: int,
     *         conversion_finalized_count: int,
     *         attendance_rate_percent: float|null,
     *         used_tickets: int,
     *         issued_tickets: int,
     *     }|null,
     *     daily_series: list<array{day: string, revenue: int, tickets: int, orders: int}>,
     *     films_report: list<array{
     *         slug: string,
     *         title: string,
     *         is_deleted: bool,
     *         showtimes_count: int,
     *         tickets: int,
     *         orders: int,
     *         revenue: int,
     *         sold_showtimes: int,
     *         capacity: int,
     *         occupancy_percent: float,
     *     }>,
     *     top_films: list<array{
     *         slug: string,
     *         title: string,
     *         is_deleted: bool,
     *         showtimes_count: int,
     *         tickets: int,
     *         orders: int,
     *         revenue: int,
     *         sold_showtimes: int,
     *         capacity: int,
     *         occupancy_percent: float,
     *     }>,
     *     cinemas_report: list<array{
     *         slug: string,
     *         name: string,
     *         showtimes_count: int,
     *         tickets: int,
     *         orders: int,
     *         revenue: int,
     *         sold_showtimes: int,
     *         capacity: int,
     *         occupancy_percent: float,
     *     }>,
     *     showtimes_report: array{
     *         data: list<array{
     *             ulid: string,
     *             starts_at: string,
     *             showtime_is_deleted: bool,
     *             film_slug: string,
     *             film_title: string,
     *             film_is_deleted: bool,
     *             studio_name: string,
     *             studio_type: string,
     *             cinema_slug: string,
     *             cinema_name: string,
     *             capacity: int,
     *             sold: int,
     *             occupancy_percent: float,
     *             revenue: int,
     *         }>,
     *         meta: array{page: int, per_page: int, total: int, last_page: int},
     *     }|null,
     *     can_view_cinemas: bool,
     *     max_days: int,
     * }
     */
    public function handle(CinemaScope $scope, array $filters): array
    {
        $canViewCinemas = $scope->isAll();
        $view = $this->normalizeView($filters['view'], $canViewCinemas);
        $sort = $this->normalizeSort($view, $filters['sort']);
        $direction = $this->normalizeDirection($view, $filters['direction']);
        $perPage = in_array($filters['per_page'], [10, 20, 50], true) ? $filters['per_page'] : 20;
        $page = max(1, $filters['page']);

        [$startUtc, $endUtc, $fromWib, $toWib] = $this->periodBoundsUtc($filters['from'], $filters['to']);

        $cinemaRows = $canViewCinemas
            ? array_values(DB::table('cinemas')->select(['id', 'slug', 'name'])->orderBy('name')->get()->all())
            : [];

        $effectiveCinemaId = $scope->cinemaId();
        $appliedCinemaSlug = null;

        if ($canViewCinemas && $filters['cinema'] !== null) {
            foreach ($cinemaRows as $cinemaRow) {
                if ((string) $cinemaRow->slug === $filters['cinema']) {
                    $effectiveCinemaId = (int) $cinemaRow->id;
                    $appliedCinemaSlug = (string) $cinemaRow->slug;

                    break;
                }
            }
        }

        // Query Builder includes soft-deleted films so historical records remain filterable and visible.
        $filmRows = array_values(
            DB::table('films')
                ->select(['id', 'slug', 'title', 'deleted_at'])
                ->orderBy('title')
                ->get()
                ->all(),
        );

        $filterFilmId = null;
        $appliedFilmSlug = null;

        if ($filters['film'] !== null) {
            foreach ($filmRows as $filmRow) {
                if ((string) $filmRow->slug === $filters['film']) {
                    $filterFilmId = (int) $filmRow->id;
                    $appliedFilmSlug = (string) $filmRow->slug;

                    break;
                }
            }
        }

        $studioType = $filters['studio_type'];
        $maxDaysConfig = config('richie_cinema.report_max_days', 366);
        $maxDays = is_int($maxDaysConfig) ? $maxDaysConfig : 366;

        $summary = null;
        $dailySeries = [];
        $filmsReport = [];
        $topFilms = [];
        $cinemasReport = [];
        $showtimesReport = null;

        if ($view === 'summary') {
            $dailySeries = $this->buildDailySeries($fromWib, $toWib, $startUtc, $endUtc, $effectiveCinemaId, $filterFilmId, $studioType, $direction);
            $summary = $this->buildSummary($dailySeries, $startUtc, $endUtc, $effectiveCinemaId, $filterFilmId, $studioType);
        } elseif ($view === 'films') {
            $filmsReport = $this->buildFilmsReport($startUtc, $endUtc, $effectiveCinemaId, $filterFilmId, $studioType, $sort, $direction);
            $topFilms = $this->selectTopFilms($filmsReport);
        } elseif ($view === 'cinemas') {
            $cinemasReport = $this->buildCinemasReport($cinemaRows, $startUtc, $endUtc, $effectiveCinemaId, $appliedCinemaSlug, $filterFilmId, $studioType, $sort, $direction);
        } else {
            $showtimesReport = $this->buildShowtimesReport($startUtc, $endUtc, $effectiveCinemaId, $filterFilmId, $studioType, $sort, $direction, $page, $perPage);
        }

        return [
            'view' => $view,
            'filters' => [
                'from' => $filters['from'],
                'to' => $filters['to'],
                'cinema' => $appliedCinemaSlug,
                'film' => $appliedFilmSlug,
                'studio_type' => $studioType,
                'sort' => $sort,
                'direction' => $direction,
                'per_page' => $perPage,
            ],
            'options' => [
                'cinemas' => array_map(
                    static fn (stdClass $row): array => [
                        'slug' => (string) $row->slug,
                        'name' => (string) $row->name,
                    ],
                    $cinemaRows,
                ),
                'films' => array_map(
                    static fn (stdClass $row): array => [
                        'slug' => (string) $row->slug,
                        'title' => (string) $row->title,
                        'is_deleted' => $row->deleted_at !== null,
                    ],
                    $filmRows,
                ),
                'studio_types' => [
                    ['value' => 'regular', 'label' => 'Reguler'],
                    ['value' => 'premier', 'label' => 'Premier'],
                    ['value' => 'large_screen', 'label' => 'Layar Lebar'],
                ],
            ],
            'summary' => $summary,
            'daily_series' => $dailySeries,
            'films_report' => $filmsReport,
            'top_films' => $topFilms,
            'cinemas_report' => $cinemasReport,
            'showtimes_report' => $showtimesReport,
            'can_view_cinemas' => $canViewCinemas,
            'max_days' => $maxDays,
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable, 3: CarbonImmutable}
     */
    public function periodBoundsUtc(string $from, string $to): array
    {
        $fromWib = CarbonImmutable::createFromFormat('!Y-m-d', $from, 'Asia/Jakarta');
        $toWib = CarbonImmutable::createFromFormat('!Y-m-d', $to, 'Asia/Jakarta');

        assert($fromWib instanceof CarbonImmutable && $toWib instanceof CarbonImmutable);

        $fromStart = $fromWib->startOfDay();
        $toStart = $toWib->startOfDay();

        return [
            $fromStart->utc(),
            $toStart->addDay()->utc(),
            $fromStart,
            $toStart,
        ];
    }

    public function dailySalesQuery(
        CarbonImmutable $startUtc,
        CarbonImmutable $endUtc,
        ?int $cinemaId,
        ?int $filmId,
        ?string $studioType,
    ): QueryBuilder {
        $query = DB::table('bookings as b');

        if ($filmId !== null || $studioType !== null) {
            $query->join('showtimes as s', 's.id', '=', 'b.showtime_id');
        }

        if ($studioType !== null) {
            $query->join('studios as st', 'st.id', '=', 's.studio_id');
        }

        $query
            ->where('b.status', BookingStatus::Paid->value)
            ->where('b.paid_at', '>=', $startUtc->format('Y-m-d H:i:s'))
            ->where('b.paid_at', '<', $endUtc->format('Y-m-d H:i:s'));

        if ($cinemaId !== null) {
            $query->where('b.cinema_id', $cinemaId);
        }

        if ($filmId !== null) {
            $query->where('s.film_id', $filmId);
        }

        if ($studioType !== null) {
            $query->where('st.type', $studioType);
        }

        return $query
            ->selectRaw('DATE(b.paid_at + INTERVAL 7 HOUR) as day, COALESCE(SUM(b.total_amount), 0) as revenue, COALESCE(SUM(b.seat_count), 0) as tickets, COUNT(*) as orders')
            ->groupByRaw('DATE(b.paid_at + INTERVAL 7 HOUR)')
            ->orderBy('day');
    }

    public function showtimesReportQuery(
        CarbonImmutable $startUtc,
        CarbonImmutable $endUtc,
        ?int $cinemaId,
        ?int $filmId,
        ?string $studioType,
        string $sort,
        string $direction,
    ): QueryBuilder {
        $capacitySub = $this->studioCapacitySubquery();

        $query = DB::table('showtimes as s')
            ->join('films as f', 'f.id', '=', 's.film_id')
            ->join('studios as st', 'st.id', '=', 's.studio_id')
            ->join('cinemas as c', 'c.id', '=', 's.cinema_id')
            ->leftJoinSub($capacitySub, 'cap', static function (JoinClause $join): void {
                $join->on('cap.studio_id', '=', 's.studio_id');
            })
            ->leftJoin('bookings as b', static function (JoinClause $join): void {
                $join->on('b.showtime_id', '=', 's.id')
                    ->where('b.status', '=', BookingStatus::Paid->value);
            })
            ->where('s.starts_at', '>=', $startUtc->format('Y-m-d H:i:s'))
            ->where('s.starts_at', '<', $endUtc->format('Y-m-d H:i:s'));

        if ($cinemaId !== null) {
            $query->where('s.cinema_id', $cinemaId);
        }

        if ($filmId !== null) {
            $query->where('s.film_id', $filmId);
        }

        if ($studioType !== null) {
            $query->where('st.type', $studioType);
        }

        $query
            ->selectRaw(
                's.ulid, s.starts_at, s.deleted_at as showtime_deleted_at, '.
                'f.slug as film_slug, f.title as film_title, f.deleted_at as film_deleted_at, '.
                'st.name as studio_name, st.type as studio_type, '.
                'c.slug as cinema_slug, c.name as cinema_name, '.
                'COALESCE(cap.capacity, 0) as capacity, COALESCE(SUM(b.seat_count), 0) as sold, COALESCE(SUM(b.total_amount), 0) as revenue',
            )
            ->groupBy([
                's.id',
                's.ulid',
                's.starts_at',
                's.deleted_at',
                'f.slug',
                'f.title',
                'f.deleted_at',
                'st.name',
                'st.type',
                'c.slug',
                'c.name',
                'cap.capacity',
            ]);

        $safeDirection = $direction === 'desc' ? 'desc' : 'asc';
        $safeSort = $this->normalizeSort('showtimes', $sort);

        match ($safeSort) {
            'film_title' => $query->orderBy('f.title', $safeDirection),
            'sold' => $query->orderByRaw('COALESCE(SUM(b.seat_count), 0) '.$safeDirection),
            'revenue' => $query->orderByRaw('COALESCE(SUM(b.total_amount), 0) '.$safeDirection),
            'occupancy' => $query->orderByRaw('(COALESCE(SUM(b.seat_count), 0) / NULLIF(COALESCE(cap.capacity, 0), 0)) '.$safeDirection),
            default => $query->orderBy('s.starts_at', $safeDirection),
        };

        return $query->orderBy('s.id');
    }

    /**
     * @return list<array{day: string, revenue: int, tickets: int, orders: int}>
     */
    public function buildDailySeries(
        CarbonImmutable $fromWib,
        CarbonImmutable $toWib,
        CarbonImmutable $startUtc,
        CarbonImmutable $endUtc,
        ?int $cinemaId,
        ?int $filmId,
        ?string $studioType,
        string $direction = 'asc',
    ): array {
        $rows = $this->dailySalesQuery($startUtc, $endUtc, $cinemaId, $filmId, $studioType)->get();
        $indexed = [];

        foreach ($rows as $row) {
            $indexed[(string) $row->day] = [
                'revenue' => (int) $row->revenue,
                'tickets' => (int) $row->tickets,
                'orders' => (int) $row->orders,
            ];
        }

        $series = [];
        $cursor = $fromWib;

        while ($cursor->lte($toWib)) {
            $dayKey = $cursor->format('Y-m-d');
            $entry = $indexed[$dayKey] ?? null;

            $series[] = [
                'day' => $dayKey,
                'revenue' => $entry['revenue'] ?? 0,
                'tickets' => $entry['tickets'] ?? 0,
                'orders' => $entry['orders'] ?? 0,
            ];

            $cursor = $cursor->addDay();
        }

        return $direction === 'desc' ? array_reverse($series) : $series;
    }

    /**
     * @return list<array{
     *     slug: string,
     *     title: string,
     *     is_deleted: bool,
     *     showtimes_count: int,
     *     tickets: int,
     *     orders: int,
     *     revenue: int,
     *     sold_showtimes: int,
     *     capacity: int,
     *     occupancy_percent: float,
     * }>
     */
    public function buildFilmsReport(
        CarbonImmutable $startUtc,
        CarbonImmutable $endUtc,
        ?int $cinemaId,
        ?int $filmId,
        ?string $studioType,
        string $sort,
        string $direction,
    ): array {
        $salesQuery = DB::table('bookings as b')
            ->join('showtimes as s', 's.id', '=', 'b.showtime_id')
            ->join('films as f', 'f.id', '=', 's.film_id');

        if ($studioType !== null) {
            $salesQuery->join('studios as st', 'st.id', '=', 's.studio_id');
        }

        $salesQuery
            ->where('b.status', BookingStatus::Paid->value)
            ->where('b.paid_at', '>=', $startUtc->format('Y-m-d H:i:s'))
            ->where('b.paid_at', '<', $endUtc->format('Y-m-d H:i:s'));

        if ($cinemaId !== null) {
            $salesQuery->where('b.cinema_id', $cinemaId);
        }

        if ($filmId !== null) {
            $salesQuery->where('s.film_id', $filmId);
        }

        if ($studioType !== null) {
            $salesQuery->where('st.type', $studioType);
        }

        $salesRows = $salesQuery
            ->selectRaw('f.id, f.slug, f.title, f.deleted_at, COALESCE(SUM(b.total_amount), 0) as revenue, COALESCE(SUM(b.seat_count), 0) as tickets, COUNT(*) as orders')
            ->groupBy(['f.id', 'f.slug', 'f.title', 'f.deleted_at'])
            ->get();

        $paidByShowtime = $this->paidSeatsByShowtimeSubquery($startUtc, $endUtc, $cinemaId, $filmId, $studioType);
        $capacitySub = $this->studioCapacitySubquery();

        $showtimeQuery = DB::table('showtimes as s')
            ->join('films as f', 'f.id', '=', 's.film_id')
            ->leftJoinSub($capacitySub, 'cap', static function (JoinClause $join): void {
                $join->on('cap.studio_id', '=', 's.studio_id');
            })
            ->leftJoinSub($paidByShowtime, 'bs', static function (JoinClause $join): void {
                $join->on('bs.showtime_id', '=', 's.id');
            })
            ->where('s.starts_at', '>=', $startUtc->format('Y-m-d H:i:s'))
            ->where('s.starts_at', '<', $endUtc->format('Y-m-d H:i:s'));

        if ($studioType !== null) {
            $showtimeQuery->join('studios as st', 'st.id', '=', 's.studio_id')
                ->where('st.type', $studioType);
        }

        if ($cinemaId !== null) {
            $showtimeQuery->where('s.cinema_id', $cinemaId);
        }

        if ($filmId !== null) {
            $showtimeQuery->where('s.film_id', $filmId);
        }

        $showtimeRows = $showtimeQuery
            ->selectRaw('f.id, f.slug, f.title, f.deleted_at, COUNT(s.id) as showtimes_count, COALESCE(SUM(COALESCE(cap.capacity, 0)), 0) as total_capacity, COALESCE(SUM(bs.sold), 0) as sold_showtimes')
            ->groupBy(['f.id', 'f.slug', 'f.title', 'f.deleted_at'])
            ->get();

        $merged = [];

        foreach ($salesRows as $row) {
            $id = (int) $row->id;
            $merged[$id] = [
                'slug' => (string) $row->slug,
                'title' => (string) $row->title,
                'is_deleted' => $row->deleted_at !== null,
                'showtimes_count' => 0,
                'tickets' => (int) $row->tickets,
                'orders' => (int) $row->orders,
                'revenue' => (int) $row->revenue,
                'sold_showtimes' => 0,
                'capacity' => 0,
                'occupancy_percent' => 0.0,
            ];
        }

        foreach ($showtimeRows as $row) {
            $id = (int) $row->id;
            $capacity = (int) $row->total_capacity;
            $sold = (int) $row->sold_showtimes;
            $occupancy = $capacity > 0 ? round(($sold / $capacity) * 100, 1) : 0.0;

            if (! isset($merged[$id])) {
                $merged[$id] = [
                    'slug' => (string) $row->slug,
                    'title' => (string) $row->title,
                    'is_deleted' => $row->deleted_at !== null,
                    'showtimes_count' => (int) $row->showtimes_count,
                    'tickets' => 0,
                    'orders' => 0,
                    'revenue' => 0,
                    'sold_showtimes' => $sold,
                    'capacity' => $capacity,
                    'occupancy_percent' => $occupancy,
                ];

                continue;
            }

            $merged[$id]['showtimes_count'] = (int) $row->showtimes_count;
            $merged[$id]['sold_showtimes'] = $sold;
            $merged[$id]['capacity'] = $capacity;
            $merged[$id]['occupancy_percent'] = $occupancy;
        }

        $items = array_values($merged);
        $safeSort = $this->normalizeSort('films', $sort);
        $multiplier = $direction === 'asc' ? 1 : -1;

        usort($items, static function (array $a, array $b) use ($safeSort, $multiplier): int {
            $cmp = match ($safeSort) {
                'title' => strcasecmp($a['title'], $b['title']),
                'tickets' => $a['tickets'] <=> $b['tickets'],
                'showtimes_count' => $a['showtimes_count'] <=> $b['showtimes_count'],
                'occupancy_percent' => $a['occupancy_percent'] <=> $b['occupancy_percent'],
                default => $a['revenue'] <=> $b['revenue'],
            };

            if ($cmp === 0) {
                return strcasecmp($a['title'], $b['title']);
            }

            return $cmp * $multiplier;
        });

        return $items;
    }

    /**
     * @param  list<stdClass>  $cinemaRows
     * @return list<array{
     *     slug: string,
     *     name: string,
     *     showtimes_count: int,
     *     tickets: int,
     *     orders: int,
     *     revenue: int,
     *     sold_showtimes: int,
     *     capacity: int,
     *     occupancy_percent: float,
     * }>
     */
    public function buildCinemasReport(
        array $cinemaRows,
        CarbonImmutable $startUtc,
        CarbonImmutable $endUtc,
        ?int $cinemaId,
        ?string $appliedCinemaSlug,
        ?int $filmId,
        ?string $studioType,
        string $sort,
        string $direction,
    ): array {
        $salesQuery = DB::table('bookings as b');

        if ($filmId !== null || $studioType !== null) {
            $salesQuery->join('showtimes as s', 's.id', '=', 'b.showtime_id');
        }

        if ($studioType !== null) {
            $salesQuery->join('studios as st', 'st.id', '=', 's.studio_id');
        }

        $salesQuery
            ->where('b.status', BookingStatus::Paid->value)
            ->where('b.paid_at', '>=', $startUtc->format('Y-m-d H:i:s'))
            ->where('b.paid_at', '<', $endUtc->format('Y-m-d H:i:s'));

        if ($cinemaId !== null) {
            $salesQuery->where('b.cinema_id', $cinemaId);
        }

        if ($filmId !== null) {
            $salesQuery->where('s.film_id', $filmId);
        }

        if ($studioType !== null) {
            $salesQuery->where('st.type', $studioType);
        }

        $salesRows = $salesQuery
            ->selectRaw('b.cinema_id, COALESCE(SUM(b.total_amount), 0) as revenue, COALESCE(SUM(b.seat_count), 0) as tickets, COUNT(*) as orders')
            ->groupBy('b.cinema_id')
            ->get()
            ->keyBy('cinema_id');

        $paidByShowtime = $this->paidSeatsByShowtimeSubquery($startUtc, $endUtc, $cinemaId, $filmId, $studioType);
        $capacitySub = $this->studioCapacitySubquery();

        $showtimeQuery = DB::table('showtimes as s')
            ->leftJoinSub($capacitySub, 'cap', static function (JoinClause $join): void {
                $join->on('cap.studio_id', '=', 's.studio_id');
            })
            ->leftJoinSub($paidByShowtime, 'bs', static function (JoinClause $join): void {
                $join->on('bs.showtime_id', '=', 's.id');
            })
            ->where('s.starts_at', '>=', $startUtc->format('Y-m-d H:i:s'))
            ->where('s.starts_at', '<', $endUtc->format('Y-m-d H:i:s'));

        if ($studioType !== null) {
            $showtimeQuery->join('studios as st', 'st.id', '=', 's.studio_id')
                ->where('st.type', $studioType);
        }

        if ($cinemaId !== null) {
            $showtimeQuery->where('s.cinema_id', $cinemaId);
        }

        if ($filmId !== null) {
            $showtimeQuery->where('s.film_id', $filmId);
        }

        $showtimeRows = $showtimeQuery
            ->selectRaw('s.cinema_id, COUNT(s.id) as showtimes_count, COALESCE(SUM(COALESCE(cap.capacity, 0)), 0) as total_capacity, COALESCE(SUM(bs.sold), 0) as sold_showtimes')
            ->groupBy('s.cinema_id')
            ->get()
            ->keyBy('cinema_id');

        $items = [];

        foreach ($cinemaRows as $cinema) {
            $id = (int) $cinema->id;
            $slug = (string) $cinema->slug;

            if ($appliedCinemaSlug !== null && $slug !== $appliedCinemaSlug) {
                continue;
            }

            /** @var stdClass|null $sales */
            $sales = $salesRows->get($id);
            /** @var stdClass|null $showtime */
            $showtime = $showtimeRows->get($id);

            $capacity = $showtime !== null ? (int) $showtime->total_capacity : 0;
            $sold = $showtime !== null ? (int) $showtime->sold_showtimes : 0;

            $items[] = [
                'slug' => $slug,
                'name' => (string) $cinema->name,
                'showtimes_count' => $showtime !== null ? (int) $showtime->showtimes_count : 0,
                'tickets' => $sales !== null ? (int) $sales->tickets : 0,
                'orders' => $sales !== null ? (int) $sales->orders : 0,
                'revenue' => $sales !== null ? (int) $sales->revenue : 0,
                'sold_showtimes' => $sold,
                'capacity' => $capacity,
                'occupancy_percent' => $capacity > 0 ? round(($sold / $capacity) * 100, 1) : 0.0,
            ];
        }

        $safeSort = $this->normalizeSort('cinemas', $sort);
        $multiplier = $direction === 'asc' ? 1 : -1;

        usort($items, static function (array $a, array $b) use ($safeSort, $multiplier): int {
            $cmp = match ($safeSort) {
                'name' => strcasecmp($a['name'], $b['name']),
                'tickets' => $a['tickets'] <=> $b['tickets'],
                'showtimes_count' => $a['showtimes_count'] <=> $b['showtimes_count'],
                'occupancy_percent' => $a['occupancy_percent'] <=> $b['occupancy_percent'],
                default => $a['revenue'] <=> $b['revenue'],
            };

            if ($cmp === 0) {
                return strcasecmp($a['name'], $b['name']);
            }

            return $cmp * $multiplier;
        });

        return $items;
    }

    public function normalizeView(string $view, bool $canViewCinemas): string
    {
        if (! in_array($view, self::VIEWS, true)) {
            return 'summary';
        }

        if ($view === 'cinemas' && ! $canViewCinemas) {
            return 'summary';
        }

        return $view;
    }

    public function normalizeSort(string $view, string $sort): string
    {
        $allowed = self::ALLOWED_SORTS[$view] ?? self::ALLOWED_SORTS['summary'];

        return in_array($sort, $allowed, true) ? $sort : $allowed[0];
    }

    public function normalizeDirection(string $view, string $direction): string
    {
        if ($direction === 'asc' || $direction === 'desc') {
            return $direction;
        }

        return in_array($view, ['films', 'cinemas'], true) ? 'desc' : 'asc';
    }

    /**
     * @param  list<array{day: string, revenue: int, tickets: int, orders: int}>  $dailySeries
     * @return array{
     *     revenue: int,
     *     tickets_sold: int,
     *     paid_orders: int,
     *     average_order_value: int,
     *     total_sold_showtimes: int,
     *     total_capacity: int,
     *     occupancy_percent: float,
     *     payment_conversion_percent: float|null,
     *     conversion_paid_count: int,
     *     conversion_finalized_count: int,
     *     attendance_rate_percent: float|null,
     *     used_tickets: int,
     *     issued_tickets: int,
     * }
     */
    private function buildSummary(
        array $dailySeries,
        CarbonImmutable $startUtc,
        CarbonImmutable $endUtc,
        ?int $cinemaId,
        ?int $filmId,
        ?string $studioType,
    ): array {
        $revenue = 0;
        $ticketsSold = 0;
        $paidOrders = 0;

        foreach ($dailySeries as $point) {
            $revenue += $point['revenue'];
            $ticketsSold += $point['tickets'];
            $paidOrders += $point['orders'];
        }

        $averageOrderValue = $paidOrders > 0 ? (int) round($revenue / $paidOrders) : 0;

        $capacitySub = $this->studioCapacitySubquery();
        $paidByShowtime = $this->paidSeatsByShowtimeSubquery($startUtc, $endUtc, $cinemaId, $filmId, $studioType);

        $occupancyQuery = DB::table('showtimes as s')
            ->leftJoinSub($capacitySub, 'cap', static function (JoinClause $join): void {
                $join->on('cap.studio_id', '=', 's.studio_id');
            })
            ->leftJoinSub($paidByShowtime, 'bs', static function (JoinClause $join): void {
                $join->on('bs.showtime_id', '=', 's.id');
            })
            ->where('s.starts_at', '>=', $startUtc->format('Y-m-d H:i:s'))
            ->where('s.starts_at', '<', $endUtc->format('Y-m-d H:i:s'));

        if ($studioType !== null) {
            $occupancyQuery->join('studios as st', 'st.id', '=', 's.studio_id')
                ->where('st.type', $studioType);
        }

        if ($cinemaId !== null) {
            $occupancyQuery->where('s.cinema_id', $cinemaId);
        }

        if ($filmId !== null) {
            $occupancyQuery->where('s.film_id', $filmId);
        }

        /** @var stdClass|null $occupancyRow */
        $occupancyRow = $occupancyQuery
            ->selectRaw('COALESCE(SUM(COALESCE(cap.capacity, 0)), 0) as total_capacity, COALESCE(SUM(bs.sold), 0) as total_sold')
            ->first();

        $totalCapacity = $occupancyRow !== null ? (int) $occupancyRow->total_capacity : 0;
        $totalSoldShowtimes = $occupancyRow !== null ? (int) $occupancyRow->total_sold : 0;
        $occupancyPercent = $totalCapacity > 0 ? round(($totalSoldShowtimes / $totalCapacity) * 100, 1) : 0.0;

        $conversionQuery = DB::table('bookings as b');

        if ($filmId !== null || $studioType !== null) {
            $conversionQuery->join('showtimes as s', 's.id', '=', 'b.showtime_id');
        }

        if ($studioType !== null) {
            $conversionQuery->join('studios as st', 'st.id', '=', 's.studio_id');
        }

        $conversionQuery
            ->where('b.created_at', '>=', $startUtc->format('Y-m-d H:i:s'))
            ->where('b.created_at', '<', $endUtc->format('Y-m-d H:i:s'));

        if ($cinemaId !== null) {
            $conversionQuery->where('b.cinema_id', $cinemaId);
        }

        if ($filmId !== null) {
            $conversionQuery->where('s.film_id', $filmId);
        }

        if ($studioType !== null) {
            $conversionQuery->where('st.type', $studioType);
        }

        /** @var stdClass|null $conversionRow */
        $conversionRow = $conversionQuery
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN b.status = ? THEN 1 ELSE 0 END), 0) as paid_count, '.
                'COALESCE(SUM(CASE WHEN b.status IN (?, ?, ?) THEN 1 ELSE 0 END), 0) as finalized_count',
                [
                    BookingStatus::Paid->value,
                    BookingStatus::Paid->value,
                    BookingStatus::Expired->value,
                    BookingStatus::Cancelled->value,
                ],
            )
            ->first();

        $conversionPaid = $conversionRow !== null ? (int) $conversionRow->paid_count : 0;
        $conversionFinalized = $conversionRow !== null ? (int) $conversionRow->finalized_count : 0;
        $paymentConversionPercent = $conversionFinalized > 0
            ? round(($conversionPaid / $conversionFinalized) * 100, 1)
            : null;

        $nowUtc = now()->toImmutable()->utc()->format('Y-m-d H:i:s');
        $attendanceQuery = DB::table('tickets as t')
            ->join('booking_seats as bs', 'bs.id', '=', 't.booking_seat_id')
            ->join('bookings as b', 'b.id', '=', 'bs.booking_id')
            ->join('showtimes as s', 's.id', '=', 'b.showtime_id')
            ->where('b.status', BookingStatus::Paid->value)
            ->where('s.starts_at', '>=', $startUtc->format('Y-m-d H:i:s'))
            ->where('s.starts_at', '<', $endUtc->format('Y-m-d H:i:s'))
            ->where('s.ends_at', '<=', $nowUtc);

        if ($studioType !== null) {
            $attendanceQuery->join('studios as st', 'st.id', '=', 's.studio_id')
                ->where('st.type', $studioType);
        }

        if ($cinemaId !== null) {
            $attendanceQuery->where('s.cinema_id', $cinemaId);
        }

        if ($filmId !== null) {
            $attendanceQuery->where('s.film_id', $filmId);
        }

        /** @var stdClass|null $attendanceRow */
        $attendanceRow = $attendanceQuery
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN t.status = ? THEN 1 ELSE 0 END), 0) as used_tickets, COUNT(*) as issued_tickets',
                [TicketStatus::Used->value],
            )
            ->first();

        $usedTickets = $attendanceRow !== null ? (int) $attendanceRow->used_tickets : 0;
        $issuedTickets = $attendanceRow !== null ? (int) $attendanceRow->issued_tickets : 0;
        $attendanceRatePercent = $issuedTickets > 0
            ? round(($usedTickets / $issuedTickets) * 100, 1)
            : null;

        return [
            'revenue' => $revenue,
            'tickets_sold' => $ticketsSold,
            'paid_orders' => $paidOrders,
            'average_order_value' => $averageOrderValue,
            'total_sold_showtimes' => $totalSoldShowtimes,
            'total_capacity' => $totalCapacity,
            'occupancy_percent' => $occupancyPercent,
            'payment_conversion_percent' => $paymentConversionPercent,
            'conversion_paid_count' => $conversionPaid,
            'conversion_finalized_count' => $conversionFinalized,
            'attendance_rate_percent' => $attendanceRatePercent,
            'used_tickets' => $usedTickets,
            'issued_tickets' => $issuedTickets,
        ];
    }

    /**
     * @param  list<array{
     *     slug: string,
     *     title: string,
     *     is_deleted: bool,
     *     showtimes_count: int,
     *     tickets: int,
     *     orders: int,
     *     revenue: int,
     *     sold_showtimes: int,
     *     capacity: int,
     *     occupancy_percent: float,
     * }>  $filmsReport
     * @return list<array{
     *     slug: string,
     *     title: string,
     *     is_deleted: bool,
     *     showtimes_count: int,
     *     tickets: int,
     *     orders: int,
     *     revenue: int,
     *     sold_showtimes: int,
     *     capacity: int,
     *     occupancy_percent: float,
     * }>
     */
    private function selectTopFilms(array $filmsReport): array
    {
        $sorted = $filmsReport;

        usort($sorted, static function (array $a, array $b): int {
            $cmp = $b['revenue'] <=> $a['revenue'];

            return $cmp !== 0 ? $cmp : strcasecmp($a['title'], $b['title']);
        });

        return array_slice($sorted, 0, 10);
    }

    /**
     * @return array{
     *     data: list<array{
     *         ulid: string,
     *         starts_at: string,
     *         showtime_is_deleted: bool,
     *         film_slug: string,
     *         film_title: string,
     *         film_is_deleted: bool,
     *         studio_name: string,
     *         studio_type: string,
     *         cinema_slug: string,
     *         cinema_name: string,
     *         capacity: int,
     *         sold: int,
     *         occupancy_percent: float,
     *         revenue: int,
     *     }>,
     *     meta: array{page: int, per_page: int, total: int, last_page: int},
     * }
     */
    private function buildShowtimesReport(
        CarbonImmutable $startUtc,
        CarbonImmutable $endUtc,
        ?int $cinemaId,
        ?int $filmId,
        ?string $studioType,
        string $sort,
        string $direction,
        int $page,
        int $perPage,
    ): array {
        $paginator = $this->showtimesReportQuery($startUtc, $endUtc, $cinemaId, $filmId, $studioType, $sort, $direction)
            ->paginate($perPage, ['*'], 'page', $page);

        $data = [];

        foreach ($paginator->items() as $row) {
            $capacity = (int) $row->capacity;
            $sold = (int) $row->sold;
            $startsAtUtc = CarbonImmutable::parse((string) $row->starts_at, 'UTC');

            $data[] = [
                'ulid' => (string) $row->ulid,
                'starts_at' => $startsAtUtc->toIso8601String(),
                'showtime_is_deleted' => $row->showtime_deleted_at !== null,
                'film_slug' => (string) $row->film_slug,
                'film_title' => (string) $row->film_title,
                'film_is_deleted' => $row->film_deleted_at !== null,
                'studio_name' => (string) $row->studio_name,
                'studio_type' => (string) $row->studio_type,
                'cinema_slug' => (string) $row->cinema_slug,
                'cinema_name' => (string) $row->cinema_name,
                'capacity' => $capacity,
                'sold' => $sold,
                'occupancy_percent' => $capacity > 0 ? round(($sold / $capacity) * 100, 1) : 0.0,
                'revenue' => (int) $row->revenue,
            ];
        }

        return [
            'data' => $data,
            'meta' => [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }

    private function studioCapacitySubquery(): QueryBuilder
    {
        return DB::table('seats')
            ->selectRaw('studio_id, COUNT(*) as capacity')
            ->where('is_enabled', true)
            ->groupBy('studio_id');
    }

    /**
     * Aggregates paid seats per showtime first so studio capacity is never multiplied by multiple bookings.
     */
    private function paidSeatsByShowtimeSubquery(
        CarbonImmutable $startUtc,
        CarbonImmutable $endUtc,
        ?int $cinemaId,
        ?int $filmId,
        ?string $studioType,
    ): QueryBuilder {
        $query = DB::table('bookings as b')
            ->join('showtimes as s2', 's2.id', '=', 'b.showtime_id')
            ->where('b.status', BookingStatus::Paid->value)
            ->where('s2.starts_at', '>=', $startUtc->format('Y-m-d H:i:s'))
            ->where('s2.starts_at', '<', $endUtc->format('Y-m-d H:i:s'));

        if ($studioType !== null) {
            $query->join('studios as st2', 'st2.id', '=', 's2.studio_id')
                ->where('st2.type', $studioType);
        }

        if ($cinemaId !== null) {
            $query->where('s2.cinema_id', $cinemaId);
        }

        if ($filmId !== null) {
            $query->where('s2.film_id', $filmId);
        }

        return $query
            ->selectRaw('b.showtime_id, SUM(b.seat_count) as sold')
            ->groupBy('b.showtime_id');
    }
}
