<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TicketStatus;
use Carbon\CarbonImmutable;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $ulid
 * @property string $code
 * @property int $booking_seat_id
 * @property string $token_hash
 * @property TicketStatus $status
 * @property CarbonImmutable|null $used_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['booking_seat_id'])]
#[Hidden(['token_hash'])]
class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use HasFactory, HasUlids;

    /**
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return $query->whereHas(
            'bookingSeat',
            static fn (Builder $bookingSeatQuery): Builder => $bookingSeatQuery->whereHas(
                'booking',
                static fn (Builder $bookingQuery): Builder => $bookingQuery->where('user_id', $user->id),
            ),
        );
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'used_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<BookingSeat, $this>
     */
    public function bookingSeat(): BelongsTo
    {
        return $this->belongsTo(BookingSeat::class);
    }

    /**
     * @return HasMany<TicketValidation, $this>
     */
    public function validations(): HasMany
    {
        return $this->hasMany(TicketValidation::class);
    }
}
