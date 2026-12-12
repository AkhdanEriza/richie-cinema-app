<?php

declare(strict_types=1);

namespace App\Actions\Catalog;

use App\Http\Resources\CinemaResource;
use App\Models\Cinema;
use App\Support\CatalogCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class ListCinemas
{
    public function __construct(
        private readonly CatalogCache $catalogCache,
    ) {}

    /**
     * @return array{
     *     cinemas: list<array<string, mixed>>,
     * }
     */
    public function handle(): array
    {
        $cinemas = $this->catalogCache->remember(
            ['catalog', 'cinemas'],
            'catalog:cinemas',
            CatalogCache::CINEMAS_TTL_SECONDS,
            static function (): array {
                return array_values(Cinema::query()
                    ->where('is_enabled', true)
                    ->with(['studios' => static function (HasMany $query): void {
                        $query->withCount(['seats as seat_count' => static function (Builder $seatQuery): void {
                            $seatQuery->where('is_enabled', true);
                        }])->orderBy('name');
                    }])
                    ->orderBy('name')
                    ->get()
                    ->map(static fn (Cinema $cinema): array => CinemaResource::formatCinema($cinema))
                    ->all());
            },
        );

        return [
            'cinemas' => $cinemas,
        ];
    }
}
