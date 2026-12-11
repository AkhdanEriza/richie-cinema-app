<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DayType;
use App\Enums\StudioType;
use App\Models\Concerns\ScopesToCinema;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $cinema_id
 * @property StudioType $studio_type
 * @property DayType $day_type
 * @property int $price
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['cinema_id', 'studio_type', 'day_type', 'price'])]
class PricingRule extends Model
{
    use ScopesToCinema;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'studio_type' => StudioType::class,
            'day_type' => DayType::class,
            'price' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Cinema, $this>
     */
    public function cinema(): BelongsTo
    {
        return $this->belongsTo(Cinema::class);
    }
}
