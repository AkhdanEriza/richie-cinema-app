<?php

declare(strict_types=1);

namespace Tests\Support\Concurrency;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class ConcurrencyHarness
{
    private const string REQUIRED_DATABASE = 'richie_cinema_test';

    private const string BARRIER_KEY_PREFIX = 'test:concurrency:barrier:';

    /**
     * Run closures concurrently in separate OS processes synchronized at a Redis barrier.
     *
     * @param  array<array-key, Closure(): mixed>  $tasks
     * @return array<array-key, mixed>
     */
    public static function run(
        array $tasks,
        ?float $barrierTimeoutSeconds = null,
        ?int $processTimeoutSeconds = null,
    ): array {
        if ($tasks === []) {
            return [];
        }

        if ($barrierTimeoutSeconds !== null && $barrierTimeoutSeconds <= 0.0) {
            throw new InvalidArgumentException('Barrier timeout must be greater than zero.');
        }

        if ($processTimeoutSeconds !== null && $processTimeoutSeconds <= 0) {
            throw new InvalidArgumentException('Process timeout must be greater than zero.');
        }

        foreach (['pcntl_fork', 'pcntl_waitpid', 'posix_kill', 'posix_getpid'] as $function) {
            if (! function_exists($function)) {
                throw new RuntimeException(sprintf('Required concurrency function [%s] is not available.', $function));
            }
        }

        if ((bool) config('database.redis.options.persistent', false)) {
            throw new RuntimeException(
                'ConcurrencyHarness cannot run with persistent Redis connections enabled.',
            );
        }

        foreach ($tasks as $key => $task) {
            if (! $task instanceof Closure) {
                throw new InvalidArgumentException(sprintf('Task [%s] must be a Closure.', (string) $key));
            }
        }

        $expectedDb = (string) DB::connection()->getDatabaseName();

        if ($expectedDb !== self::REQUIRED_DATABASE) {
            throw new RuntimeException(sprintf(
                'Concurrency tests must run against [%s], got [%s].',
                self::REQUIRED_DATABASE,
                $expectedDb,
            ));
        }

        if (DB::transactionLevel() > 0) {
            throw new RuntimeException(
                'ConcurrencyHarness cannot run inside an open database transaction; use DatabaseTruncation.',
            );
        }

        $workerCount = count($tasks);
        $resolvedBarrierTimeout = $barrierTimeoutSeconds ?? max(10.0, 5.0 + ($workerCount * 0.2));
        $resolvedProcessTimeout = $processTimeoutSeconds ?? (int) ceil($resolvedBarrierTimeout + 60.0);
        $pollIntervalMicros = $workerCount > 10 ? 5000 : 2000;
        $barrierTtlSeconds = (int) ceil($resolvedBarrierTimeout) + 60;
        $barrierKey = self::BARRIER_KEY_PREFIX.Str::random(16);
        $abortKey = $barrierKey.':abort';

        $resultDir = sys_get_temp_dir().'/rc_conc_'.bin2hex(random_bytes(8));

        if (! mkdir($resultDir, 0700, true) && ! is_dir($resultDir)) {
            throw new RuntimeException(sprintf('Failed to create concurrency result directory [%s].', $resultDir));
        }

        /** @var array<array-key, string> $resultFiles */
        $resultFiles = [];
        /** @var array<int, array-key> $childPids */
        $childPids = [];

        $sigKill = defined('SIGKILL') ? SIGKILL : 9;

        try {
            Redis::setex($barrierKey, $barrierTtlSeconds, '0');
            Redis::del($abortKey);

            if (defined('STDOUT')) {
                fflush(STDOUT);
            }

            if (defined('STDERR')) {
                fflush(STDERR);
            }

            // Close all parent MySQL and Redis sockets before forking so children never share descriptors.
            self::disconnectSharedConnections();

            $index = 0;

            foreach ($tasks as $key => $task) {
                $resultFile = $resultDir.'/'.$index.'.json';
                $resultFiles[$key] = $resultFile;
                $index++;

                $pid = pcntl_fork();

                if ($pid === -1) {
                    throw new RuntimeException('Failed to fork concurrent worker process.');
                }

                if ($pid === 0) {
                    self::runChild(
                        task: $task,
                        resultFile: $resultFile,
                        barrierKey: $barrierKey,
                        abortKey: $abortKey,
                        workerCount: $workerCount,
                        expectedDb: $expectedDb,
                        barrierTimeoutSeconds: $resolvedBarrierTimeout,
                        pollIntervalMicros: $pollIntervalMicros,
                        barrierTtlSeconds: $barrierTtlSeconds,
                        sigKill: $sigKill,
                    );
                }

                $childPids[$pid] = $key;
            }

            $exitStatuses = self::waitForChildren($childPids, $resolvedProcessTimeout, $sigKill);

            return self::collectResults($resultFiles, $exitStatuses);
        } finally {
            if ($childPids !== []) {
                try {
                    self::terminateAndReap(array_keys($childPids), $sigKill);
                } catch (Throwable) {
                    // Best-effort reaping so a primary failure is never masked.
                }
            }

            try {
                self::cleanupResultDir($resultDir);
            } catch (Throwable) {
                // Best-effort cleanup so a primary worker failure is never masked.
            }

            try {
                Redis::del($barrierKey, $abortKey);
            } catch (Throwable) {
                // Best-effort cleanup; barrier keys also carry a TTL.
            }
        }
    }

    private static function runChild(
        Closure $task,
        string $resultFile,
        string $barrierKey,
        string $abortKey,
        int $workerCount,
        string $expectedDb,
        float $barrierTimeoutSeconds,
        int $pollIntervalMicros,
        int $barrierTtlSeconds,
        int $sigKill,
    ): never {
        $passedBarrier = false;
        $barrierAborted = false;

        try {
            $actualDb = (string) DB::connection()->getDatabaseName();

            if ($actualDb !== $expectedDb) {
                throw new RuntimeException(sprintf(
                    'Concurrent worker configured with unexpected database [%s], expected [%s].',
                    $actualDb,
                    $expectedDb,
                ));
            }

            // Warm the dedicated DB connection before the barrier so workers contend simultaneously on release.
            DB::connection()->getPdo();

            $arrived = (int) Redis::incr($barrierKey);
            $deadline = microtime(true) + $barrierTimeoutSeconds;

            while ($arrived < $workerCount && microtime(true) < $deadline) {
                if ((int) Redis::exists($abortKey) > 0) {
                    $barrierAborted = true;

                    throw new RuntimeException('Concurrency barrier aborted because another worker failed before release.');
                }

                usleep($pollIntervalMicros);
                $arrived = (int) Redis::get($barrierKey);
            }

            if ($arrived < $workerCount) {
                $barrierAborted = true;

                throw new RuntimeException(sprintf(
                    'Concurrency barrier timed out after %.1fs (%d/%d workers arrived).',
                    $barrierTimeoutSeconds,
                    $arrived,
                    $workerCount,
                ));
            }

            $passedBarrier = true;

            $payload = [
                'ok' => true,
                'value' => $task(),
            ];
        } catch (Throwable $exception) {
            if (! $passedBarrier && ! $barrierAborted) {
                try {
                    Redis::setex($abortKey, $barrierTtlSeconds, '1');
                } catch (Throwable) {
                    // Best-effort abort signal so sibling workers exit without waiting for timeout.
                }
            }

            $payload = [
                'ok' => false,
                'barrier_aborted' => $barrierAborted,
                'class' => $exception::class,
                'message' => $exception->getMessage(),
                'code' => is_int($exception->getCode()) ? $exception->getCode() : 0,
            ];
        }

        try {
            $encoded = json_encode($payload, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            $encoded = (string) json_encode([
                'ok' => false,
                'barrier_aborted' => false,
                'class' => RuntimeException::class,
                'message' => 'Concurrent worker returned non-JSON-serializable result: '.$exception->getMessage(),
                'code' => 0,
            ]);
        }

        try {
            $tempFile = $resultFile.'.tmp';
            $written = file_put_contents($tempFile, $encoded);

            if ($written === false || $written !== strlen($encoded)) {
                if (is_file($tempFile)) {
                    unlink($tempFile);
                }
            } elseif (! rename($tempFile, $resultFile) && is_file($tempFile)) {
                unlink($tempFile);
            }

            self::disconnectSharedConnections();
        } catch (Throwable) {
            // Child must terminate below without unwinding into parent finally or test runner code.
        } finally {
            // SIGKILL skips PHPUnit/Pest shutdown handlers and buffered output in child processes.
            posix_kill(posix_getpid(), $sigKill);

            exit(0);
        }
    }

    /**
     * @param  array<int, array-key>  $childPids
     * @return array<array-key, int>
     */
    private static function waitForChildren(array &$childPids, int $processTimeoutSeconds, int $sigKill): array
    {
        /** @var array<array-key, int> $exitStatuses */
        $exitStatuses = [];
        $deadline = microtime(true) + $processTimeoutSeconds;

        while ($childPids !== []) {
            foreach ($childPids as $pid => $key) {
                $status = 0;
                $reaped = pcntl_waitpid($pid, $status, WNOHANG);

                if ($reaped === $pid) {
                    $exitStatuses[$key] = $status;
                    unset($childPids[$pid]);
                } elseif ($reaped === -1) {
                    unset($childPids[$pid]);
                }
            }

            if ($childPids === []) {
                break;
            }

            if (microtime(true) >= $deadline) {
                $remainingPids = array_keys($childPids);
                $remainingCount = count($remainingPids);
                $childPids = [];
                self::terminateAndReap($remainingPids, $sigKill);

                throw new RuntimeException(sprintf(
                    'Concurrent workers timed out after %ds (%d still running).',
                    $processTimeoutSeconds,
                    $remainingCount,
                ));
            }

            usleep(5000);
        }

        return $exitStatuses;
    }

    /**
     * @param  array<array-key, string>  $resultFiles
     * @param  array<array-key, int>  $exitStatuses
     * @return array<array-key, mixed>
     */
    private static function collectResults(array $resultFiles, array $exitStatuses): array
    {
        /** @var array<array-key, mixed> $results */
        $results = [];
        $firstBarrierFailure = null;

        foreach ($resultFiles as $key => $resultFile) {
            if (! is_file($resultFile)) {
                $exitDetail = self::formatExitStatus($exitStatuses[$key] ?? null);

                throw new RuntimeException(sprintf(
                    'Concurrent worker [%s] exited without producing a result (%s).',
                    (string) $key,
                    $exitDetail,
                ));
            }

            $raw = file_get_contents($resultFile);

            if ($raw === false) {
                throw new RuntimeException(sprintf(
                    'Failed to read result file for concurrent worker [%s].',
                    (string) $key,
                ));
            }

            /** @var array{ok: bool, barrier_aborted?: bool, value?: mixed, class?: string, message?: string, code?: int} $payload */
            $payload = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

            if ($payload['ok'] !== true) {
                $throwable = self::reconstructThrowable($payload);

                if (($payload['barrier_aborted'] ?? false) === true) {
                    $firstBarrierFailure ??= $throwable;

                    continue;
                }

                throw $throwable;
            }

            $results[$key] = $payload['value'] ?? null;
        }

        if ($firstBarrierFailure !== null) {
            throw $firstBarrierFailure;
        }

        return $results;
    }

    /**
     * @param  array{class?: string, message?: string, code?: int}  $payload
     */
    private static function reconstructThrowable(array $payload): Throwable
    {
        $class = is_string($payload['class'] ?? null) ? $payload['class'] : RuntimeException::class;
        $message = is_string($payload['message'] ?? null) ? $payload['message'] : 'Concurrent worker failed.';
        $code = is_int($payload['code'] ?? null) ? $payload['code'] : 0;

        if (is_a($class, Throwable::class, true)) {
            try {
                return new $class($message, $code);
            } catch (Throwable) {
                return new RuntimeException(sprintf('[%s] %s', $class, $message), $code);
            }
        }

        return new RuntimeException(sprintf('[%s] %s', $class, $message), $code);
    }

    private static function formatExitStatus(?int $status): string
    {
        if ($status === null) {
            return 'unknown exit status';
        }

        if (function_exists('pcntl_wifexited') && pcntl_wifexited($status)) {
            return sprintf('exit code %d', pcntl_wexitstatus($status));
        }

        if (function_exists('pcntl_wifsignaled') && pcntl_wifsignaled($status)) {
            return sprintf('terminated by signal %d', pcntl_wtermsig($status));
        }

        return sprintf('raw status %d', $status);
    }

    private static function disconnectSharedConnections(): void
    {
        foreach (array_keys(DB::getConnections()) as $connectionName) {
            DB::purge($connectionName);
        }

        foreach (Redis::connections() ?? [] as $connectionName => $connection) {
            if (is_object($connection) && method_exists($connection, 'disconnect')) {
                $connection->disconnect();
            }

            Redis::purge((string) $connectionName);
        }
    }

    /**
     * @param  list<int>  $pids
     */
    private static function terminateAndReap(array $pids, int $sigKill): void
    {
        foreach ($pids as $pid) {
            posix_kill($pid, $sigKill);
        }

        foreach ($pids as $pid) {
            $status = 0;
            pcntl_waitpid($pid, $status);
        }
    }

    private static function cleanupResultDir(string $resultDir): void
    {
        if (! is_dir($resultDir)) {
            return;
        }

        $entries = glob($resultDir.'/*');

        if (is_array($entries)) {
            foreach ($entries as $entry) {
                if (is_file($entry)) {
                    unlink($entry);
                }
            }
        }

        rmdir($resultDir);
    }
}
