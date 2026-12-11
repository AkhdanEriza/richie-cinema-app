<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AuditCategory;
use App\Enums\UserRole;
use App\Models\Concerns\ScopesToCinema;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property CarbonImmutable $occurred_at
 * @property AuditCategory $category
 * @property string $event
 * @property int|null $actor_user_id
 * @property UserRole|null $actor_role
 * @property int|null $cinema_id
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $request_id
 * @property array<string, mixed>|null $metadata
 * @property CarbonImmutable|null $created_at
 */
#[Fillable([
    'occurred_at',
    'category',
    'event',
    'actor_user_id',
    'actor_role',
    'cinema_id',
    'subject_type',
    'subject_id',
    'ip_address',
    'user_agent',
    'request_id',
    'metadata',
])]
class AuditLog extends Model
{
    use ScopesToCinema;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'category' => AuditCategory::class,
            'actor_role' => UserRole::class,
            'metadata' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /**
     * @return BelongsTo<Cinema, $this>
     */
    public function cinema(): BelongsTo
    {
        return $this->belongsTo(Cinema::class);
    }
}
