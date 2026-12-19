<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Http\Requests\ListQueryRequest;
use App\Rules\DateWib;
use App\Rules\Slug;
use App\Support\InputNormalizer;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class ShowtimeIndexRequest extends ListQueryRequest
{
    /**
     * @var list<string>
     */
    private const array ALLOWED_PERIODS = ['all', 'upcoming', 'past'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return non-empty-list<string>
     */
    protected function allowedSorts(): array
    {
        return ['starts_at', 'price_per_seat', 'created_at'];
    }

    protected function defaultDirection(): string
    {
        return 'asc';
    }

    protected function afterPrepareNormalization(): void
    {
        parent::afterPrepareNormalization();

        $cinema = $this->user()?->role === UserRole::SuperAdmin
            ? InputNormalizer::validSlug($this->query('cinema'))
            : null;

        $rawStudio = $this->query('studio');
        $candidateStudio = is_string($rawStudio) ? strtolower(trim($rawStudio)) : '';
        $studio = $candidateStudio !== '' && Str::isUlid($candidateStudio) ? $candidateStudio : null;

        $film = InputNormalizer::validSlug($this->query('film'));

        $rawDate = $this->query('date');
        $candidateDate = is_string($rawDate) ? trim($rawDate) : '';
        $date = $candidateDate !== '' && DateWib::parse($candidateDate) !== null ? $candidateDate : null;

        $rawPeriod = $this->query('period');
        $candidatePeriod = is_string($rawPeriod) ? strtolower(trim($rawPeriod)) : '';
        $period = in_array($candidatePeriod, self::ALLOWED_PERIODS, true) ? $candidatePeriod : 'all';

        $this->merge([
            'cinema' => $cinema,
            'studio' => $studio,
            'film' => $film,
            'date' => $date,
            'period' => $period,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...$this->listQueryRules(),
            'cinema' => ['nullable', 'string', new Slug],
            'studio' => ['nullable', 'string', 'ulid'],
            'film' => ['nullable', 'string', new Slug],
            'date' => ['nullable', 'string', new DateWib],
            'period' => ['required', 'string', Rule::in(self::ALLOWED_PERIODS)],
        ];
    }
}
