<?php

declare(strict_types=1);

namespace App\Models;

use App\Authorization\CinemaScope;
use Carbon\CarbonImmutable;
use Database\Factories\CinemaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $city
 * @property string $address
 * @property string|null $phone
 * @property bool $is_enabled
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['slug', 'name', 'city', 'address', 'phone'])]
class Cinema extends Model
{
    /** @use HasFactory<CinemaFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_enabled' => true,
    ];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function forScope(Builder $query, CinemaScope $scope): void
    {
        $scope->apply($query, $this->qualifyColumn('id'));
    }

    /**
     * @return HasMany<CinemaStaff, $this>
     */
    public function staff(): HasMany
    {
        return $this->hasMany(CinemaStaff::class);
    }

    /**
     * @return HasMany<Studio, $this>
     */
    public function studios(): HasMany
    {
        return $this->hasMany(Studio::class);
    }

    /**
     * @return HasMany<PricingRule, $this>
     */
    public function pricingRules(): HasMany
    {
        return $this->hasMany(PricingRule::class);
    }

    /**
     * @return HasMany<Showtime, $this>
     */
    public function showtimes(): HasMany
    {
        return $this->hasMany(Showtime::class);
    }

    /**
     * @return HasMany<AuditLog, $this>
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }
}
