<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\BookingStatus;
use App\Http\Requests\ListQueryRequest;
use App\Rules\DateWib;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class BookingIndexRequest extends ListQueryRequest
{
    /**
     * @return non-empty-list<string>
     */
    protected function allowedSorts(): array
    {
        return ['created_at', 'total_amount', 'status', 'code'];
    }

    protected function afterPrepareNormalization(): void
    {
        parent::afterPrepareNormalization();

        $validStatuses = array_map(static fn (BookingStatus $status): string => $status->value, BookingStatus::cases());
        $rawStatus = $this->query('status');
        $statusCandidate = is_string($rawStatus) ? strtolower(trim($rawStatus)) : '';
        $status = in_array($statusCandidate, $validStatuses, true) ? $statusCandidate : null;

        $rawShowtime = $this->query('showtime');
        $showtimeCandidate = is_string($rawShowtime) ? strtolower(trim($rawShowtime)) : '';
        $showtime = $showtimeCandidate !== '' && Str::isUlid($showtimeCandidate) ? $showtimeCandidate : null;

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
            'status' => $status,
            'showtime' => $showtime,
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
        $validStatuses = array_map(static fn (BookingStatus $status): string => $status->value, BookingStatus::cases());

        return [
            ...$this->listQueryRules(),
            'status' => ['nullable', 'string', Rule::in($validStatuses)],
            'showtime' => ['nullable', 'string', 'max:26'],
            'cinema' => ['nullable', 'string', 'max:160'],
            'from' => ['nullable', 'string', 'max:10'],
            'to' => ['nullable', 'string', 'max:10'],
        ];
    }
}
