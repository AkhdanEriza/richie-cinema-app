<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StudioType;
use App\Models\Concerns\ScopesToCinema;
use Carbon\CarbonImmutable;
use Database\Factories\StudioFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $ulid
 * @property int $cinema_id
 * @property string $name
 * @property StudioType $type
 * @property int $grid_rows
 * @property int $grid_cols
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['cinema_id', 'name', 'type', 'grid_rows', 'grid_cols'])]
class Studio extends Model
{
    /** @use HasFactory<StudioFactory> */
    use HasFactory, HasUlids, ScopesToCinema;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'type' => StudioType::Regular->value,
    ];

    /**
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => StudioType::class,
            'grid_rows' => 'integer',
            'grid_cols' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Cinema, $this>
     */
    public function cinema(): BelongsTo
    {
        return $this->belongsTo(Cinema::class);
    }

    /**
     * @return HasMany<Seat, $this>
     */
    public function seats(): HasMany
    {
        return $this->hasMany(Seat::class);
    }

    /**
     * @return HasMany<Showtime, $this>
     */
    public function showtimes(): HasMany
    {
        return $this->hasMany(Showtime::class);
    }
}
