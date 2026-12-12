<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\StaleModelException;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Throwable;

final class OptimisticLock
{
    public static function assertFresh(Model $model, string $expectedUpdatedAt): void
    {
        $current = $model->getAttribute('updated_at');

        if (! $current instanceof CarbonInterface) {
            throw StaleModelException::default();
        }

        try {
            $expected = CarbonImmutable::parse($expectedUpdatedAt);
        } catch (Throwable) {
            throw StaleModelException::default();
        }

        if ($current->utc()->getTimestamp() !== $expected->utc()->getTimestamp()) {
            throw StaleModelException::default();
        }
    }
}
