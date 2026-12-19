<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Authorization\CinemaScope;
use App\Http\Requests\BaseFormRequest;
use App\Models\Film;
use App\Models\Studio;
use App\Models\User;
use App\Rules\DateTimeWib;
use App\Rules\Money;
use App\Rules\NoShowtimeOverlap;
use App\Rules\Slug;
use App\Support\ShowtimeOverlapChecker;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class ShowtimeStoreRequest extends BaseFormRequest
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
    public function rules(ShowtimeOverlapChecker $overlapChecker): array
    {
        $user = $this->user();
        assert($user instanceof User);

        $scope = CinemaScope::for($user);

        $filmSlug = $this->input('film');
        $film = is_string($filmSlug) && Slug::isValid($filmSlug)
            ? Film::query()->where('slug', $filmSlug)->first()
            : null;

        $studioUlid = $this->input('studio');
        $studio = is_string($studioUlid) && Str::isUlid($studioUlid)
            ? Studio::query()->forScope($scope)->where('ulid', $studioUlid)->first()
            : null;

        $maxDaysAhead = (int) config('richie_cinema.showtime_max_days_ahead', 90);

        return [
            'film' => [
                'required',
                'string',
                new Slug,
                Rule::exists('films', 'slug')->whereNull('deleted_at'),
            ],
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
            'starts_at' => [
                'required',
                'string',
                new DateTimeWib(
                    notInPast: true,
                    maxDaysAhead: $maxDaysAhead,
                    notBeforeDate: $film?->release_date,
                ),
                new NoShowtimeOverlap($studio, $film, $overlapChecker),
            ],
            'price_per_seat' => ['nullable', new Money],
        ];
    }
}
