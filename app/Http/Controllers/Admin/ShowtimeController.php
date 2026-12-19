<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\CreateShowtime;
use App\Actions\Admin\DeleteShowtime;
use App\Actions\Admin\GetShowtimeFormOptions;
use App\Actions\Admin\ListAdminShowtimes;
use App\Actions\Admin\UpdateShowtime;
use App\Authorization\CinemaScope;
use App\Authorization\ScopedFinder;
use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ShowtimeIndexRequest;
use App\Http\Requests\Admin\ShowtimeStoreRequest;
use App\Http\Requests\Admin\ShowtimeUpdateRequest;
use App\Http\Resources\Admin\AdminShowtimeResource;
use App\Models\Film;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Rules\DateTimeWib;
use App\Rules\DateWib;
use App\Support\AdminPageContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class ShowtimeController extends Controller
{
    public function index(
        ShowtimeIndexRequest $request,
        ListAdminShowtimes $listShowtimes,
        AdminPageContext $context,
    ): Response {
        Gate::authorize('viewAny', Showtime::class);

        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);

        /** @var array{q: string|null, cinema: string|null, studio: string|null, film: string|null, date: string|null, period: string, page: int, per_page: int, sort: string, direction: string} $validated */
        $validated = $request->validated();

        return Inertia::render('admin/showtimes/index', [
            ...$listShowtimes->handle($scope, $validated),
            'admin' => $context->forUser($actor),
        ]);
    }

    public function create(
        Request $request,
        GetShowtimeFormOptions $formOptions,
        AdminPageContext $context,
    ): Response {
        Gate::authorize('create', Showtime::class);

        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);
        $previewStudio = $this->validUlidQuery($request->query('studio'));
        $previewDate = $this->validDateQuery($request->query('date'));

        return Inertia::render('admin/showtimes/form', [
            'showtime' => null,
            'options' => $formOptions->handle($scope, null, $previewStudio, $previewDate),
            'admin' => $context->forUser($actor),
        ]);
    }

    public function store(
        ShowtimeStoreRequest $request,
        ScopedFinder $finder,
        CreateShowtime $createShowtime,
    ): RedirectResponse {
        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);

        /** @var array{film: string, studio: string, starts_at: string, price_per_seat?: int|null} $validated */
        $validated = $request->validated();

        $studio = $finder->findByUlid(Studio::class, $scope, $validated['studio']);
        $film = Film::query()->where('slug', $validated['film'])->firstOrFail();

        Gate::authorize('create', [Showtime::class, $studio->cinema_id]);

        $startsAtUtc = DateTimeWib::parseToUtc($validated['starts_at']);
        assert($startsAtUtc instanceof CarbonImmutable);

        $createShowtime->handle(
            $studio,
            $film,
            $startsAtUtc,
            $validated['price_per_seat'] ?? null,
            $actor,
            $request,
        );

        return to_route('admin.showtimes.index')->with('flash.success', __('messages.admin.showtime_created'));
    }

    public function edit(
        Request $request,
        string $showtime,
        ScopedFinder $finder,
        GetShowtimeFormOptions $formOptions,
        AdminPageContext $context,
    ): Response {
        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);
        $model = $finder->findByUlid(Showtime::class, $scope, $showtime);

        Gate::authorize('update', $model);

        $model->load([
            'cinema:id,slug,name',
            'studio:id,cinema_id,ulid,name,type',
            'film' => static fn ($filmQuery) => $filmQuery
                ->withoutGlobalScope(SoftDeletingScope::class)
                ->select(['id', 'slug', 'title', 'duration_minutes', 'age_rating', 'deleted_at']),
        ]);
        $model->loadCount([
            'bookings as active_bookings_count' => static fn (Builder $bookingQuery): Builder => $bookingQuery->whereIn('status', [
                BookingStatus::PendingPayment->value,
                BookingStatus::Paid->value,
            ]),
        ]);

        $previewStudio = $this->validUlidQuery($request->query('studio'));
        $previewDate = $this->validDateQuery($request->query('date'));

        return Inertia::render('admin/showtimes/form', [
            'showtime' => (new AdminShowtimeResource($model))->resolve(),
            'options' => $formOptions->handle($scope, $model, $previewStudio, $previewDate),
            'admin' => $context->forUser($actor),
        ]);
    }

    public function update(
        ShowtimeUpdateRequest $request,
        string $showtime,
        ScopedFinder $finder,
        UpdateShowtime $updateShowtime,
    ): RedirectResponse {
        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);
        $model = $finder->findByUlid(Showtime::class, $scope, $showtime);

        Gate::authorize('update', $model);

        /** @var array{film: string, studio: string, starts_at: string, price_per_seat?: int|null, updated_at: string} $validated */
        $validated = $request->validated();

        $targetStudio = $finder->findByUlid(Studio::class, $scope, $validated['studio']);

        $currentFilm = Film::withTrashed()->find($model->film_id);
        $targetFilm = ($currentFilm instanceof Film && $currentFilm->slug === $validated['film'])
            ? $currentFilm
            : Film::query()->where('slug', $validated['film'])->firstOrFail();

        $currentStartsAtWib = $model->starts_at->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i');
        $startsAtUtc = $validated['starts_at'] === $currentStartsAtWib
            ? $model->starts_at->utc()
            : DateTimeWib::parseToUtc($validated['starts_at']);
        assert($startsAtUtc instanceof CarbonImmutable);

        $updateShowtime->handle(
            $actor,
            $model,
            $targetStudio,
            $targetFilm,
            $startsAtUtc,
            $validated['price_per_seat'] ?? null,
            $validated['updated_at'],
            $request,
        );

        return to_route('admin.showtimes.index')->with('flash.success', __('messages.admin.showtime_updated'));
    }

    public function destroy(
        Request $request,
        string $showtime,
        ScopedFinder $finder,
        DeleteShowtime $deleteShowtime,
    ): RedirectResponse {
        $actor = $request->user();
        assert($actor instanceof User);

        $scope = CinemaScope::for($actor);
        $model = $finder->findByUlid(Showtime::class, $scope, $showtime);

        Gate::authorize('delete', $model);

        $deleteShowtime->handle($actor, $model, $request);

        return to_route('admin.showtimes.index')->with('flash.success', __('messages.admin.showtime_deleted'));
    }

    private function validUlidQuery(mixed $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }

        $candidate = strtolower(trim($raw));

        return $candidate !== '' && Str::isUlid($candidate) ? $candidate : null;
    }

    private function validDateQuery(mixed $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }

        $candidate = trim($raw);

        return $candidate !== '' && DateWib::parse($candidate) !== null ? $candidate : null;
    }
}
