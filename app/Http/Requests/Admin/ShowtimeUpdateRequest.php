<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Authorization\CinemaScope;
use App\Authorization\ScopedFinder;
use App\Http\Requests\BaseFormRequest;
use App\Models\Film;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\User;
use App\Rules\DateTimeWib;
use App\Rules\Money;
use App\Rules\NoShowtimeOverlap;
use App\Rules\Slug;
use App\Support\ShowtimeOverlapChecker;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class ShowtimeUpdateRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return list<string>
     */
    protected function lowercaseFields(): array
    {
        return ['film', 'studio'];
    }

    /**
     * @return list<string>
     */
    protected function integerFields(): array
    {
        return ['price_per_seat'];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(ScopedFinder $finder, ShowtimeOverlapChecker $overlapChecker): array
    {
        $user = $this->user();
        assert($user instanceof User);

        $scope = CinemaScope::for($user);

        $showtimeParam = $this->route('showtime');
        $showtimeUlid = is_string($showtimeParam) ? $showtimeParam : '';
        $showtime = $finder->findByUlid(Showtime::class, $scope, $showtimeUlid);
        $showtime->load([
            'studio:id,ulid',
            'film' => static fn ($filmQuery) => $filmQuery
                ->withoutGlobalScope(SoftDeletingScope::class)
                ->select(['id', 'slug', 'duration_minutes', 'release_date', 'deleted_at']),
        ]);

        $currentFilm = $showtime->film;
        $currentStudio = $showtime->studio;
        $currentStartsAtWib = $showtime->starts_at->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i');

        $submittedFilm = $this->input('film');
        $submittedStudio = $this->input('studio');
        $submittedStartsAt = $this->input('starts_at');

        $filmUnchanged = is_string($submittedFilm) && $currentFilm !== null && $submittedFilm === $currentFilm->slug;
        $studioUnchanged = is_string($submittedStudio) && $currentStudio !== null && $submittedStudio === $currentStudio->ulid;
        $startsAtUnchanged = is_string($submittedStartsAt) && $submittedStartsAt === $currentStartsAtWib;

        $scheduleChanged = ! ($filmUnchanged && $studioUnchanged && $startsAtUnchanged);

        $resolvedFilm = $filmUnchanged
            ? $currentFilm
            : (is_string($submittedFilm) && Slug::isValid($submittedFilm)
                ? Film::query()->where('slug', $submittedFilm)->first()
                : null);

        $resolvedStudio = $studioUnchanged
            ? $currentStudio
            : (is_string($submittedStudio) && Str::isUlid($submittedStudio)
                ? Studio::query()->forScope($scope)->where('ulid', $submittedStudio)->first()
                : null);

        $filmRules = ['required', 'string', new Slug];
        if (! $filmUnchanged) {
            $filmRules[] = Rule::exists('films', 'slug')->whereNull('deleted_at');
        }

        $maxDaysAhead = (int) config('richie_cinema.showtime_max_days_ahead', 90);
        $startsAtRules = $scheduleChanged
            ? [
                'required',
                'string',
                new DateTimeWib(
                    notInPast: true,
                    maxDaysAhead: $maxDaysAhead,
                    notBeforeDate: $resolvedFilm?->release_date,
                ),
                new NoShowtimeOverlap($resolvedStudio, $resolvedFilm, $overlapChecker, $showtime->id),
            ]
            : ['required', 'string', new DateTimeWib];

        return [
            'film' => $filmRules,
            'studio' => [
                'required',
                'string',
                'ulid',
                Rule::exists('studios', 'ulid')->where(static function (QueryBuilder $query) use ($scope): void {
                    if (! $scope->isAll()) {
                        $query->where('cinema_id', $scope->cinemaId());
                    }
                }),
            ],
            'starts_at' => $startsAtRules,
            'price_per_seat' => ['nullable', new Money],
            'updated_at' => ['required', 'string', 'max:40'],
        ];
    }
}
