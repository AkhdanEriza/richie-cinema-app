<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TicketValidationOutcome;
use App\Models\Concerns\ScopesToCinema;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $ticket_id
 * @property int $validator_user_id
 * @property int $cinema_id
 * @property TicketValidationOutcome $outcome
 * @property CarbonImmutable $attempted_at
 * @property string|null $request_id
 * @property CarbonImmutable|null $created_at
 */
#[Fillable([
    'ticket_id',
    'validator_user_id',
    'cinema_id',
    'outcome',
    'attempted_at',
    'request_id',
])]
class TicketValidation extends Model
{
    use ScopesToCinema;

    public const ?string UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'outcome' => TicketValidationOutcome::class,
            'attempted_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validator_user_id');
    }

    /**
     * @return BelongsTo<Cinema, $this>
     */
    public function cinema(): BelongsTo
    {
        return $this->belongsTo(Cinema::class);
    }
}
