<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\AuditCategory;
use App\Http\Requests\ListQueryRequest;
use App\Rules\DateWib;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class AuditLogIndexRequest extends ListQueryRequest
{
    /**
     * @return non-empty-list<string>
     */
    protected function allowedSorts(): array
    {
        return ['occurred_at', 'category', 'event'];
    }

    protected function afterPrepareNormalization(): void
    {
        parent::afterPrepareNormalization();

        $validCategories = array_map(static fn (AuditCategory $c): string => $c->value, AuditCategory::cases());
        $rawCategory = $this->query('category');
        $categoryCandidate = is_string($rawCategory) ? strtolower(trim($rawCategory)) : '';
        $category = in_array($categoryCandidate, $validCategories, true) ? $categoryCandidate : null;

        $rawEvent = $this->query('event');
        $eventCandidate = is_string($rawEvent) ? strtolower(trim($rawEvent)) : '';
        $event = $eventCandidate !== '' && strlen($eventCandidate) <= 60 && preg_match('/^[a-z_]+\.[a-z_]+$/', $eventCandidate) === 1
            ? $eventCandidate
            : null;

        $rawActor = $this->query('actor');
        $actorCandidate = is_string($rawActor) ? strtolower(trim($rawActor)) : '';
        $actor = $actorCandidate !== '' && Str::isUlid($actorCandidate) ? $actorCandidate : null;

        $rawCinema = $this->query('cinema');
        $cinemaCandidate = is_string($rawCinema) ? strtolower(trim($rawCinema)) : '';
        $cinema = $cinemaCandidate !== '' && strlen($cinemaCandidate) <= 160 && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $cinemaCandidate) === 1
            ? $cinemaCandidate
            : null;

        $rawFrom = $this->query('from');
        $fromCandidate = is_string($rawFrom) ? trim($rawFrom) : '';
        $from = $fromCandidate !== '' && DateWib::parse($fromCandidate) !== null ? $fromCandidate : null;

        $rawTo = $this->query('to');
        $toCandidate = is_string($rawTo) ? trim($rawTo) : '';
        $to = $toCandidate !== '' && DateWib::parse($toCandidate) !== null ? $toCandidate : null;

        $this->merge([
            'category' => $category,
            'event' => $event,
            'actor' => $actor,
            'cinema' => $cinema,
            'from' => $from,
            'to' => $to,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $validCategories = array_map(static fn (AuditCategory $c): string => $c->value, AuditCategory::cases());

        return [
            ...$this->listQueryRules(),
            'category' => ['nullable', 'string', Rule::in($validCategories)],
            'event' => ['nullable', 'string', 'max:60'],
            'actor' => ['nullable', 'string', 'max:26'],
            'cinema' => ['nullable', 'string', 'max:160'],
            'from' => ['nullable', 'string', 'max:10'],
            'to' => ['nullable', 'string', 'max:10'],
        ];
    }
}
