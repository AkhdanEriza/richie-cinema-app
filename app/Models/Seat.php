<?php

declare(strict_types=1);

namespace App\Models;

use App\Authorization\CinemaScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $studio_id
 * @property string $row_label
 * @property int $number
 * @property int $grid_row
 * @property int $grid_col
 * @property bool $is_enabled
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['studio_id', 'row_label', 'number', 'grid_row', 'grid_col'])]
class Seat extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_enabled' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'grid_row' => 'integer',
            'grid_col' => 'integer',
            'is_enabled' => 'boolean',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function forScope(Builder $query, CinemaScope $scope): void
    {
        if ($scope->isAll()) {
            return;
        }

        $query->whereHas('studio', static function (Builder $studioQuery) use ($scope): void {
            $scope->apply($studioQuery, $studioQuery->qualifyColumn('cinema_id'));
        });
    }

    /**
     * @return BelongsTo<Studio, $this>
     */
    public function studio(): BelongsTo
    {
        return $this->belongsTo(Studio::class);
    }
}
