<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Tests\Support\Concurrency\ConcurrencyHarness;

it('runs tasks in parallel processes synchronized at the barrier and preserves array keys', function (): void {
    $parentPid = getmypid();

    /** @var array<string, array{pid: int, started_at: float}> $results */
    $results = ConcurrencyHarness::run([
        'w1' => static fn (): array => ['pid' => getmypid(), 'started_at' => microtime(true)],
        'w2' => static fn (): array => ['pid' => getmypid(), 'started_at' => microtime(true)],
        'w3' => static fn (): array => ['pid' => getmypid(), 'started_at' => microtime(true)],
        'w4' => static fn (): array => ['pid' => getmypid(), 'started_at' => microtime(true)],
    ]);

    $pids = array_column($results, 'pid');
    $startedAt = array_column($results, 'started_at');

    expect(array_keys($results))->toBe(['w1', 'w2', 'w3', 'w4'])
        ->and(count(array_unique($pids)))->toBe(4)
        ->and($pids)->not->toContain($parentPid)
        ->and(max($startedAt) - min($startedAt))->toBeLessThan(1.5)
        ->and(Redis::keys('test:concurrency:barrier:*'))->toBeEmpty();
});

it('returns an empty array when given no tasks', function (): void {
    expect(ConcurrencyHarness::run([]))->toBe([]);
});

it('rejects non-positive timeout values', function (): void {
    expect(fn (): array => ConcurrencyHarness::run(
        [static fn (): bool => true],
        barrierTimeoutSeconds: 0.0,
    ))->toThrow(InvalidArgumentException::class);

    expect(fn (): array => ConcurrencyHarness::run(
        [static fn (): bool => true],
        barrierTimeoutSeconds: -1.0,
    ))->toThrow(InvalidArgumentException::class);

    expect(fn (): array => ConcurrencyHarness::run(
        [static fn (): bool => true],
        processTimeoutSeconds: 0,
    ))->toThrow(InvalidArgumentException::class);

    expect(fn (): array => ConcurrencyHarness::run(
        [static fn (): bool => true],
        processTimeoutSeconds: -1,
    ))->toThrow(InvalidArgumentException::class);
});

it('rejects running inside an open database transaction', function (): void {
    DB::beginTransaction();

    try {
        expect(fn (): array => ConcurrencyHarness::run([
            static fn (): bool => true,
        ]))->toThrow(RuntimeException::class);
    } finally {
        DB::rollBack();
    }
});

it('cleans up the barrier key even when a worker throws', function (): void {
    expect(fn (): array => ConcurrencyHarness::run([
        static fn (): string => 'ok',
        static fn (): never => throw new RuntimeException('boom'),
    ]))->toThrow(RuntimeException::class, 'boom');

    expect(Redis::keys('test:concurrency:barrier:*'))->toBeEmpty();
});
