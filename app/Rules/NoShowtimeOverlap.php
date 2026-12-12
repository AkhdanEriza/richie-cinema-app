<?php

declare(strict_types=1);

namespace App\Rules;

use App\Exceptions\ShowtimeOverlapException;
use App\Models\Film;
use App\Models\Studio;
use App\Support\ShowtimeOverlapChecker;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class NoShowtimeOverlap implements ValidationRule
{
    public function __construct(
        private readonly ?Studio $studio,
        private readonly ?Film $film,
        private readonly ShowtimeOverlapChecker $overlapChecker,
        private readonly ?int $ignoreShowtimeId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->studio === null || $this->film === null || ! is_string($value)) {
            return;
        }

        $startsAtUtc = DateTimeWib::parseToUtc($value);

        if ($startsAtUtc === null) {
            return;
        }

        $endsAtUtc = $startsAtUtc->addMinutes($this->film->duration_minutes);
        $conflict = $this->overlapChecker->findConflict(
            $this->studio->id,
            $startsAtUtc,
            $endsAtUtc,
            $this->ignoreShowtimeId,
        );

        if ($conflict !== null) {
            $fail(ShowtimeOverlapException::forConflict($conflict)->getMessage());
        }
    }
}
